<?php

namespace App\Services;

use App\Events\StageChanged;
use App\Models\DrawSession;
use App\Models\Event;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class EventData
{
    public const DEFAULTS = [
        'digit_count' => 4, 'animation_mode' => 'sequential', 'reveal_mode' => 'together',
        'spin_duration' => 7, 'digit_delay' => 1, 'stop_direction' => 'left_to_right',
        'countdown' => true, 'manual_stop' => true, 'sound' => true, 'volume' => 65,
        'confetti' => true, 'fireworks' => false, 'allow_repeat' => false, 'reduced_effects' => false,
        'auto_page' => false, 'auto_advance' => false, 'page_interval' => 8, 'page_size' => 12,
    ];

    public function event(): Event
    {
        return Event::query()->where('status', 'active')->firstOrFail();
    }

    public function locked(Event $event, Closure $callback): mixed
    {
        return DB::transaction(function () use ($event, $callback) {
            Event::query()->lockForUpdate()->findOrFail($event->id);

            return $callback();
        }, 3);
    }

    public function table(Event $event, string $table): Builder
    {
        return DB::table($table)->where($table.'.event_id', $event->id);
    }

    public function requireIdle(Event $event): void
    {
        abort_if(DrawSession::where('event_id', $event->id)->where('status', '!=', 'completed')->exists(), 409, 'Selesaikan sesi undian yang aktif terlebih dahulu.');
    }

    public function settings(Event $event): array
    {
        $options = $this->table($event, 'draw_settings')->value('options');

        return array_replace(self::DEFAULTS, $options ? json_decode($options, true, flags: JSON_THROW_ON_ERROR) : []);
    }

    public function eligibility(Event $event, bool $allowRepeat): Builder
    {
        return $this->table($event, 'participants')->where('participants.is_active', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('excluded_numbers')
                ->whereColumn('participant_id', 'participants.id')->where('event_id', $event->id)->where('is_active', true))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('draw_results')
                ->whereColumn('participant_id', 'participants.id')
                ->whereIn('status', $allowRepeat ? ['pending'] : ['pending', 'confirmed']));
    }

    public function prizes(Event $event): Builder
    {
        $stock = DB::table('draw_results')->join('draw_sessions', 'draw_sessions.id', '=', 'draw_results.session_id')
            ->where('draw_sessions.event_id', $event->id)->groupBy('draw_sessions.prize_id')
            ->selectRaw("draw_sessions.prize_id, SUM(draw_results.status = 'confirmed') AS confirmed, SUM(draw_results.status = 'pending') AS reserved");

        return $this->table($event, 'prizes')
            ->join('prize_types', 'prize_types.id', '=', 'prizes.prize_type_id')
            ->leftJoinSub($stock, 'stock', 'stock.prize_id', '=', 'prizes.id')
            ->select('prizes.*', 'prize_types.name as category', 'prize_types.animation_theme as theme', 'prize_types.is_active as category_active')
            ->selectRaw('COALESCE(stock.confirmed, 0) AS confirmed, COALESCE(stock.reserved, 0) AS reserved, prizes.quantity - COALESCE(stock.confirmed, 0) - COALESCE(stock.reserved, 0) AS available')
            ->orderBy('prizes.sort_order')->orderBy('prizes.id');
    }

    public function ticket(mixed $value, int $width, string $field = 'ticket_number'): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'Nomor harus berupa teks digit utuh.']);
        }
        $value = trim((string) $value);
        if (! preg_match('/^[0-9]{1,32}$/D', $value) || strlen($value) > $width) {
            throw ValidationException::withMessages([$field => "Gunakan 1–{$width} digit. Nomor tidak dapat dipotong."]);
        }

        return str_pad($value, $width, '0', STR_PAD_LEFT);
    }

    public function audit(Event $event, string $action, string $entity, ?int $id, mixed $old = null, mixed $new = null): void
    {
        $request = request();
        if (! $request->attributes->has('request_id')) {
            $request->attributes->set('request_id', (string) Str::uuid());
        }
        DB::table('audit_logs')->insert([
            'event_id' => $event->id, 'user_id' => $request->user()?->id, 'action' => $action,
            'entity_type' => $entity, 'entity_id' => $id, 'request_id' => $request->attributes->get('request_id'),
            'old_value' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR),
            'new_value' => $new === null ? null : json_encode($new, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function changeStage(Event $event, string $action, array $values): void
    {
        if (isset($values['phase']) && $values['phase'] !== 'batch') {
            $values['batch_draw_id'] = null;
        }
        if (isset($values['phase']) && $values['phase'] !== 'award') {
            $values['award_snapshot'] = null;
        }
        if (isset($values['phase']) && $values['phase'] !== 'history') {
            $values['history_category'] = null;
        }
        $query = $this->table($event, 'stage_states');
        $query->update($values + ['updated_at' => now(), 'revision' => DB::raw('revision + 1')]);
        $revision = (int) $query->value('revision');
        DB::afterCommit(function () use ($event, $action, $revision) {
            try {
                broadcast(new StageChanged($event->id, $action, $revision));
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
