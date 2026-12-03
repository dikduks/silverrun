<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\DrawEngine;
use App\Services\EventData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PrizeController extends Controller
{
    public function __construct(private EventData $data) {}

    private function event(bool $manage = false): Event
    {
        $event = $this->data->event();
        Gate::authorize($manage ? 'manage' : 'operate', $event);

        return $event;
    }

    public function prizes(): mixed
    {
        return $this->data->prizes($this->event())->get();
    }

    public function types(): mixed
    {
        return $this->data->table($this->event(), 'prize_types')->orderBy('name')->get();
    }

    public function saveType(Request $request, ?int $id = null): mixed
    {
        $event = $this->event(true);
        $input = $request->validate(['name' => 'required|string|max:180', 'animation_theme' => 'required|in:normal,special,grand', 'is_active' => 'boolean']);

        return $this->data->locked($event, function () use ($event, $input, $id) {
            $this->data->requireIdle($event);
            if ($this->data->table($event, 'prize_types')->where('name', $input['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Kategori hadiah sudah ada.']);
            }

            return $this->save($event, 'prize_types', $id, $input);
        });
    }

    public function savePrize(Request $request, ?int $id = null): mixed
    {
        $event = $this->event(true);
        $input = $request->validate(['name' => 'required|string|max:180', 'prize_type_id' => 'required|integer|min:1',
            'quantity' => 'required|integer|min:1|max:2147483647', 'sponsor' => 'nullable|string|max:180',
            'sort_order' => 'integer|min:0|max:2147483647', 'is_active' => 'boolean']);

        return $this->data->locked($event, function () use ($event, $input, $id) {
            $this->data->requireIdle($event);
            abort_unless($this->data->table($event, 'prize_types')->where('id', $input['prize_type_id'])->exists(), 422, 'Kategori hadiah tidak ditemukan.');
            if ($id !== null) {
                $prize = $this->data->prizes($event)->where('prizes.id', $id)->first() ?? abort(404);
                abort_if($input['quantity'] < $prize->confirmed + $prize->reserved, 422, 'Stok lebih kecil daripada unit yang sudah dipakai atau dipesan.');
            }

            return $this->save($event, 'prizes', $id, $input);
        });
    }

    private function save(Event $event, string $table, ?int $id, array $input): mixed
    {
        $values = $input + ['updated_at' => now()];
        $query = $this->data->table($event, $table)->where('id', $id);
        $prior = $id === null ? null : ($query->first() ?? abort(404));
        if ($prior) {
            $query->update($values);
        } else {
            $id = DB::table($table)->insertGetId($values + ['event_id' => $event->id, 'created_at' => now()]);
        }
        $this->data->audit($event, $table.'.save', $table, $id, $prior, $input);

        return response()->json(['id' => $id], $prior ? 200 : 201);
    }

    public function settings(): array
    {
        return $this->data->settings($this->event());
    }

    public function updateSettings(Request $request): array
    {
        $event = $this->event(true);
        $input = $request->validate(DrawEngine::rules(true));

        return $this->data->locked($event, function () use ($event, $input) {
            $this->data->requireIdle($event);
            $old = $this->data->settings($event);
            if (isset($input['digit_count']) && (int) $input['digit_count'] !== (int) $old['digit_count']) {
                abort_if($this->data->table($event, 'participants')->exists(), 409, 'Atur lebar nomor sebelum mendaftarkan peserta pertama.');
            }
            $next = array_replace($old, $input);
            foreach (EventData::DEFAULTS as $key => $default) {
                settype($next[$key], $key === 'digit_delay' ? 'double' : gettype($default));
            }
            $this->data->table($event, 'draw_settings')->update(['options' => json_encode($next, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            $this->data->audit($event, 'settings.save', 'draw_settings', null, $old, $next);

            return $next;
        });
    }
}
