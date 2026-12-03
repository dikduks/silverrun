<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$source = dirname(__DIR__).'/storage/app/dummy-nomor-undian-120.csv';
$handle = fopen($source, 'rb');
$rows = [['nomor_undian', 'nama_peserta', 'kategori', 'status']];
fgetcsv($handle);
while (($row = fgetcsv($handle)) !== false) $rows[] = $row;
fclose($handle);
if (count($rows) !== 121) throw new RuntimeException('Jumlah data dummy bukan 120.');
$target = dirname(__DIR__).'/storage/app/dummy-nomor-undian-120.xlsx';
$response = app(App\Services\SpreadsheetFiles::class)->export(basename($target), [['Nomor undian', $rows]]);
$output = fopen($target, 'wb');
ob_start(function ($chunk) use ($output) { fwrite($output, $chunk); return ''; });
$response->sendContent();
ob_end_clean();
fclose($output);
$book = PhpOffice\PhpSpreadsheet\IOFactory::load($target);
if ($book->getActiveSheet()->getHighestDataRow() !== 121 || $book->getActiveSheet()->getCell('B1')->getValue() !== 'nama_peserta') throw new RuntimeException('Validasi Excel gagal.');
$book->disconnectWorksheets();
echo $target.PHP_EOL;
