<?php

namespace App\Http\Controllers;

use App\Models\DrawSession;
use App\Models\Event;
use App\Services\DrawEngine;
use App\Services\BatchDraw;
use App\Services\EventData;
use App\Services\SpreadsheetFiles;
use App\Services\WinnerHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DrawController extends Controller
{
    public function __construct(private EventData $data, private DrawEngine $draw, private SpreadsheetFiles $files) {}

    private function event(): Event
    {
        $event = $this->data->event();
        Gate::authorize('operate', $event);

        return $event;
    }

    public function dashboard(Request $request): array
    {
        $event = $this->event();
        app(BatchDraw::class)->recover($event);
        $this->draw->recover($event);
        $settings = $this->data->settings($event);
        $stage = $this->draw->stage($event);
        $active = DrawSession::where('event_id', $event->id)->where('status', '!=', 'completed')->value('id');

        return [
            'total' => $this->data->table($event, 'participants')->count(),
            'exclusions' => $this->data->table($event, 'excluded_numbers')->where('is_active', true)->count(),
            'won' => DB::table('draw_results')->join('draw_sessions', 'draw_sessions.id', '=', 'draw_results.session_id')
                ->where('draw_sessions.event_id', $event->id)->where('draw_results.status', 'confirmed')->distinct()->count('participant_id'),
            'eligible' => $this->data->eligibility($event, $settings['allow_repeat'])->count(),
            'event' => $event->only('id', 'name', 'event_date', 'venue'),
            'settings' => $settings,
            'session_id' => $stage->phase === 'batch' ? null : ($active ?? $stage->session_id), 'active' => $active !== null,
            'batch_id' => $stage->phase === 'batch' ? $stage->batch_draw_id : null,
            'selected_prize_id' => $stage->selected_prize_id,
            'prizes' => $this->data->prizes($event)->get(),
            'revision' => (int) $stage->revision,
        ];
    }

    public function start(Request $request): mixed
    {
        $event = $this->event();
        $input = $request->validate([
            'prize_id' => 'required|integer|min:1', 'winner_count' => 'required|integer|min:1|max:2147483647',
            'idempotency_key' => 'required|uuid',
        ] + DrawEngine::rules());
        $session = $this->draw->start($event, $request->user()->id, $input);

        return response()->json($this->draw->operatorPayload($event, $session, Gate::allows('manage', $event)), $session->wasRecentlyCreated ? 201 : 200);
    }

    public function startBatch(Request $request, BatchDraw $batches): array
    {
        $event = $this->event();
        $input = $request->validate([
            'items' => 'required|array|min:1|max:8',
            'items.*.prize_id' => 'sometimes|integer|min:1',
            'items.*.parent_session_id' => 'sometimes|integer|min:1',
            'items.*.result_id' => 'required_with:items.*.parent_session_id|integer|min:1',
            'idempotency_key' => 'required|uuid',
        ] + DrawEngine::rules());
        return $batches->start($event, $request->user()->id, $input);
    }

    public function currentBatch(BatchDraw $batches): array
    {
        $event = $this->event();
        $batches->recover($event);
        return $batches->current($event) ?? ['id' => null, 'items' => [], 'all_revealed' => false];
    }

    public function show(int $id): array
    {
        $event = $this->event();

        return $this->draw->operatorPayload($event, $this->draw->session($event, $id), Gate::allows('manage', $event));
    }

    public function stop(int $id): array
    {
        $this->draw->stop($this->event(), $id);

        return $this->show($id);
    }

    public function advance(int $id): array
    {
        $this->draw->page($this->event(), $id, null);

        return $this->show($id);
    }

    public function confirm(Request $request, int $id): array
    {
        return $this->resolve($request, $id, 'confirmed');
    }

    public function reject(Request $request, int $id): array
    {
        return $this->resolve($request, $id, 'rejected');
    }

    private function resolve(Request $request, int $id, string $status): array
    {
        $event = $this->event();
        $batch = app(BatchDraw::class);
        $batch->recover($event);
        $current = $batch->current($event);
        if ($current && collect($current['items'])->contains('session_id', $id)) {
            abort_unless($current['all_revealed'], 409, 'Tunggu semua hadiah selesai diundi sebelum konfirmasi.');
        }
        $input = $request->validate(['result_ids' => 'required|array|min:1|max:20000', 'result_ids.*' => 'required|integer|min:1|distinct',
            'reason' => $status === 'rejected' ? 'required|string|max:500' : 'prohibited']);
        $this->draw->resolve($event, $id, $input['result_ids'], $status, $input['reason'] ?? null);

        return $this->show($id);
    }

    public function redraw(Request $request, int $id): mixed
    {
        $event = $this->event();
        $input = $request->validate([
            'result_ids' => 'required|array|min:1|max:20000', 'result_ids.*' => 'integer|min:1|distinct', 'idempotency_key' => 'required|uuid',
        ] + DrawEngine::rules());
        $session = $this->draw->start($event, $request->user()->id, $input, $id);

        return response()->json($this->draw->operatorPayload($event, $session, Gate::allows('manage', $event)), $session->wasRecentlyCreated ? 201 : 200);
    }

    public function stageState(Request $request, AccessController $access): array
    {
        return $this->draw->stagePayload($access->stageEvent($request));
    }

    public function historyCategories(WinnerHistory $history): array
    {
        return $history->categories($this->event());
    }

    public function presentHistory(Request $request, WinnerHistory $history): array
    {
        $event = $this->event();
        $input = $request->validate(['category' => 'required|string|max:255', 'page_index' => 'sometimes|integer|min:0|max:2147483647']);
        $history->present($event, $input['category'], (int) ($input['page_index'] ?? 0));

        return $this->draw->stagePayload($event);
    }

    public function selectPrize(Request $request): array
    {
        $event = $this->event();
        $id = (int) $request->validate(['prize_id' => 'required|integer|min:1'])['prize_id'];
        $this->data->locked($event, function () use ($event, $id) {
            $this->data->requireIdle($event);
            $prize = $this->data->prizes($event)->where('prizes.id', $id)->first() ?? abort(404);
            abort_unless($prize->is_active && $prize->category_active, 422, 'Hadiah tidak aktif.');
            $this->data->changeStage($event, 'PrizeSelected', ['selected_prize_id' => $id, 'session_id' => null, 'phase' => 'prize', 'page_index' => 0]);
            $this->data->audit($event, 'stage.select_prize', 'prize', $id);
        });

        return $this->draw->stagePayload($event);
    }

    public function page(Request $request): array
    {
        $event = $this->event();
        $input = $request->validate(['page_index' => 'required|integer|min:0|max:2147483647', 'session_id' => 'required|integer|min:1']);
        $this->draw->page($event, (int) $input['session_id'], (int) $input['page_index']);

        return $this->show((int) $input['session_id']);
    }

    public function reset(): array
    {
        $event = $this->event();
        $this->data->locked($event, function () use ($event) {
            $this->data->requireIdle($event);
            $this->data->changeStage($event, 'StageReset', ['session_id' => null, 'selected_prize_id' => null, 'batch_draw_id' => null, 'phase' => 'idle', 'page_index' => 0]);
            $this->data->audit($event, 'stage.reset', 'stage_state', null);
        });

        return $this->draw->stagePayload($event);
    }

    private function historyQuery(Event $event, Request $request): Builder
    {
        $filters = $request->validate(['prize_id' => 'nullable|integer|min:1', 'session_id' => 'nullable|integer|min:1', 'category' => 'nullable|string|max:255',
            'status' => 'nullable|in:pending,confirmed,rejected', 'ticket' => 'nullable|regex:/^[0-9]{1,32}$/D']);
        $query = DB::table('draw_results as r')->join('draw_sessions as d', 'd.id', '=', 'r.session_id')
            ->join('users as u', 'u.id', '=', 'd.operator_id')->where('d.event_id', $event->id)
            ->select('r.id', 'r.session_id', 'r.ordinal', 'r.status', 'r.replacement_for_result_id', 'r.drawn_at', 'd.prize_snapshot',
                'd.prize_id', 'u.name as operator', 'r.revealed_at')
            ->selectRaw('r.ticket_snapshot, EXISTS(SELECT 1 FROM draw_results child WHERE child.replacement_for_result_id = r.id) AS replaced')
            ->orderByDesc('r.session_id')->orderBy('r.ordinal');
        if (Gate::allows('manage', $event)) {
            $query->addSelect('r.rejection_reason');
        }
        if (isset($filters['category'])) {
            $query->whereRaw(WinnerHistory::CATEGORY.' = ?', [$filters['category']]);
        }
        foreach (['prize_id' => 'd.prize_id', 'session_id' => 'r.session_id', 'status' => 'r.status', 'ticket' => 'r.ticket_snapshot'] as $field => $column) {
            if (isset($filters[$field])) {
                $filters[$field] = $field === 'ticket' ? $this->data->ticket($filters[$field], $this->data->settings($event)['digit_count'], 'ticket') : $filters[$field];
                $query->where($column, $filters[$field]);
                if ($field === 'ticket') {
                    $query->whereNotNull('r.revealed_at');
                }
            }
        }

        return $query;
    }

    private function historyRow(object $row): array
    {
        $prize = json_decode($row->prize_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return ['id' => $row->id, 'session_id' => $row->session_id, 'date' => CarbonImmutable::parse($row->drawn_at, 'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            'prize' => $prize['name'], 'category' => $prize['category'], 'ticket' => $row->revealed_at ? $row->ticket_snapshot : null, 'status' => $row->status,
            'operator' => $row->operator, 'reason' => $row->rejection_reason ?? null, 'replacement_for_result_id' => $row->replacement_for_result_id,
            'replaceable' => $row->status === 'rejected' && ! $row->replaced];
    }

    public function history(Request $request): mixed
    {
        $event = $this->event();
        $this->draw->recover($event);

        return $this->historyQuery($event, $request)->paginate(30)->through(fn ($row) => $this->historyRow($row));
    }

    public function export(Request $request): mixed
    {
        $event = $this->event();
        $this->draw->recover($event);
        $rows = $this->historyQuery($event, $request)->cursor();
        $stock = $this->data->prizes($event)->get()->map(fn ($p) => [$p->category, $p->name, $p->quantity, $p->confirmed, $p->reserved, $p->available])->all();
        $headers = ['Waktu WIB', 'Sesi', 'Kategori', 'Hadiah', 'Nomor', 'Status', 'Operator', 'Alasan', 'Hasil asal', 'ID hasil'];
        $results = $replacements = [$headers];
        foreach ($rows as $row) {
            $entry = $this->historyRow($row);
            $values = [$entry['date'], $entry['session_id'], $entry['category'], $entry['prize'], $entry['ticket'],
                $entry['status'], $entry['operator'], $entry['reason'], $entry['replacement_for_result_id'], $entry['id']];
            $results[] = $values;
            if ($entry['status'] === 'rejected' || $entry['replacement_for_result_id']) {
                $replacements[] = $values;
            }
        }
        $this->data->audit($event, 'draw.export', 'draw_result', null, null, ['rows' => count($results) - 1]);

        return $this->files->export('hasil-silver-run.xlsx', [
            ['Ringkasan stok', [['Kategori', 'Hadiah', 'Unit', 'Terkonfirmasi', 'Reservasi', 'Tersedia'], ...$stock]],
            ['Hasil undian', $results], ['Ditolak dan pengganti', $replacements],
        ]);
    }
}
