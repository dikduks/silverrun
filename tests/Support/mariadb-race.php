<?php

use App\Models\Event;
use App\Models\User;
use App\Services\DrawEngine;
use App\Services\EventData;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

$child = ($argv[1] ?? '') === 'worker';
$database = $child ? getenv('DB_DATABASE') : 'silverrun_test_race_'.bin2hex(random_bytes(5));
if (! is_string($database) || ! preg_match('/^silverrun_test_race_[0-9a-f]{10}$/D', $database)) {
    throw new RuntimeException('Basis data uji konkurensi tidak valid.');
}
$environment = [
    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_DATABASE' => $database, 'DB_URL' => '',
    'DB_USERNAME' => 'root', 'DB_PASSWORD' => '', 'BROADCAST_CONNECTION' => 'null', 'BCRYPT_ROUNDS' => '4',
];
foreach ($environment as $key => $value) {
    putenv($key.'='.$value);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== $database) {
    throw new RuntimeException('Uji konkurensi membutuhkan database MariaDB uji yang terisolasi.');
}

if ($child) {
    $event = app(EventData::class)->event();
    echo "READY\n";
    flush();
    try {
        $session = app(DrawEngine::class)->start($event, (int) $argv[2], [
            'prize_id' => (int) $argv[3], 'winner_count' => 1, 'idempotency_key' => $argv[4], 'countdown' => false,
        ]);
        echo ($session->wasRecentlyCreated ? 'CREATED' : 'REUSED').' '.$session->id."\n";
    } catch (HttpException $error) {
        echo 'HTTP '.$error->getStatusCode()."\n";
    }
    exit;
}

$config = config('database.connections.mariadb');
$pdo = new PDO('mysql:host='.$config['host'].';port='.$config['port'], $config['username'], $config['password']);
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $migration = new Process([PHP_BINARY, 'artisan', 'migrate', '--force', '--no-interaction'], dirname(__DIR__, 2), $environment);
    $migration->mustRun();
    app(DatabaseSeeder::class)->run();
    $event = app(EventData::class)->event();
    $user = (new User)->forceFill(['name' => 'QA MariaDB', 'email' => 'qa-race@silverrun.test', 'role' => 'operator',
        'password' => bin2hex(random_bytes(16))]);
    $user->save();
    $other = (new User)->forceFill(['name' => 'QA MariaDB 2', 'email' => 'qa-race-2@silverrun.test', 'role' => 'operator',
        'password' => bin2hex(random_bytes(16))]);
    $other->save();
    $now = now();
    $type = DB::table('prize_types')->insertGetId(['event_id' => $event->id, 'name' => 'QA', 'created_at' => $now, 'updated_at' => $now]);
    $prize = DB::table('prizes')->insertGetId(['event_id' => $event->id, 'prize_type_id' => $type, 'name' => 'QA', 'quantity' => 3, 'created_at' => $now, 'updated_at' => $now]);
    $settings = app(EventData::class)->settings($event);
    $settings['digit_count'] = 5;
    DB::table('draw_settings')->where('event_id', $event->id)->update(['options' => json_encode($settings)]);
    foreach (array_chunk(range(1, 10000), 400) as $batch) {
        DB::table('participants')->insert(array_map(fn ($i) => ['event_id' => $event->id, 'ticket_number' => sprintf('%05d', $i),
            'created_at' => $now, 'updated_at' => $now], $batch));
    }

    $begin = hrtime(true);
    $measured = app(DrawEngine::class)->start($event, $user->id, [
        'prize_id' => $prize, 'winner_count' => 1, 'idempotency_key' => (string) Str::uuid(),
    ]);
    printf("Start draw dengan %d kandidat: %.1f ms\n", $measured->eligible_count, (hrtime(true) - $begin) / 1e6);

    // Simulasikan satu sesi yang sudah selesai sebelum menguji dua operator.
    $measured->results()->update(['status' => 'confirmed', 'revealed_at' => now(), 'confirmed_at' => now()]);
    $measured->update(['status' => 'completed', 'completed_at' => now()]);

    $processes = [];
    DB::beginTransaction();
    try {
        Event::query()->lockForUpdate()->findOrFail($event->id);
        foreach ([$user, $other] as $actor) {
            $process = new Process([PHP_BINARY, __FILE__, 'worker', (string) $actor->id, (string) $prize, (string) Str::uuid()], dirname(__DIR__, 2), $environment);
            $process->start();
            $processes[] = $process;
        }
        foreach ($processes as $process) {
            if (! $process->waitUntil(fn ($type, $output) => $type === Process::OUT && str_contains($output, 'READY'))) {
                throw new RuntimeException('Proses paralel gagal dimulai.');
            }
        }
    } finally {
        DB::commit();
    }
    $outputs = '';
    foreach ($processes as $process) {
        $process->wait();
        $outputs .= $process->getOutput();
    }
    if (substr_count($outputs, 'CREATED') !== 1 || substr_count($outputs, 'HTTP 409') !== 1
        || DB::table('draw_results')->where('status', 'pending')->count() !== 1
        || DB::table('draw_sessions')->where('status', 'spinning')->count() !== 1) {
        throw new RuntimeException('Gagal memverifikasi lock event dan reservasi. '.$outputs);
    }
    echo "Konkurensi dua proses PHP: satu sesi dibuat, satu HTTP 409, satu unit direservasi.\n";
} finally {
    DB::disconnect();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
