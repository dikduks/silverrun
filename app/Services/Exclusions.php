<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Exclusions
{
    public function __construct(private EventData $data, private ParticipantImport $previews, private SpreadsheetFiles $files) {}

    public function preview(Event $event, ?string $input, array $checked, ?UploadedFile $file): array
    {
        $tokens = preg_split('/[\s,;]+/u', trim($input ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $errors = $missing = $duplicates = [];
        $numeric = false;
        if ($file) {
            foreach ($this->files->rows($file) as $line => $row) {
                $value = $row[0] ?? null;
                if ($value === null || $value === '' || ($line === 1 && is_string($value) && mb_strtolower(trim($value)) === 'nomor_undian')) {
                    continue;
                }
                try {
                    $tokens[] = $this->files->ticketValue($value, $numeric);
                } catch (ValidationException $exception) {
                    $errors[] = "Baris {$line}: ".collect($exception->errors())->flatten()->first();
                }
            }
        }

        $width = $this->data->settings($event)['digit_count'];
        $registered = $this->data->table($event, 'participants')->orderBy('ticket_number')->pluck('ticket_number', 'id')->all();
        $active = $this->data->table($event, 'excluded_numbers')->where('is_active', true)->pluck('participant_id')->flip();
        $lookup = array_flip($registered);
        $matched = [];
        $add = function ($id, $ticket) use (&$matched, &$duplicates) {
            if (isset($matched[$id])) {
                $duplicates[$ticket] = $ticket;
            }
            $matched[$id] = $ticket;
        };
        foreach ($checked as $id) {
            isset($registered[$id]) ? $add($id, $registered[$id]) : $missing[] = "ID {$id}";
        }
        foreach ($tokens as $token) {
            try {
                $parts = explode('-', $token);
                if (count($parts) > 2) {
                    throw ValidationException::withMessages(['input' => 'Rentang tidak valid.']);
                }
                $from = $this->data->ticket($parts[0], $width);
                if (count($parts) === 1) {
                    isset($lookup[$from]) ? $add($lookup[$from], $from) : $missing[] = $token;

                    continue;
                }
                $to = $this->data->ticket($parts[1], $width);
                if (strcmp($from, $to) > 0) {
                    throw ValidationException::withMessages(['input' => 'Awal rentang melebihi akhir.']);
                }
                $found = false;
                foreach ($registered as $id => $ticket) {
                    if (strcmp($ticket, $to) > 0) {
                        break;
                    }
                    if (strcmp($ticket, $from) >= 0) {
                        $add($id, $ticket);
                        $found = true;
                    }
                }
                if (! $found) {
                    $missing[] = $token;
                }
            } catch (ValidationException $exception) {
                $errors[] = $token.': '.collect($exception->errors())->flatten()->first();
            }
        }

        $already = array_intersect_key($matched, $active->all());
        $changes = array_diff_key($matched, $already);
        $token = $changes && ! $errors && ! $missing ? $this->previews->save($event, 'exclusions', ['participants' => $changes]) : null;

        return ['token' => $token, 'matched' => count($matched), 'count' => count($changes), 'already' => count($already),
            'sample' => array_values(array_slice($changes, 0, 100)), 'missing' => $missing, 'errors' => $errors,
            'duplicates' => array_values($duplicates), 'numeric_warning' => $numeric];
    }

    public function commit(Event $event, string $token, string $reason): int
    {
        return $this->data->locked($event, function () use ($event, $token, $reason) {
            $this->data->requireIdle($event);
            $participants = $this->previews->read($event, 'exclusions', $token)['participants'];
            $now = now();
            $actor = request()->user()->id;
            foreach (array_chunk($participants, 250, true) as $chunk) {
                $ids = array_keys($chunk);
                $actual = $this->data->table($event, 'participants')->whereIn('id', $ids)->pluck('ticket_number', 'id')->all();
                if ($actual != $chunk || $this->data->table($event, 'excluded_numbers')->whereIn('participant_id', $ids)->where('is_active', true)->exists()) {
                    abort(409, 'Data peserta atau pengecualian berubah. Buat preview baru.');
                }
                DB::table('excluded_numbers')->upsert(array_map(fn ($id) => [
                    'event_id' => $event->id, 'participant_id' => $id, 'reason' => $reason, 'is_active' => true,
                    'excluded_by' => $actor, 'excluded_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ], $ids), ['event_id', 'participant_id'], ['reason', 'is_active', 'excluded_by', 'excluded_at', 'updated_at']);
            }
            $this->data->audit($event, 'exclusions.add', 'excluded_number', null, null, ['participant_ids' => array_keys($participants), 'reason' => $reason]);
            $this->previews->consume($event, $token);

            return count($participants);
        });
    }
}
