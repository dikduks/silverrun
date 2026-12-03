<?php

namespace App\Services;

use App\Models\DrawSession;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DrawEngine
{
    public function __construct(private EventData $data, private UniformSampler $sampler, private WinnerHistory $history) {}

    public static function rules(bool $defaults = false): array
    {
        $rules = [
            'animation_mode' => 'in:sequential,simultaneous',
            'reveal_mode' => 'in:together,individual',
            'spin_duration' => 'integer|min:3|max:20',
            'digit_delay' => 'numeric|min:0.2|max:2',
            'stop_direction' => 'in:left_to_right,right_to_left',
            'countdown' => 'boolean', 'manual_stop' => 'boolean', 'sound' => 'boolean',
            'volume' => 'integer|min:0|max:100', 'confetti' => 'boolean', 'fireworks' => 'boolean',
            'reduced_effects' => 'boolean', 'auto_page' => 'boolean', 'auto_advance' => 'boolean',
            'page_interval' => 'integer|min:3|max:60', 'page_size' => 'integer|min:1|max:20',
        ];
        if ($defaults) {
            $rules += ['digit_count' => 'integer|min:1|max:32', 'allow_repeat' => 'boolean'];
        }

        return array_map(fn ($rule) => 'sometimes|required|'.$rule, $rules);
    }

    public function session(Event $event, int $id): DrawSession
    {
        return DrawSession::where('event_id', $event->id)->findOrFail($id);
    }

    public function stage(Event $event): object
    {
        return $this->data->table($event, 'stage_states')->first();
    }

    public function start(Event $event, int $operator, array $input, ?int $parentId = null, ?CarbonImmutable $scheduledAt = null, bool $batch = false): DrawSession
    {
        if (isset($input['result_ids'])) {
            $input['result_ids'] = array_map('intval', $input['result_ids']);
            sort($input['result_ids']);
        }
        foreach (['prize_id', 'winner_count'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = (int) $input[$field];
            }
        }
        ksort($input);
        $hash = hash('sha256', json_encode([$parentId, $input], JSON_THROW_ON_ERROR));

        return $this->data->locked($event, function () use ($event, $operator, $input, $parentId, $hash, $scheduledAt, $batch) {
            $prior = DrawSession::where('event_id', $event->id)->where('idempotency_key', $input['idempotency_key'])->first();
            if ($prior) {
                abort_unless(hash_equals($prior->request_hash, $hash), 409, 'Kunci undian telah dipakai untuk permintaan berbeda.');

                return $prior;
            }

            if (! $batch) $this->data->requireIdle($event);
            $replacements = [];
            if ($parentId !== null) {
                $parent = $this->session($event, $parentId);
                abort_unless($parent->status === 'completed', 409, 'Selesaikan sesi asal terlebih dahulu.');
                $replacements = $parent->results()->whereIn('id', $input['result_ids'])->where('status', 'rejected')
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('draw_results as replacement')
                        ->whereColumn('replacement.replacement_for_result_id', 'draw_results.id'))
                    ->orderBy('ordinal')->pluck('id')->all();
                abort_unless(count($replacements) === count($input['result_ids']), 409, 'Sebagian slot sudah diganti atau bukan hasil yang ditolak.');
            }

            $prizeId = $parentId === null ? $input['prize_id'] : $parent->prize_id;
            $this->data->table($event, 'prizes')->where('id', $prizeId)->lockForUpdate()->first() ?? abort(404);
            $prize = $this->data->prizes($event)->where('prizes.id', $prizeId)->first();
            $count = $parentId === null ? $input['winner_count'] : count($replacements);
            $settings = $this->data->settings($event);
            $settings = array_replace($settings, array_intersect_key($input, self::rules()));
            foreach ($settings as $key => $value) {
                $settings[$key] = match (gettype(EventData::DEFAULTS[$key])) {
                    'boolean' => (bool) $value, 'integer' => (int) $value, 'double' => (float) $value, default => $value,
                };
            }
            $settings['digit_delay'] = (float) ($input['digit_delay'] ?? $this->data->settings($event)['digit_delay']);
            $settings['effective_digit_delay'] = min($settings['digit_delay'], max(0, ($settings['spin_duration'] - 1) / max(1, $settings['digit_count'] - 1)));
            $settings['policy_version'] = 1;

            $pool = $this->data->eligibility($event, $settings['allow_repeat'])
                ->orderBy('participants.id')->pluck('ticket_number', 'participants.id')->all();
            if (! $prize->is_active || ! $prize->category_active || $count > (int) $prize->available || $count > count($pool)) {
                throw ValidationException::withMessages(['winner_count' => 'Hadiah tidak aktif, atau stok maupun jumlah peserta siap undi tidak mencukupi.']);
            }

            $candidateIds = array_keys($pool);
            $selected = $this->sampler->choose($candidateIds, $count);
            $now = $scheduledAt ?? CarbonImmutable::now();
            $spinAt = $now->addSeconds($settings['countdown'] ? 3 : 0);
            $revealAt = $spinAt->addSeconds($settings['spin_duration']);
            $session = DrawSession::create([
                'event_id' => $event->id, 'prize_id' => $prizeId, 'operator_id' => $operator,
                'parent_session_id' => $parentId, 'winner_count' => $count, 'settings_snapshot' => $settings,
                'prize_snapshot' => $this->publicPrize($prize), 'eligible_count' => count($candidateIds),
                'pool_hash' => hash('sha256', implode(',', $candidateIds)), 'candidate_ids' => $candidateIds,
                'status' => 'spinning', 'idempotency_key' => $input['idempotency_key'], 'request_hash' => $hash,
                'started_at' => $now, 'spin_at' => $spinAt, 'reveal_at' => $revealAt, 'exposed_pages' => [],
            ]);

            foreach (array_chunk($selected, 400, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $index => $participantId) {
                    $rows[] = [
                        'session_id' => $session->id, 'participant_id' => $participantId,
                        'ticket_snapshot' => $pool[$participantId], 'ordinal' => $index + 1, 'status' => 'pending',
                        'replacement_for_result_id' => $replacements[$index] ?? null,
                        'drawn_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
                DB::table('draw_results')->insert($rows);
            }
            $this->data->audit($event, $parentId === null ? 'draw.start' : 'draw.redraw', 'draw_session', $session->id, null,
                ['winner_count' => $count, 'prize_id' => $prizeId, 'pool_hash' => $session->pool_hash, 'parent_session_id' => $parentId]);
            if (! $batch) $this->data->changeStage($event, 'DrawStarted', [
                'session_id' => $session->id, 'selected_prize_id' => $prizeId, 'phase' => 'spinning', 'page_index' => 0, 'batch_draw_id' => null,
            ]);

            return $session;
        });
    }

    public function recover(Event $event): void
    {
        $stage = $this->stage($event);
        if ($stage->phase === 'batch') return;
        if (! $stage->session_id) {
            return;
        }
        $session = $this->session($event, $stage->session_id);
        if (($session->status === 'spinning' && $session->reveal_at->isPast()) || $session->next_at?->isPast()) {
            $this->data->locked($event, function () use ($event) {
                $stage = $this->stage($event);
                if ($stage->session_id) {
                    $this->tick($event, $this->session($event, $stage->session_id), $stage);
                }
            });
        }
    }

    private function tick(Event $event, DrawSession $session, object $stage): void
    {
        if ($session->status === 'spinning' && $session->reveal_at->isPast()) {
            $this->display($event, $session, 0, 'WinnerRevealed');
        } elseif ($session->next_at?->isPast()) {
            $this->display($event, $session, $stage->page_index + 1, 'RevealAdvanced');
        }
    }

    private function display(Event $event, DrawSession $session, int $index, string $action): void
    {
        $options = $session->settings_snapshot;
        $size = $this->pageSize($session);
        $last = intdiv($session->winner_count - 1, $size);
        $index = min($index, $last);
        $pages = array_values(array_unique([...$session->exposed_pages, $index]));
        $auto = $options['reveal_mode'] === 'individual' ? $options['auto_advance'] : $options['auto_page'];
        $session->results()->whereNull('revealed_at')->whereBetween('ordinal', [($index * $size) + 1, ($index + 1) * $size])
            ->update(['revealed_at' => now()]);
        $session->update([
            'status' => $session->status === 'completed' ? 'completed' : 'awaiting_confirmation',
            'revealed_index' => $options['reveal_mode'] === 'individual' ? max($session->revealed_index, $index + 1) : $session->results()->whereNotNull('revealed_at')->count(),
            'exposed_pages' => $pages,
            'next_at' => $auto && $index < $last && $session->status !== 'completed' ? now()->addSeconds($options['page_interval']) : null,
        ]);
        $this->data->audit($event, 'stage.reveal', 'draw_session', $session->id, null, ['page_index' => $index, 'action' => $action]);
        $this->data->changeStage($event, $action, ['phase' => 'winner', 'page_index' => $index]);
    }

    public function pageSize(DrawSession $session): int
    {
        if ($session->settings_snapshot['reveal_mode'] === 'individual') {
            return 1;
        }

        $max = $session->settings_snapshot['digit_count'] > 16 ? 4 : ($session->settings_snapshot['digit_count'] > 8 ? 8 : 20);

        return min($max, (int) $session->settings_snapshot['page_size']);
    }

    public function stop(Event $event, int $id): void
    {
        $this->data->locked($event, function () use ($event, $id) {
            $session = $this->session($event, $id);
            if ($session->status !== 'spinning' || $session->stopped) {
                return;
            }
            abort_unless($session->settings_snapshot['manual_stop'], 409, 'STOP manual dinonaktifkan.');
            $this->tick($event, $session, $this->stage($event));
            if ($session->status !== 'spinning') {
                return;
            }
            $now = CarbonImmutable::now();
            $target = $now->addMilliseconds(700)->min($session->reveal_at);
            $session->update(['spin_at' => $now->min($session->spin_at), 'reveal_at' => $target, 'stopped' => true]);
            $this->data->audit($event, 'draw.stop', 'draw_session', $id);
            $this->data->changeStage($event, 'DrawStopped', []);
        });
    }

    public function page(Event $event, ?int $sessionId, ?int $index): void
    {
        $this->data->locked($event, function () use ($event, $sessionId, $index) {
            $stage = $this->stage($event);
            abort_unless($stage->session_id && ($sessionId === null || $stage->session_id === $sessionId), 409, 'Sesi tidak sedang ditampilkan.');
            $session = $this->session($event, $stage->session_id);
            $this->tick($event, $session, $stage);
            abort_if($session->status === 'spinning', 409, 'Tunggu sampai nomor selesai berputar.');
            $stage = $this->stage($event);
            $page = $index ?? $stage->page_index + 1;
            abort_if($page < 0 || $page >= (int) ceil($session->winner_count / $this->pageSize($session)), 422, 'Halaman di luar jangkauan.');
            if ($session->settings_snapshot['reveal_mode'] === 'individual') {
                abort_if($page > $session->revealed_index, 422, 'Tampilkan nomor secara berurutan.');
            }
            $this->display($event, $session, $page, $index === null ? 'RevealAdvanced' : 'StagePageChanged');
            $this->data->audit($event, 'stage.page', 'draw_session', $session->id, null, ['page_index' => $page]);
        });
    }

    public function resolve(Event $event, int $id, array $ids, string $status, ?string $reason): void
    {
        $this->data->locked($event, function () use ($event, $id, $ids, $status, $reason) {
            $session = $this->session($event, $id);
            if ($session->status === 'spinning') {
                $this->tick($event, $session, $this->stage($event));
            }
            $results = $session->results()->whereIn('id', $ids)->get();
            abort_unless($results->count() === count($ids), 422, 'Hasil tidak ditemukan di sesi ini.');
            abort_if($results->contains(fn ($r) => $r->status !== 'pending' && $r->status !== $status), 409, 'Hasil sudah diputuskan.');
            $pending = $results->where('status', 'pending');
            if ($pending->isEmpty()) {
                return;
            }
            abort_if($pending->contains(fn ($r) => ! $r->revealed_at), 409, 'Tampilkan nomor di panggung sebelum memutuskan hasil.');

            $actor = request()->user()->id;
            $now = now();
            $session->results()->whereIn('id', $pending->pluck('id'))->update($status === 'confirmed'
                ? ['status' => $status, 'confirmed_at' => $now, 'resolved_by' => $actor]
                : ['status' => $status, 'rejected_at' => $now, 'resolved_by' => $actor, 'rejection_reason' => $reason]);

            if ($status === 'rejected') {
                foreach ($pending->chunk(400) as $chunk) {
                    DB::table('excluded_numbers')->upsert($chunk->map(fn ($r) => [
                        'event_id' => $event->id, 'participant_id' => $r->participant_id, 'reason' => $reason,
                        'is_active' => true, 'excluded_by' => $actor, 'excluded_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                    ])->values()->all(), ['event_id', 'participant_id'], ['reason', 'is_active', 'excluded_by', 'excluded_at', 'updated_at']);
                }
            }
            if (! $session->results()->where('status', 'pending')->exists()) {
                $session->update(['status' => 'completed', 'completed_at' => $now, 'next_at' => null]);
            }
            $this->data->audit($event, 'draw.'.$status, 'draw_session', $id, ['status' => 'pending'],
                ['result_ids' => $pending->pluck('id')->values()->all(), 'reason' => $reason]);
            $this->data->changeStage($event, $status === 'confirmed' ? 'WinnerConfirmed' : 'WinnerRejected', []);
        });
    }

    public function publicPrize(object $prize): array
    {
        return ['name' => $prize->name, 'category' => $prize->category, 'theme' => $prize->theme, 'sponsor' => $prize->sponsor];
    }

    public function stagePayload(Event $event): array
    {
        app(BatchDraw::class)->recover($event);
        $this->recover($event);
        $stage = $this->stage($event);
        $now = CarbonImmutable::now();
        $base = ['event_id' => $event->id, 'event_name' => $event->name, 'event_date' => $event->event_date,
            'phase' => $stage->phase, 'revision' => (int) $stage->revision, 'server_time' => $now->toISOString(),
            'session_id' => $stage->session_id, 'page_index' => (int) $stage->page_index,
            'prize' => null, 'numbers' => [], 'settings' => null, 'page_count' => 1];
        if ($stage->phase === 'batch') {
            $base['batch'] = app(BatchDraw::class)->current($event);
            foreach ($base['batch']['items'] as &$item) {
                if ($item['ticket'] === null && CarbonImmutable::parse($item['spin_at'])->lte($now)) {
                    $item['spin_number'] = $this->session($event, $item['session_id'])->results()->value('ticket_snapshot');
                }
                unset($item['reason']);
            }
            unset($item);
            $active = collect($base['batch']['items'])->firstWhere('ticket', null) ?? $base['batch']['items'][0];
            $base['settings'] = $this->session($event, $active['session_id'])->settings_snapshot;
            unset($base['settings']['allow_repeat'], $base['settings']['policy_version']);
            return $base;
        }
        if ($stage->phase === 'award') {
            $award = json_decode($stage->award_snapshot, true, flags: JSON_THROW_ON_ERROR);
            $base['page_count'] = (int) ceil(count($award['entries']) / 6);
            $award['entries'] = array_slice($award['entries'], $base['page_index'] * 6, 6);
            $base['award'] = $award;

            return $base;
        }
        if ($stage->phase === 'history') {
            $base['history'] = $this->history->page($event, $stage->history_category, $base['page_index']);
            $base['page_count'] = $base['history']['page_count'];

            return $base;
        }
        if (! $stage->session_id) {
            $prize = $stage->selected_prize_id ? $this->data->prizes($event)->where('prizes.id', $stage->selected_prize_id)->first() : null;
            $base['prize'] = $prize ? $this->publicPrize($prize) : null;

            return $base;
        }

        $session = $this->session($event, $stage->session_id);
        $size = $this->pageSize($session);
        $options = $session->settings_snapshot;
        unset($options['allow_repeat'], $options['policy_version']);
        $numbers = $session->results()->orderBy('ordinal')->offset($stage->page_index * $size)->limit($size)
            ->pluck('ticket_snapshot')->all();

        return array_replace($base, [
            'phase' => $stage->phase === 'spinning' && $session->spin_at->isFuture() ? 'countdown' : $stage->phase,
            'prize' => $session->prize_snapshot, 'settings' => $options, 'numbers' => $numbers,
            'spin_at' => $session->spin_at->toISOString(), 'reveal_at' => $session->reveal_at->toISOString(), 'stopped' => $session->stopped,
            'page_count' => (int) ceil($session->winner_count / $size),
        ]);
    }

    public function operatorPayload(Event $event, DrawSession $session, bool $admin): array
    {
        $this->recover($event);
        $session->refresh();
        $stage = $this->stage($event);
        $size = $this->pageSize($session);
        $results = $session->results()->orderBy('ordinal')->get()->map(function ($result) use ($admin) {
            $shown = $result->revealed_at !== null;

            return [
                'id' => $result->id, 'ordinal' => $result->ordinal, 'ticket' => $shown ? $result->ticket_snapshot : null,
                'status' => $result->status, 'shown' => $shown, 'replacement_for_result_id' => $result->replacement_for_result_id,
                'reason' => $admin ? $result->rejection_reason : null,
            ];
        });

        return [
            'session_id' => $session->id, 'status' => $session->status, 'winner_count' => $session->winner_count,
            'prize' => $session->prize_snapshot, 'settings_snapshot' => $session->settings_snapshot,
            'reveal_at' => $session->reveal_at->toISOString(), 'server_time' => now()->toISOString(),
            'revision' => (int) $stage->revision, 'stage_session' => $stage->session_id, 'stopped' => $session->stopped,
            'page_index' => (int) $stage->page_index, 'page_count' => (int) ceil($session->winner_count / $size),
            'results' => $results, 'replaceable_ids' => $session->results()->where('status', 'rejected')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('draw_results as replacement')
                    ->whereColumn('replacement.replacement_for_result_id', 'draw_results.id'))->pluck('id'),
        ];
    }
}
