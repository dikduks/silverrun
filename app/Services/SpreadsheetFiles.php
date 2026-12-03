<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class SpreadsheetFiles
{
    public const MAX_ROWS = 20001;

    public function rows(UploadedFile $file): array
    {
        $formats = ['xlsx' => 'Xlsx', 'xls' => 'Xls', 'csv' => 'Csv'];
        $format = $formats[strtolower($file->getClientOriginalExtension())] ?? null;
        $path = $file->getRealPath();
        if ($format === 'Xlsx') {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                $this->invalid('File .xlsx tidak dapat dibuka.');
            }
            $size = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $size += $entry['size'];
                if (str_contains(strtolower($entry['name']), 'vbaproject')) {
                    $zip->close();
                    $this->invalid('File yang berisi macro ditolak.');
                }
            }
            $zip->close();
            if ($size > 60_000_000) {
                $this->invalid('Isi spreadsheet terlalu besar setelah diekstrak.');
            }
        }

        try {
            $reader = IOFactory::createReader($format ?? 'Xlsx');
            if (! $format || ! $reader->canRead($path)) {
                $this->invalid('Jenis file harus sesuai ekstensi .xlsx, .xls, atau .csv.');
            }
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= SpreadsheetFiles::MAX_ROWS && Coordinate::columnIndexFromString($columnAddress) <= 32;
                }
            });
            if ($format === 'Csv') {
                $reader->setValueBinder(new StringValueBinder);
            }
            $reader->setReadDataOnly(true);
            $sheetInfo = $reader->listWorksheetInfo($path)[0] ?? null;
            if (! $sheetInfo || $sheetInfo['totalRows'] > self::MAX_ROWS || $sheetInfo['totalColumns'] > 32) {
                $this->invalid('Sheet pertama harus berisi maksimum 20.000 baris data dan 32 kolom.');
            }
            $reader->setLoadSheetsOnly($sheetInfo['worksheetName']);
            $book = $reader->load($path);
        } catch (ReaderException $exception) {
            $this->invalid('Spreadsheet rusak atau tidak dapat dibaca.');
        }

        $rows = [];
        $sheet = $book->getSheet(0);
        $width = min(32, $sheetInfo['totalColumns']);
        for ($row = 1; $row <= min(self::MAX_ROWS, $sheetInfo['totalRows']); $row++) {
            $cells = [];
            for ($column = 1; $column <= $width; $column++) {
                $cell = $sheet->cellExists([$column, $row]) ? $sheet->getCell([$column, $row]) : null;
                $value = $cell?->getValue();
                if ($cell?->getDataType() === DataType::TYPE_FORMULA || (is_string($value) && str_starts_with(ltrim($value), '='))) {
                    $value = ['error' => 'Formula tidak diizinkan. Ubah menjadi nilai teks.'];
                } elseif ($value !== null && ! is_scalar($value)) {
                    $value = (string) $value;
                }
                $cells[] = $value;
            }
            $rows[$row] = $cells;
        }
        $book->disconnectWorksheets();

        return $rows;
    }

    public function ticketValue(mixed $value, bool &$numeric): string
    {
        if (is_array($value)) {
            $this->invalid($value['error']);
        }
        if (is_int($value) || is_float($value)) {
            if (! is_finite((float) $value) || floor((float) $value) !== (float) $value || $value < 0 || $value > 999999999999999) {
                $this->invalid('Angka pecahan atau nilai Excel dengan presisi yang tidak aman. Gunakan sel bertipe Text.');
            }
            $numeric = true;

            return sprintf('%.0f', $value);
        }

        return is_string($value) ? trim($value) : '';
    }

    public function export(string $filename, array $sheets): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheets) {
            $book = new Spreadsheet;
            foreach ($sheets as $index => [$title, $rows]) {
                $sheet = $index === 0 ? $book->getActiveSheet() : $book->createSheet();
                $sheet->setTitle($title);
                foreach ($rows as $row => $fields) {
                    foreach (array_values($fields) as $column => $value) {
                        $sheet->setCellValueExplicit([$column + 1, $row + 1], (string) ($value ?? ''), DataType::TYPE_STRING);
                    }
                }
                if (($rows[0][0] ?? null) === 'nomor_undian') {
                    $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode('@');
                }
                $sheet->freezePane('A2');
                $sheet->getStyle('1:1')->getFont()->setBold(true);
            }
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
