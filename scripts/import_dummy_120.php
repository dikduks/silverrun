<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$event = DB::table('events')->where('status', 'active')->first();
if (!$event) { throw new RuntimeException('Acara aktif tidak ditemukan.'); }
$first = ['Aditya','Bagas','Cahyo','Dimas','Eko','Farhan','Galih','Hendra','Indra','Joko','Lutfi','Mahendra','Naufal','Prasetyo','Raka','Rizky','Satria','Tegar','Wahyu','Yoga','Alya','Bella','Citra','Dewi','Elisa','Fitri','Gita','Hana','Intan','Jasmine'];
$last = ['Pratama','Nugroho','Saputra','Wibowo','Ramadhan','Kurniawan','Putri','Lestari','Permatasari','Maharani','Anggraini','Puspita'];
$existing = array_fill_keys(DB::table('participants')->where('event_id', $event->id)->pluck('ticket_number')->all(), true);
$rows = []; $candidate = 1001;
for ($i = 0; $i < 120; $i++) {
    while (isset($existing[sprintf('%04d', $candidate)])) $candidate++;
    if ($candidate > 9999) throw new RuntimeException('Nomor empat digit tidak mencukupi.');
    $ticket = sprintf('%04d', $candidate++);
    $rows[] = ['event_id' => $event->id, 'ticket_number' => $ticket,
        'name' => $first[$i % count($first)].' '.$last[intdiv($i, count($first)) % count($last)],
        'category' => null, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()];
}
DB::transaction(function () use ($event, $rows) {
    DB::table('events')->where('id', $event->id)->lockForUpdate()->first();
    $numbers = array_column($rows, 'ticket_number');
    if (DB::table('participants')->where('event_id', $event->id)->whereIn('ticket_number', $numbers)->exists()) {
        throw new RuntimeException('Nomor telah digunakan; impor dibatalkan.');
    }
    DB::table('participants')->insert($rows);
});
$path = dirname(__DIR__).'/storage/app/dummy-nomor-undian-120.csv';
$file = fopen($path, 'wb');
fputcsv($file, ['nomor_undian', 'nama', 'kategori', 'status']);
foreach ($rows as $row) fputcsv($file, [$row['ticket_number'], $row['name'], '', 'aktif']);
fclose($file);
echo json_encode(['imported' => count($rows), 'first' => $rows[0]['ticket_number'], 'last' => end($rows)['ticket_number'], 'csv' => $path], JSON_PRETTY_PRINT).PHP_EOL;
