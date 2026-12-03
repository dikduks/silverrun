<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\DrawEngine;
use App\Services\EventData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Pusher\Pusher;

class AccessController extends Controller
{
    public function __construct(private EventData $data, private DrawEngine $draw) {}

    public function login(Request $request): array
    {
        $credentials = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        $request->session()->regenerate();
        $this->data->audit($this->data->event(), 'auth.login', 'user', $request->user()->id);

        return $this->me($request);
    }

    public function logout(Request $request): array
    {
        $this->data->audit($this->data->event(), 'auth.logout', 'user', $request->user()->id);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true, 'csrf' => csrf_token()];
    }

    public function me(Request $request): array
    {
        $event = $this->data->event();
        Gate::authorize('operate', $event);
        $user = $request->user();

        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role,
            'event_id' => $event->id, 'event_name' => $event->name, 'csrf' => csrf_token()];
    }

    public function credential(Request $request): array
    {
        $event = $this->data->event();
        Gate::authorize('operate', $event);
        $revoke = $request->boolean('revoke');

        return $this->data->locked($event, function () use ($event, $revoke) {
            $stage = $this->draw->stage($event);
            $code = $revoke ? null : (string) random_int(10000000, 99999999);
            $this->data->table($event, 'stage_states')->update([
                'pairing_hash' => $code ? $this->hash($code) : null,
                'pairing_expires_at' => $code ? now()->addMinutes(5) : null,
                'pairing_version' => $stage->pairing_version + ($revoke ? 1 : 0),
            ]);
            $this->data->audit($event, $revoke ? 'stage.revoke' : 'stage.code_issued', 'stage_state', $stage->id);

            return ['code' => $code, 'expires_in' => $code ? 300 : 0];
        });
    }

    public function pair(Request $request): array
    {
        $code = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{8}$/D']])['code'];
        $event = $this->data->event();
        $version = $this->data->locked($event, function () use ($event, $code) {
            $stage = $this->draw->stage($event);
            abort_unless($stage->pairing_hash && now()->lt($stage->pairing_expires_at) && hash_equals($stage->pairing_hash, $this->hash($code)),
                422, 'Kode panggung salah, sudah dipakai, atau kedaluwarsa.');
            $this->data->table($event, 'stage_states')->update(['pairing_hash' => null, 'pairing_expires_at' => null]);
            $this->data->audit($event, 'stage.paired', 'stage_state', $stage->id);

            return (int) $stage->pairing_version;
        });
        $request->session()->regenerate();
        $request->session()->put('stage_access', ['event' => $event->id, 'version' => $version, 'expires' => now()->addHours(12)->timestamp]);

        return ['ok' => true, 'csrf' => csrf_token()];
    }

    public function stageEvent(Request $request): Event
    {
        $event = $this->data->event();
        if ($request->user() && Gate::allows('operate', $event)) {
            return $event;
        }
        $access = $request->session()->get('stage_access', []);
        abort_unless(($access['event'] ?? null) === $event->id && ($access['expires'] ?? 0) > now()->timestamp
            && ($access['version'] ?? null) === (int) $this->draw->stage($event)->pairing_version, 401, 'Pasangkan perangkat panggung.');

        return $event;
    }

    public function channel(Request $request): array
    {
        $event = $this->stageEvent($request);
        $input = $request->validate(['socket_id' => ['required', 'regex:/^[0-9]{1,20}\.[0-9]{1,20}$/D'], 'channel_name' => 'required|string']);
        abort_unless($input['channel_name'] === 'private-silverrun.'.$event->id, 403);
        $options = config('broadcasting.connections.reverb');
        abort_unless(config('broadcasting.default') === 'reverb' && $options['key'] && $options['secret'], 404);

        return json_decode((new Pusher($options['key'], $options['secret'], $options['app_id']))->authorizeChannel(
            $input['channel_name'], $input['socket_id']), true, flags: JSON_THROW_ON_ERROR);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }
}
