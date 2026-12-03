<?php

namespace App\Services;

use App\Models\DrawSession;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class BatchDraw
{
    public function __construct(private EventData $data, private DrawEngine $draw) {}

    public function start(Event $event, int $operator, array $input): array
    {
        $items = $input['items'];
        abort_if(count($items) < 2 && empty($items[0]['parent_session_id']), 422, 'Pilih minimal dua pemenang untuk undian berurutan.');
        $hash = hash('sha256', json_encode(array_diff_key($input, ['idempotency_key' => true]), JSON_THROW_ON_ERROR));
        return $this->data->locked($event, function () use ($event, $operator, $input, $items, $hash) {
            $prior = $this->data->table($event, 'batch_draws')->where('idempotency_key', $input['idempotency_key'])->first();
            if ($prior) {
                abort_unless(hash_equals($prior->request_hash, $hash), 409, 'Kunci undian dipakai untuk permintaan berbeda.');
                return $this->payload($event, $prior);
            }
            $this->data->requireIdle($event);
            $parentBatchId = ! empty($items[0]['parent_session_id']) ? $this->draw->stage($event)->batch_draw_id : null;
            $ids = []; $seen = []; $start = CarbonImmutable::now();
            $duration = (int) ($input['spin_duration'] ?? $this->data->settings($event)['spin_duration']);
            foreach ($items as $index => $item) {
                $parentId = $item['parent_session_id'] ?? null;
                $prizeId = $item['prize_id'] ?? null;
                abort_unless((bool) $parentId !== (bool) $prizeId, 422, 'Pilih hadiah atau sesi pengganti untuk setiap slot.');
                abort_if($parentBatchId && ! $parentId, 422, 'Slot pengganti harus berasal dari hasil yang ditolak.');
                if ($parentId && isset($seen[$parentId])) throw ValidationException::withMessages(['items' => 'Slot pengganti tidak boleh dipilih dua kali.']);
                if ($parentId) $seen[$parentId] = true;
                $drawInput = array_intersect_key($input, DrawEngine::rules());
                $drawInput['idempotency_key'] = (string) Str::uuid();
                if ($parentId) {
                    $drawInput['result_ids'] = [$item['result_id']];
                } else {
                    $drawInput['prize_id'] = $prizeId;
                    $drawInput['winner_count'] = 1;
                }
                $scheduled = $start->addSeconds($index * ($duration + 2));
                $ids[] = $this->draw->start($event, $operator, $drawInput, $parentId, $scheduled, true)->id;
            }
            $batchId = DB::table('batch_draws')->insertGetId([
                'event_id' => $event->id, 'idempotency_key' => $input['idempotency_key'],
                'parent_batch_id' => $parentBatchId,
                'request_hash' => $hash, 'session_ids' => json_encode($ids, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->data->changeStage($event, 'BatchStarted', [
                'phase' => 'batch', 'batch_draw_id' => $batchId, 'session_id' => null,
                'selected_prize_id' => null, 'page_index' => 0,
            ]);
            $this->data->audit($event, 'batch.start', 'batch_draw', $batchId, null, ['session_ids' => $ids]);
            return $this->payload($event, $this->data->table($event, 'batch_draws')->find($batchId));
        });
    }

    public function current(Event $event): ?array
    {
        $stage = $this->draw->stage($event);
        return $stage->batch_draw_id ? $this->payload($event, $this->data->table($event, 'batch_draws')->find($stage->batch_draw_id)) : null;
    }

    public function payload(Event $event, object $batch): array
    {
        $sessions = DrawSession::where('event_id', $event->id)->whereIn('id', json_decode($batch->session_ids, true))->get()->keyBy('id');
        $items = $batch->parent_batch_id
            ? $this->payload($event, $this->data->table($event, 'batch_draws')->find($batch->parent_batch_id))['items']
            : [];
        foreach (json_decode($batch->session_ids, true) as $id) {
            $session = $sessions[$id];
            $result = $session->results()->firstOrFail();
            $item = ['session_id' => $id, 'result_id' => $result->id, 'prize' => $session->prize_snapshot,
                'ticket' => $result->revealed_at ? $result->ticket_snapshot : null,
                'status' => $result->status, 'reason' => $result->rejection_reason,
                'spin_at' => $session->spin_at->toISOString(), 'reveal_at' => $session->reveal_at->toISOString(),
                'replacement_for_result_id' => $result->replacement_for_result_id,
                'replaceable' => $result->status === 'rejected' && ! DB::table('draw_results')->where('replacement_for_result_id', $result->id)->exists()];
            $slot = array_search($result->replacement_for_result_id, array_column($items, 'result_id'), true);
            if ($slot === false) {
                $items[] = $item;
            } else {
                $items[$slot] = $item;
            }
        }
        return ['id' => $batch->id, 'items' => $items, 'all_revealed' => collect($items)->every(fn ($item) => $item['ticket'] !== null),
            'server_time' => now()->toISOString()];
    }

    public function recover(Event $event): void
    {
        $stage = $this->draw->stage($event);
        if ($stage->phase !== 'batch' || ! $stage->batch_draw_id) return;
        $batch = $this->data->table($event, 'batch_draws')->find($stage->batch_draw_id);
        $ids = json_decode($batch->session_ids, true);
        if (! DrawSession::whereIn('id', $ids)->where('status', 'spinning')->where('reveal_at', '<=', now())->exists()) return;
        $this->data->locked($event, function () use ($event, $ids) {
            $due = DrawSession::where('event_id', $event->id)->whereIn('id', $ids)->where('status', 'spinning')->where('reveal_at', '<=', now())->get();
            foreach ($due as $session) {
                $session->results()->update(['revealed_at' => now()]);
                $session->update(['status' => 'awaiting_confirmation', 'revealed_index' => 1, 'exposed_pages' => [0]]);
            }
            if ($due->isNotEmpty()) $this->data->changeStage($event, 'BatchRevealAdvanced', []);
        });
    }
}
