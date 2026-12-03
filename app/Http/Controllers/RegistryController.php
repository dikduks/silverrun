<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\EventData;
use App\Services\Exclusions;
use App\Services\ParticipantImport;
use App\Services\SpreadsheetFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RegistryController extends Controller
{
    private const FILE = 'file|max:10240|extensions:xlsx,xls,csv|mimes:xlsx,xls,csv,txt';

    public function __construct(private EventData $data, private SpreadsheetFiles $files, private ParticipantImport $imports, private Exclusions $exclusions) {}

    private function event(): Event
    {
        $event = $this->data->event();
        Gate::authorize('manage', $event);

        return $event;
    }

    public function index(Request $request): mixed
    {
        $event = $this->event();
        $filter = $request->validate(['q' => 'nullable|string|max:100', 'filter' => 'nullable|in:active,inactive,excluded']);
        $list = $this->data->table($event, 'participants')->leftJoin('excluded_numbers as e', 'e.participant_id', '=', 'participants.id')
            ->select('participants.*', 'e.is_active as excluded', 'e.id as exclusion_id');
        if ($search = ($filter['q'] ?? null)) {
            $list->where(fn ($q) => $q->where('ticket_number', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')->orWhere('category', 'like', '%'.$search.'%'));
        }
        match ($filter['filter'] ?? null) {
            'active' => $list->where('participants.is_active', true),
            'inactive' => $list->where('participants.is_active', false),
            'excluded' => $list->where('e.is_active', true),
            default => null,
        };

        return $list->orderBy('ticket_number')->paginate(30);
    }

    public function store(Request $request, ?int $id = null): mixed
    {
        $event = $this->event();
        $input = $request->validate([
            'ticket_number' => ($id === null ? 'required' : 'sometimes|required').'|string|max:32',
            'name' => 'nullable|string|max:255', 'category' => 'nullable|string|max:255', 'is_active' => 'boolean',
        ]);

        return $this->data->locked($event, function () use ($event, $id, $input) {
            $this->data->requireIdle($event);
            $query = $this->data->table($event, 'participants');
            $prior = $id === null ? null : ((clone $query)->where('id', $id)->first() ?? abort(404));
            if (isset($input['ticket_number'])) {
                $input['ticket_number'] = $this->data->ticket($input['ticket_number'], $this->data->settings($event)['digit_count']);
                if ($prior && $prior->ticket_number !== $input['ticket_number']) {
                    abort_if(DB::table('draw_results')->where('participant_id', $id)->exists(), 409, 'Nomor pernah terpilih dan tidak dapat diubah.');
                }
                if ((clone $query)->where('ticket_number', $input['ticket_number'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                    throw ValidationException::withMessages(['ticket_number' => 'Nomor sudah terdaftar.']);
                }
            }
            $values = $input + ['updated_at' => now()];
            if ($prior) {
                $query->where('id', $id)->update($values);
            } else {
                $id = DB::table('participants')->insertGetId($values + ['event_id' => $event->id, 'created_at' => now()]);
            }
            $this->data->audit($event, 'participant.save', 'participant', $id, $prior, $input);

            return response()->json(['id' => $id], $prior ? 200 : 201);
        });
    }

    public function delete(Request $request): array
    {
        $event = $this->event();
        $input = $request->validate(['ids' => 'required|array|min:1|max:100', 'ids.*' => 'required|integer|distinct|min:1']);

        return $this->data->locked($event, function () use ($event, $input) {
            $this->data->requireIdle($event);
            $ids = $input['ids'];
            $participants = $this->data->table($event, 'participants')->whereIn('id', $ids)->get(['id', 'ticket_number']);
            abort_unless($participants->count() === count($ids), 404, 'Sebagian nomor tidak ditemukan. Muat ulang daftar.');
            abort_if(DB::table('draw_results')->whereIn('participant_id', $ids)->exists(), 409,
                'Nomor yang pernah terpilih tidak dapat dihapus karena terkait riwayat undian.');
            $this->data->table($event, 'excluded_numbers')->whereIn('participant_id', $ids)->delete();
            $deleted = $this->data->table($event, 'participants')->whereIn('id', $ids)->delete();
            $this->data->audit($event, 'participants.delete', 'participant', null, null,
                ['tickets' => $participants->pluck('ticket_number')->all(), 'count' => $deleted]);

            return ['deleted' => $deleted];
        });
    }

    public function template(): mixed
    {
        $this->event();

        return $this->files->export('template-nomor-undian.xlsx', [['Nomor undian', [
            ['nomor_undian', 'nama_peserta', 'kategori', 'status'],
        ]]]);
    }

    public function export(): mixed
    {
        $event = $this->event();
        $rows = $this->data->table($event, 'participants')->orderBy('ticket_number')->get()
            ->map(fn ($p) => [$p->ticket_number, $p->name, $p->category, $p->is_active ? 'aktif' : 'nonaktif'])->all();

        return $this->files->export('peserta-silver-run.xlsx', [['Peserta', [['nomor_undian', 'nama_peserta', 'kategori', 'status'], ...$rows]]]);
    }

    public function preview(Request $request): array
    {
        $event = $this->event();
        $this->data->requireIdle($event);
        $input = $request->validate(['file' => 'required|'.self::FILE, 'mapping' => 'array:nomor_undian,nama_peserta,kategori,status', 'mapping.*' => 'string|max:255']);

        return $this->imports->preview($event, $request->file('file'), $input['mapping'] ?? []);
    }

    public function commit(Request $request): mixed
    {
        $event = $this->event();
        $token = $request->validate(['token' => 'required|uuid'])['token'];

        return response()->json(['imported' => $this->imports->commit($event, $token)], 201);
    }

    public function exclusionIndex(): mixed
    {
        return $this->data->table($this->event(), 'excluded_numbers')
            ->join('participants', 'participants.id', '=', 'excluded_numbers.participant_id')
            ->select('excluded_numbers.*', 'participants.ticket_number')->orderByDesc('excluded_numbers.id')->paginate(30);
    }

    public function exclusionPreview(Request $request): array
    {
        $event = $this->event();
        $this->data->requireIdle($event);
        $input = $request->validate(['input' => 'nullable|string|max:100000', 'participants' => 'array|max:20000', 'participants.*' => 'integer|min:1',
            'file' => 'nullable|'.self::FILE]);

        return $this->exclusions->preview($event, $input['input'] ?? null, $input['participants'] ?? [], $request->file('file'));
    }

    public function exclusionCommit(Request $request): mixed
    {
        $event = $this->event();
        $input = $request->validate(['token' => 'required|uuid', 'reason' => 'required|string|max:500']);

        return response()->json(['excluded' => $this->exclusions->commit($event, $input['token'], $input['reason'])], 201);
    }

    public function exclusionUpdate(Request $request, int $id): array
    {
        $event = $this->event();
        $input = $request->validate(['is_active' => 'required|boolean', 'reason' => 'required|string|max:500']);

        return $this->data->locked($event, function () use ($event, $id, $input) {
            $this->data->requireIdle($event);
            $query = $this->data->table($event, 'excluded_numbers')->where('id', $id);
            $prior = $query->first() ?? abort(404);
            $query->update($input + ['excluded_by' => request()->user()->id, 'excluded_at' => now(), 'updated_at' => now()]);
            $this->data->audit($event, 'exclusions.update', 'excluded_number', $id, $prior, $input);

            return ['id' => $id];
        });
    }
}
