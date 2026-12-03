<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getDatabaseName();
if (! app()->environment('testing') || ! preg_match('/^silverrun_test_e2e_[0-9a-f]{10}$/D', $database)) {
    throw new RuntimeException('Fixture harus memakai basis data pengujian browser yang terisolasi.');
}

if (in_array($argv[1], ['create', 'drop'], true)) {
    $config = config('database.connections.mariadb');
    $pdo = new PDO('mysql:host='.$config['host'].';port='.$config['port'], $config['username'], $config['password']);
    $statement = $argv[1] === 'create' ? 'CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' : 'DROP DATABASE IF EXISTS `'.$database.'`';
    $pdo->exec($statement);
    if ($argv[1] === 'create') {
        echo "Database QA browser: {$database}\n";
    }
    exit;
}

app(DemoSeeder::class)->run();
(new User)->forceFill([
    'name' => 'Panitia QA', 'email' => 'admin.qa@silverrun.test', 'role' => 'admin',
    'password' => getenv('SILVERRUN_BROWSER_PASSWORD'),
])->save();
