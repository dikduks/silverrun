<?php

use App\Models\User;
use App\Services\EventData;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

Artisan::command('silverrun:user {email} {--role=admin} {--name=} {--reset}', function () {
    $email = mb_strtolower($this->argument('email'));
    $role = $this->option('role');
    $name = $this->option('name') ?: ($role === 'admin' ? 'Administrator' : 'Operator');
    $existing = User::where('email', $email)->first();
    if ($existing && ! $this->option('reset')) {
        $this->error('Akun sudah terdaftar. Gunakan --reset untuk memperbarui akun.');

        return 1;
    }
    $minimum = User::MIN_PASSWORD_LENGTH;
    $password = $this->secret("Masukkan kata sandi (minimal {$minimum} karakter)");
    $validator = Validator::make(compact('email', 'name', 'role', 'password'), [
        'email' => 'required|email|max:255', 'name' => 'required|string|max:255',
        'role' => 'required|in:admin,operator', 'password' => "required|string|min:{$minimum}|max:72",
    ]);
    if ($validator->fails() || strlen($password) > 72 || $password !== $this->secret('Ulangi kata sandi')) {
        $this->error($validator->errors()->first() ?: (strlen($password) > 72 ? 'Kata sandi maksimal 72 byte.' : 'Kata sandi tidak cocok.'));

        return 1;
    }
    $user = $existing ?? new User;
    $user->forceFill(compact('email', 'name', 'role', 'password'))->save();
    if ($existing && config('session.driver') === 'database') {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
    $event = app(EventData::class)->event();
    app(EventData::class)->audit($event, $existing ? 'account.reset' : 'account.create', 'user', $user->id, null, ['role' => $role]);
    $this->info('Akun disimpan.');

    return 0;
})->purpose('Membuat atau mereset akun lokal Silver Run');
