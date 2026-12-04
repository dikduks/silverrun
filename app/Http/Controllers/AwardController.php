<?php

namespace App\Http\Controllers;

use App\Services\DrawEngine;
use App\Services\EventData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AwardController extends Controller
{
    public function __construct(private EventData $data, private DrawEngine $draw) {}

    public function index(): array
    {
        $event = $this->data->event();
        Gate::authorize('operate', $event);

        return $this->data->table($event, 'awards')->orderBy('id')->get()->map(fn ($award) => [
            'id' => $award->id, 'title' => $award->title,
            'entries' => json_decode($award->entries, true, flags: JSON_THROW_ON_ERROR),
        ])->all();
    }

    public function save(Request $request, ?int $id = null): mixed
    {
        $event = $this->data->event();
        Gate::authorize('operate', $event);
        $input = $request->validate([
            'title' => 'required|string|max:180',
            'entries' => 'required|array|min:1|max:100',
            'entries.*' => 'required|array:label,bib,name',
            'entries.*.label' => 'required|string|max:100',
            'entries.*.bib' => ['required', 'string', 'regex:/^[0-9]{1,32}$/D', 'distinct'],
            'entries.*.name' => 'nullable|string|max:120',
        ]);

        return $this->data->locked($event, function () use ($event, $input, $id) {
            $this->data->requireIdle($event);
            $query = $this->data->table($event, 'awards')->where('id', $id);
            $old = $id === null ? null : ($query->first() ?? abort(404));
            $values = ['title' => $input['title'], 'entries' => json_encode($input['entries'], JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($old) {
                $query->update($values);
            } else {
                $id = DB::table('awards')->insertGetId($values + ['event_id' => $event->id, 'created_at' => now()]);
            }
            $this->data->audit($event, 'award.save', 'award', $id, $old, $input);

            return response()->json(['id' => $id], $old ? 200 : 201);
        });
    }

    public function present(Request $request, int $id): array
    {
        $event = $this->data->event();
        Gate::authorize('operate', $event);
        $input = $request->validate(['page_index' => 'sometimes|integer|min:0|max:16']);
        $index = (int) ($input['page_index'] ?? 0);
        $this->data->locked($event, function () use ($event, $id, $index) {
            $this->data->requireIdle($event);
            $award = $this->data->table($event, 'awards')->where('id', $id)->first() ?? abort(404);
            $entries = json_decode($award->entries, true, flags: JSON_THROW_ON_ERROR);
            abort_if($index >= ceil(count($entries) / 6), 422, 'Halaman awarding di luar jangkauan.');
            $snapshot = ['id' => $id, 'title' => $award->title, 'entries' => $entries];
            $this->data->changeStage($event, 'AwardPresented', [
                'phase' => 'award', 'session_id' => null, 'selected_prize_id' => null,
                'page_index' => $index, 'award_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            ]);
            $this->data->audit($event, 'award.present', 'award', $id, null, ['page_index' => $index]);
        });

        return $this->draw->stagePayload($event);
    }

    public function returnToIdle(Request $request, AccessController $access): array
    {
        $event = $access->stageEvent($request);
        $this->data->locked($event, function () use ($event) {
            $stage = $this->draw->stage($event);
            abort_unless($stage->phase === 'award', 409, 'Tidak ada awarding yang sedang tayang.');
            $this->data->changeStage($event, 'StageReset', [
                'session_id' => null, 'selected_prize_id' => null, 'batch_draw_id' => null,
                'phase' => 'idle', 'page_index' => 0,
            ]);
            $this->data->audit($event, 'award.return_to_idle', 'stage_state', $stage->id);
        });

        return $this->draw->stagePayload($event);
    }
}
