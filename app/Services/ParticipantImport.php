<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParticipantImport
{
    public function __construct(private EventData $data, private SpreadsheetFiles $files) {}

    public function preview(Event $event, UploadedFile $file, array $mapping): array
    {
        $width = $this->data->settings($event)['digit_count'];
        $rows = $this->files->rows($file);
        $header = array_map(fn ($value) => is_scalar($value) ? mb_strtolower(trim((string) $value)) : '', $rows[1] ?? []);
        unset($rows[1]);

        $columns = [];
        foreach (['nomor_undian', 'nama_peserta', 'kategori', 'status'] as $field) {
            $name = mb_strtolower(trim($mapping[$field] ?? $field));
            $matches = array_keys($header, $name, true);
            if (count($matches) > 1 || (! $matches && ($field === 'nomor_undian' || isset($mapping[$field])))) {
                throw ValidationException::withMessages(['mapping' => "Header {$name} harus ada tepat satu kali di baris pertama."]);
            }
            $columns[$field] = $matches[0] ?? null;
        }

        $existing = array_fill_keys($this->data->table($event, 'participants')->pluck('ticket_number')->all(), true);
        $seen = $valid = $errors = [];
        $empty = $duplicates = $conflicts = 0;
        $numeric = false;
        foreach ($rows as $number => $row) {
            if (! array_filter($row, fn ($value) => $value !== null && $value !== '')) {
                $empty++;

                continue;
            }
            try {
                foreach ($row as $value) {
                    if (is_array($value)) {
                        throw ValidationException::withMessages(['file' => $value['error']]);
                    }
                }
                $original = $this->files->ticketValue($row[$columns['nomor_undian']] ?? null, $numeric);
                $ticket = $this->data->ticket($original, $width);
                if (isset($seen[$ticket])) {
                    $duplicates++;
                    throw ValidationException::withMessages(['file' => "Nomor {$ticket} duplikat setelah normalisasi (baris {$seen[$ticket]})."]);
                }
                $seen[$ticket] = $number;
                if (isset($existing[$ticket])) {
                    $conflicts++;
                    throw ValidationException::withMessages(['file' => "Nomor {$ticket} sudah terdaftar."]);
                }
                $name = trim((string) ($row[$columns['nama_peserta'] ?? -1] ?? ''));
                $category = trim((string) ($row[$columns['kategori'] ?? -1] ?? ''));
                $status = mb_strtolower(trim((string) ($row[$columns['status'] ?? -1] ?? '')));
                if (mb_strlen($name) > 255 || mb_strlen($category) > 255 || ! in_array($status, ['', 'aktif', 'nonaktif', 'active', 'inactive', '1', '0'], true)) {
                    throw ValidationException::withMessages(['file' => 'Nama/kategori maksimal 255 karakter dan status harus aktif atau nonaktif.']);
                }
                $valid[] = ['line' => $number, 'original' => $original, 'ticket_number' => $ticket, 'name' => $name ?: null,
                    'category' => $category ?: null, 'is_active' => ! in_array($status, ['nonaktif', 'inactive', '0'], true)];
            } catch (ValidationException $exception) {
                $errors[] = ['line' => $number, 'message' => collect($exception->errors())->flatten()->first()];
            }
        }
        $summary = ['total' => count($rows), 'valid' => count($valid), 'empty' => $empty, 'duplicates' => $duplicates,
            'conflicts' => $conflicts, 'invalid' => count($errors), 'errors' => $errors, 'sample' => array_slice($valid, 0, 30),
            'numeric_warning' => $numeric, 'token' => null];
        if ($valid && ! $errors) {
            $summary['token'] = $this->save($event, 'participants', [
                'rows' => $valid, 'width' => $width, 'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'hash' => hash_file('sha256', $file->getRealPath()), 'total' => count($rows),
            ]);
        }

        return $summary;
    }

    public function commit(Event $event, string $token): int
    {
        return $this->data->locked($event, function () use ($event, $token) {
            $this->data->requireIdle($event);
            $payload = $this->read($event, 'participants', $token);
            abort_unless((int) $this->data->settings($event)['digit_count'] === $payload['width'], 409, 'Format nomor berubah. Buat preview baru.');
            $rows = $payload['rows'];
            $now = now();
            foreach (array_chunk($rows, 300) as $chunk) {
                if ($this->data->table($event, 'participants')->whereIn('ticket_number', array_column($chunk, 'ticket_number'))->exists()) {
                    abort(409, 'Nomor pada preview sudah terdaftar. Buat preview baru.');
                }
                DB::table('participants')->insert(array_map(fn ($row) => array_diff_key($row, ['line' => true, 'original' => true])
                    + ['event_id' => $event->id, 'created_at' => $now, 'updated_at' => $now], $chunk));
            }

            $id = DB::table('import_logs')->insertGetId([
                'event_id' => $event->id, 'filename' => $payload['filename'], 'file_hash' => $payload['hash'],
                'total_rows' => $payload['total'], 'valid_rows' => count($rows), 'invalid_rows' => 0,
                'imported_by' => request()->user()->id, 'created_at' => $now,
            ]);
            $this->data->audit($event, 'participants.import', 'import_log', $id, null, ['count' => count($rows)]);
            $this->consume($event, $token);

            return count($rows);
        });
    }

    public function save(Event $event, string $kind, array $payload): string
    {
        $token = (string) Str::uuid();
        DB::table('import_previews')->where('expires_at', '<', now())->delete();
        DB::table('import_previews')->insert([
            'event_id' => $event->id, 'user_id' => request()->user()->id, 'kind' => $kind,
            'token' => $token, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'expires_at' => now()->addMinutes(20),
        ]);

        return $token;
    }

    public function read(Event $event, string $kind, string $token): array
    {
        $preview = $this->data->table($event, 'import_previews')->where('kind', $kind)->where('token', $token)
            ->where('user_id', request()->user()->id)->where('expires_at', '>', now())->lockForUpdate()->first();
        abort_unless($preview, 409, 'Preview kedaluwarsa atau sudah dipakai. Buat preview baru.');

        return json_decode($preview->payload, true, flags: JSON_THROW_ON_ERROR);
    }

    public function consume(Event $event, string $token): void
    {
        $this->data->table($event, 'import_previews')->where('token', $token)->delete();
    }
}
