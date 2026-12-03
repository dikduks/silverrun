<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EventData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function __construct(private EventData $data) {}

    public function index(): mixed
    {
        Gate::authorize('manage', $this->data->event());

        return User::query()->orderBy('name')->get(['id', 'name', 'email', 'role']);
    }

    public function credentials(Request $request): array
    {
        $event = $this->data->event();
        Gate::authorize('manage', $event);
        $actor = $request->user();
        $this->normalizeEmail($request);

        return $this->data->locked($event, function () use ($event, $request, $actor) {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($user)->authorize('manage', $event);
            $input = $request->validate([
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
                'current_password' => 'required|string|max:255',
                'password' => $this->passwordRules(false),
            ]);
            if (! Hash::check($input['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Kata sandi saat ini salah.']);
            }
            $oldEmail = $user->email;
            $user->email = $input['email'];
            $passwordChanged = isset($input['password']);
            if ($passwordChanged) {
                $user->password = $input['password'];
            }
            if ($user->isDirty()) {
                $user->save();
                $this->endOtherSessions($request, $user);
                $this->data->audit($event, 'account.credentials', 'user', $user->id, ['email' => $oldEmail],
                    ['email' => $user->email, 'password_changed' => $passwordChanged]);
            }

            return ['email' => $user->email];
        });
    }

    public function save(Request $request, ?int $id = null): mixed
    {
        $event = $this->data->event();
        Gate::authorize('manage', $event);
        $this->normalizeEmail($request);

        return $this->data->locked($event, function () use ($request, $event, $id) {
            $this->data->requireIdle($event);
            $user = $id === null ? new User : User::query()->lockForUpdate()->findOrFail($id);
            $input = $request->validate([
                'name' => 'required|string|max:255',
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
                'role' => 'required|in:admin,operator',
                'password' => $this->passwordRules($id === null),
            ]);
            abort_if($id === $request->user()->id && $input['role'] !== 'admin', 422, 'Role akun yang sedang digunakan harus tetap administrator.');
            abort_if($id === $request->user()->id && ($user->email !== $input['email'] || isset($input['password'])), 422,
                'Untuk mengubah email atau kata sandi sendiri, buka Akun administrator saya.');
            $before = $user->exists ? $user->only('name', 'email', 'role') : null;
            $profile = array_diff_key($input, ['password' => true]);
            $password = $input['password'] ?? null;
            $user->forceFill($profile + ($password ? ['password' => $password] : []))->save();
            if ($before && ($password !== null || $user->wasChanged(['email', 'role']))) {
                $this->endOtherSessions($request, $user);
            }
            $this->data->audit($event, $id === null ? 'account.create' : 'account.update', 'user', $user->id, $before,
                $profile + ['password_changed' => $password !== null]);

            return response()->json($user->only('id', 'name', 'email', 'role') + ['csrf' => csrf_token()], $id === null ? 201 : 200);
        });
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower($email)]);
        }
    }

    private function passwordRules(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'min:'.User::MIN_PASSWORD_LENGTH, 'max:72', 'confirmed',
            function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Kata sandi maksimal 72 byte.');
                }
            }];
    }

    private function endOtherSessions(Request $request, User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table('sessions')->where('user_id', $user->id)->when($user->id === $request->user()->id,
                fn ($q) => $q->where('id', '!=', $request->session()->getId()))->delete();
        }
    }
}
