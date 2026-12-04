<?php

namespace Tests\Feature;

use App\Models\DrawSession;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SilverRunTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $prize;

    private int $event;

    public function test_batch_draw_reveals_all_before_confirmation_and_redraws_rejected_slot(): void
    {
        $this->tickets(12);
        $key = (string) Str::uuid();
        $request = ['items' => array_fill(0, 3, ['prize_id' => $this->prize]),
            'idempotency_key' => $key, 'spin_duration' => 3, 'countdown' => false];
        $batch = $this->postJson('/api/draw/batch/start', $request)->assertOk()->assertJsonCount(3, 'items')->json();
        $this->postJson('/api/draw/batch/start', $request)->assertOk()->assertJsonPath('id', $batch['id']);
        $this->assertDatabaseCount('draw_results', 3);
        $this->assertCount(3, DB::table('draw_results')->distinct()->pluck('participant_id'));
        $this->getJson('/api/stage/state')->assertJsonPath('phase', 'batch')->assertJsonCount(3, 'batch.items');
        $first = $batch['items'][0];
        $this->postJson('/api/draw/sessions/'.$first['session_id'].'/confirm', ['result_ids' => [$first['result_id']]])->assertStatus(409);
        $this->travel(15)->seconds();
        $ready = $this->getJson('/api/draw/batch/current')->assertOk()->assertJsonPath('all_revealed', true)->json();
        $this->getJson('/api/stage/state')->assertJsonPath('batch.all_revealed', true);
        $this->postJson('/api/draw/sessions/'.$first['session_id'].'/confirm', ['result_ids' => [$first['result_id']]])->assertOk();
        $rejected = $ready['items'][1];
        $this->postJson('/api/draw/sessions/'.$rejected['session_id'].'/reject', ['result_ids' => [$rejected['result_id']], 'reason' => 'Tidak hadir'])->assertOk();
        $last = $ready['items'][2];
        $this->postJson('/api/draw/sessions/'.$last['session_id'].'/confirm', ['result_ids' => [$last['result_id']]])->assertOk();
        $replacement = $this->postJson('/api/draw/batch/start', ['items' => [['parent_session_id' => $rejected['session_id'], 'result_id' => $rejected['result_id']]],
            'idempotency_key' => (string) Str::uuid(), 'spin_duration' => 3, 'countdown' => false])->assertOk()->json();
        $this->assertCount(3, $replacement['items']);
        $this->assertDatabaseHas('draw_results', ['session_id' => $replacement['items'][1]['session_id'], 'replacement_for_result_id' => $rejected['result_id']]);
    }

    public function test_awarding_preserves_bibs_and_does_not_change_draw_eligibility(): void
    {
        $this->tickets(10);
        $input = ['title' => 'Juara Putra', 'entries' => [
            ['label' => 'Juara 1', 'name' => 'Andi Pratama', 'bib' => '0001'], ['label' => 'Juara 2', 'name' => 'Budi Santoso', 'bib' => '0042'],
            ['label' => 'Juara 3', 'bib' => '9999'],
        ]];
        $id = $this->postJson('/api/awards', $input)->assertCreated()->json('id');
        $this->postJson('/api/awards', array_replace($input, ['entries' => [['label' => 'Juara 1', 'bib' => '1.5']]]))->assertUnprocessable();
        $this->postJson('/api/awards/'.$id.'/present')->assertOk()->assertJsonPath('phase', 'award')
            ->assertJsonPath('award.entries.0.bib', '0001')->assertJsonPath('award.entries.0.name', 'Andi Pratama')
            ->assertJsonPath('award.entries.2.bib', '9999');
        $this->getJson('/api/stage/state')->assertJsonPath('award.title', 'Juara Putra');
        $this->patchJson('/api/awards/'.$id, array_replace($input, ['title' => 'Putra Tercepat']))->assertOk();
        $this->getJson('/api/stage/state')->assertJsonPath('award.title', 'Juara Putra');
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 10);
        $this->assertDatabaseCount('draw_results', 0);
        $this->postJson('/api/awards/'.$id.'/present', ['page_index' => 1])->assertUnprocessable();
        $this->postJson('/api/stage/award/idle')->assertOk()->assertJsonPath('phase', 'idle');
        $this->postJson('/api/stage/award/idle')->assertConflict();
        $this->postJson('/api/draw/start', ['prize_id' => $this->prize, 'winner_count' => 1, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->postJson('/api/awards/'.$id.'/present')->assertConflict();
        $this->patchJson('/api/awards/'.$id, $input)->assertConflict();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->event = DB::table('events')->value('id');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
        $type = $this->postJson('/api/prize-types', ['name' => 'Hiburan', 'animation_theme' => 'normal'])->assertCreated()->json('id');
        $this->prize = $this->postJson('/api/prizes', ['name' => 'Sepatu', 'prize_type_id' => $type, 'quantity' => 105])->assertCreated()->json('id');
    }

    public function test_excel_preview_mapping_formula_duplicate_and_export(): void
    {
        $file = $this->xlsx([['Bib', 'Nama'], ['0001', 'Peserta pertama'], ['1', 'Duplikat'], ['=1+2', 'Formula'], ['bad', 'Invalid']]);
        $this->preview($file)->assertOk()->assertJsonPath('valid', 1)->assertJsonPath('duplicates', 1)
            ->assertJsonPath('invalid', 3)->assertJsonPath('token', null)->assertJsonPath('sample.0.ticket_number', '0001');

        $file = $this->xlsx([['Bib', 'Nama'], ['0001', 'Peserta pertama'], [321, 'Perserta kedua'], [null, null], ['0045', 'Aman']]);
        $preview = $this->preview($file)->assertOk()->assertJsonPath('valid', 3)->assertJsonPath('empty', 1)
            ->assertJsonPath('numeric_warning', true)->assertJsonPath('sample.1.ticket_number', '0321');
        $token = $preview->json('token');
        $this->postJson('/api/participants/import/commit', ['token' => $token])->assertCreated()->assertJson(['imported' => 3]);
        $this->postJson('/api/participants/import/commit', ['token' => $token])->assertConflict();
        $this->preview($file)->assertOk()->assertJsonPath('conflicts', 3);
        $this->assertDatabaseHas('participants', ['ticket_number' => '0001']);
        $this->assertDatabaseMissing('participants', ['ticket_number' => '0002']);

        $download = $this->get('/api/participants/export')->assertDownload('peserta-silver-run.xlsx');
        $temporary = tempnam(sys_get_temp_dir(), 'silverrun');
        try {
            file_put_contents($temporary, $download->streamedContent());
            $sheet = IOFactory::createReader('Xlsx')->load($temporary)->getActiveSheet();
            self::assertSame('0001', $sheet->getCell('A2')->getValue());
            self::assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
        } finally {
            unlink($temporary);
        }
    }

    public function test_csv_participants_and_exclusion_preview_and_restoration(): void
    {
        $file = UploadedFile::fake()->createWithContent('peserta.csv', "nomor_undian,nama_peserta\n0100,Peserta A\n0120,Peserta B\n0200,Peserta C\n");
        $preview = $this->post('/api/participants/import/preview', ['file' => $file], ['Accept' => 'application/json'])->assertOk();
        $this->postJson('/api/participants/import/commit', ['token' => $preview->json('token')])->assertCreated();
        $this->postJson('/api/exclusions/preview', ['input' => '0100-0120,0999 bad'])
            ->assertOk()->assertJsonPath('matched', 2)->assertJsonPath('token', null)->assertJsonPath('missing.0', '0999');

        $file = UploadedFile::fake()->createWithContent('kecuali.csv', "nomor_undian\n0100\n");
        $preview = $this->post('/api/exclusions/preview', ['file' => $file, 'input' => '0100-0120'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('count', 2)->assertJsonPath('duplicates.0', '0100');
        $this->postJson('/api/exclusions', ['token' => $preview->json('token'), 'reason' => 'Nomor panitia'])->assertCreated();
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 1)->assertJsonPath('exclusions', 2);
        $id = DB::table('excluded_numbers')->value('id');
        $this->patchJson('/api/exclusions/'.$id, ['is_active' => false, 'reason' => 'Koreksi nomor'])->assertOk();
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 2);
        $this->assertDatabaseCount('participants', 3);
    }

    public function test_legacy_xls_keeps_text_numbers(): void
    {
        $preview = $this->preview($this->xlsx([['Bib', 'Nama'], ['0007', 'Peserta A']], true));
        $preview->assertOk()->assertJsonPath('sample.0.ticket_number', '0007');
        $this->postJson('/api/participants/import/commit', ['token' => $preview->json('token')])->assertCreated();
        $this->assertDatabaseHas('participants', ['ticket_number' => '0007']);
    }

    public function test_admin_can_manage_operator_account_without_exposing_password(): void
    {
        $input = ['name' => 'Petugas undian', 'email' => 'petugas@silverrun.test', 'role' => 'operator',
            'password' => 'qa-password-synthetic', 'password_confirmation' => 'qa-password-synthetic'];
        $id = $this->postJson('/api/accounts', $input)->assertCreated()->assertJsonMissingPath('password')->json('id');
        $this->assertDatabaseHas('users', ['id' => $id, 'role' => 'operator']);
        $this->assertDatabaseMissing('users', ['id' => $id, 'password' => $input['password']]);
        $this->patchJson('/api/accounts/'.$id, ['name' => 'Panitia', 'email' => $input['email'], 'role' => 'operator'])->assertOk();
        $this->actingAs(User::findOrFail($id))->getJson('/api/accounts')->assertForbidden();
    }

    public function test_first_administrator_can_be_created_from_cli(): void
    {
        $this->artisan('silverrun:user', ['email' => 'admin-baru@silverrun.test', '--name' => 'Admin Baru'])
            ->expectsQuestion('Masukkan kata sandi (minimal 4 karakter)', 'b4ru')
            ->expectsQuestion('Ulangi kata sandi', 'b4ru')
            ->expectsOutput('Akun disimpan.')
            ->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'admin-baru@silverrun.test', 'role' => 'admin']);
    }

    public function test_admin_credentials_require_current_password_and_accept_four_characters(): void
    {
        $this->admin->forceFill(['password' => 'lama'])->save();
        $input = ['email' => 'admin-ubah@silverrun.test', 'current_password' => 'lama', 'password' => 'b4ru', 'password_confirmation' => 'b4ru'];
        $this->patchJson('/api/me/credentials', array_replace($input, ['current_password' => 'salah']))
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->patchJson('/api/me/credentials', array_replace($input, ['password' => '123', 'password_confirmation' => '123']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->patchJson('/api/me/credentials', $input)->assertOk()->assertExactJson(['email' => $input['email']]);
        $this->assertCredentials(['email' => $input['email'], 'password' => 'b4ru'], 'web');
    }

    public function test_stage_history_is_paginated_by_historical_category_and_only_confirmed(): void
    {
        $this->tickets(12);
        $start = fn (int $prize, int $count) => $this->postJson('/api/draw/start', ['prize_id' => $prize,
            'winner_count' => $count, 'idempotency_key' => (string) Str::uuid(), 'countdown' => false])->assertCreated();
        $first = $start($this->prize, 8);
        $this->postJson('/api/stage/history', ['category' => 'Hiburan'])->assertConflict();
        $this->travel(8)->seconds();
        $this->getJson('/api/stage/state')->assertOk();
        $path = '/api/draw/sessions/'.$first->json('session_id');
        $ids = array_column($first->json('results'), 'id');
        $rejected = array_pop($ids);
        $this->postJson($path.'/reject', ['result_ids' => [$rejected], 'reason' => 'Tidak hadir'])->assertOk();
        $this->postJson($path.'/confirm', ['result_ids' => $ids])->assertOk();
        $other = $this->postJson('/api/prize-types', ['name' => 'Utama', 'animation_theme' => 'grand'])->assertCreated()->json('id');
        $prize = $this->postJson('/api/prizes', ['name' => 'Sepeda', 'prize_type_id' => $other, 'quantity' => 2])->assertCreated()->json('id');
        $second = $start($prize, 1);
        $this->travel(8)->seconds();
        $this->postJson('/api/draw/sessions/'.$second->json('session_id').'/confirm', ['result_ids' => [$second->json('results.0.id')]])->assertOk();

        $this->getJson('/api/draw/history/categories')->assertOk()->assertJsonFragment(['category' => 'Hiburan', 'total' => 7])
            ->assertJsonFragment(['category' => 'Utama', 'total' => 1]);
        $this->getJson('/api/draw/history?category=Utama')->assertOk()->assertJsonPath('total', 1);
        $presentation = $this->postJson('/api/stage/history', ['category' => 'Hiburan'])->assertOk()
            ->assertJsonPath('phase', 'history')->assertJsonPath('history.total', 7)->assertJsonPath('page_count', 2)
            ->assertJsonCount(6, 'history.entries')->assertJsonPath('history.entries.0.prize', 'Sepatu');
        $this->assertSame(['ticket', 'prize'], array_keys($presentation->json('history.entries.0')));
        $this->postJson('/api/stage/history', ['category' => 'Hiburan', 'page_index' => 1])->assertOk()->assertJsonCount(1, 'history.entries');
        $this->getJson('/api/stage/state')->assertJsonPath('page_index', 1);
        $this->postJson('/api/stage/history', ['category' => 'Hiburan', 'page_index' => 2])->assertUnprocessable();
        $this->postJson('/api/stage/reset')->assertOk()->assertJsonPath('phase', 'idle');
    }

    public function test_stock_recovery_idempotency_rejection_and_replacement(): void
    {
        $this->tickets(30);
        $body = ['prize_id' => $this->prize, 'winner_count' => 23, 'idempotency_key' => (string) Str::uuid(), 'page_size' => 12, 'countdown' => false];
        foreach ([0, -1, 1.5, null, 31] as $invalid) {
            $this->postJson('/api/draw/start', array_replace($body, ['winner_count' => $invalid]))->assertUnprocessable();
        }
        $start = $this->postJson('/api/draw/start', $body)->assertCreated()->assertJsonPath('results.0.ticket', null);
        $id = $start->json('session_id');
        $path = '/api/draw/sessions/'.$id;
        $this->postJson('/api/draw/start', $body)->assertOk()->assertJsonPath('session_id', $id);
        $this->postJson('/api/draw/start', array_replace($body, ['winner_count' => 22]))->assertConflict();
        $this->postJson('/api/draw/start', array_replace($body, ['idempotency_key' => (string) Str::uuid()]))->assertConflict();
        $this->assertDatabaseCount('draw_sessions', 1);
        $this->assertDatabaseCount('draw_results', 23);
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 7)->assertJsonPath('prizes.0.available', '82');
        $this->postJson('/api/participants', ['ticket_number' => '9999'])->assertConflict();
        $this->postJson('/api/stage/reset')->assertConflict();

        $first = $start->json('results.0.id');
        $this->postJson($path.'/confirm', ['result_ids' => [$first]])->assertConflict();
        $original = DrawSession::findOrFail($id)->results()->orderBy('ordinal')->pluck('ticket_snapshot')->all();
        self::assertCount(23, array_unique($original));
        $this->getJson('/api/draw/history?ticket='.$original[0])->assertJsonPath('total', 0);
        $this->postJson($path.'/stop')->assertOk();
        $this->postJson($path.'/stop')->assertOk();
        $this->travel(1)->seconds();
        $this->getJson('/api/stage/state')->assertOk()->assertJsonPath('phase', 'winner')->assertJsonPath('numbers', array_slice($original, 0, 12))->assertJsonMissingPath('participant');
        $this->postJson($path.'/confirm', ['result_ids' => [$start->json('results.12.id')]])->assertConflict();
        $this->postJson($path.'/reject', ['result_ids' => [$first]])->assertUnprocessable();
        $this->postJson($path.'/reject', ['result_ids' => [$first], 'reason' => 'Tidak hadir'])->assertOk();
        $this->postJson($path.'/advance')->assertOk()->assertJsonPath('page_index', 1);
        $allOther = array_column(array_slice($start->json('results'), 1), 'id');
        $this->postJson($path.'/confirm', ['result_ids' => $allOther])->assertOk()->assertJsonPath('status', 'completed');
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 7)->assertJsonPath('prizes.0.available', '83');
        $reasons = $this->getJson('/api/draw/history?status=rejected')->assertOk()->assertJsonPath('data.0.reason', 'Tidak hadir');
        self::assertSame($original[0], $reasons->json('data.0.ticket'));

        $nextRequest = ['result_ids' => [$first], 'idempotency_key' => (string) Str::uuid()];
        $next = $this->postJson($path.'/redraw', $nextRequest)->assertCreated()->json('session_id');
        $this->postJson($path.'/redraw', $nextRequest)->assertOk()->assertJsonPath('session_id', $next);
        $replacement = DrawSession::findOrFail($next)->results()->first();
        self::assertNotContains($replacement->ticket_snapshot, $original);
        self::assertSame($first, $replacement->replacement_for_result_id);
        $this->travel(12)->seconds();
        $this->postJson('/api/draw/sessions/'.$next.'/reject', ['result_ids' => [$replacement->id], 'reason' => 'Tidak hadir'])->assertOk();
        $this->postJson($path.'/redraw', array_replace($nextRequest, ['idempotency_key' => (string) Str::uuid()]))->assertConflict();
        $this->postJson('/api/draw/sessions/'.$next.'/redraw', ['result_ids' => [$replacement->id], 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->get('/api/draw/export')->assertDownload('hasil-silver-run.xlsx');
    }

    public function test_individual_reveal_role_and_revocable_stage_access(): void
    {
        $this->tickets(3);
        $operator = User::factory()->create(['role' => 'operator']);
        $this->actingAs($operator);
        $this->getJson('/api/participants')->assertForbidden();
        $this->putJson('/api/settings', ['allow_repeat' => true])->assertForbidden();
        $code = $this->postJson('/api/stage/credential')->assertOk()->json('code');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/stage/state')->assertUnauthorized();
        $this->postJson('/api/stage/pair', ['code' => $code])->assertOk();
        $this->getJson('/api/stage/state')->assertOk()->assertJsonPath('phase', 'idle');
        $this->postJson('/api/stage/pair', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/draw/start')->assertUnauthorized();

        $this->actingAs($operator);
        $id = $this->postJson('/api/draw/start', ['prize_id' => $this->prize, 'winner_count' => 3, 'idempotency_key' => (string) Str::uuid(),
            'reveal_mode' => 'individual', 'animation_mode' => 'simultaneous', 'auto_advance' => true, 'page_interval' => 3])->assertCreated()->json('session_id');
        $this->travel(11)->seconds();
        $this->getJson('/api/stage/state')->assertJsonPath('phase', 'winner')->assertJsonCount(1, 'numbers')->assertJsonPath('page_index', 0)
            ->assertJsonMissingPath('settings.allow_repeat');
        $this->postJson('/api/stage/page', ['page_index' => 2, 'session_id' => $id])->assertUnprocessable();
        $this->travel(4)->seconds();
        $this->getJson('/api/stage/state')->assertJsonPath('page_index', 1);
        $this->postJson('/api/draw/sessions/'.$id.'/advance')->assertOk()->assertJsonPath('page_index', 2);
        $this->postJson('/api/stage/credential', ['revoke' => true])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/stage/state')->assertUnauthorized();
    }

    public function test_repeat_policy_and_large_manual_count(): void
    {
        $this->tickets(100);
        $body = ['prize_id' => $this->prize, 'winner_count' => 100, 'countdown' => false, 'page_size' => 20];
        $session = $this->postJson('/api/draw/start', $body + ['idempotency_key' => (string) Str::uuid()])->assertCreated()->json();
        $this->travel(8)->seconds();
        $this->getJson('/api/stage/state')->assertJsonCount(20, 'numbers');
        for ($page = 1; $page < 5; $page++) {
            $this->postJson('/api/stage/page', ['page_index' => $page, 'session_id' => $session['session_id']])->assertOk();
        }
        $this->postJson('/api/draw/sessions/'.$session['session_id'].'/confirm', ['result_ids' => array_column($session['results'], 'id')])->assertOk();
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 0)->assertJsonPath('won', 100);
        $this->putJson('/api/settings', ['allow_repeat' => true])->assertOk();
        $this->getJson('/api/dashboard')->assertJsonPath('eligible', 100);
        $this->postJson('/api/draw/start', array_replace($body, ['winner_count' => 6, 'idempotency_key' => (string) Str::uuid()]))->assertUnprocessable();
        $this->postJson('/api/draw/start', array_replace($body, ['winner_count' => 5, 'idempotency_key' => (string) Str::uuid()]))->assertCreated();
    }

    private function preview(UploadedFile $file): mixed
    {
        return $this->post('/api/participants/import/preview', ['file' => $file, 'mapping' => ['nomor_undian' => 'Bib', 'nama_peserta' => 'Nama']], ['Accept' => 'application/json']);
    }

    private function xlsx(array $cells, bool $legacy = false): UploadedFile
    {
        $book = new Spreadsheet;
        foreach ($cells as $row => $values) {
            foreach ($values as $column => $value) {
                if (is_string($value) && ctype_digit($value)) {
                    $book->getActiveSheet()->setCellValueExplicit([$column + 1, $row + 1], $value, DataType::TYPE_STRING);
                } else {
                    $book->getActiveSheet()->setCellValue([$column + 1, $row + 1], $value);
                }
            }
        }
        $writer = $legacy ? new Xls($book) : new Xlsx($book);
        $writer->setPreCalculateFormulas(false);
        ob_start();
        $writer->save('php://output');

        return UploadedFile::fake()->createWithContent($legacy ? 'test.xls' : 'test.xlsx', ob_get_clean());
    }

    private function tickets(int $count): void
    {
        DB::table('participants')->insert(array_map(fn ($i) => ['event_id' => $this->event,
            'ticket_number' => str_pad((string) ($i * 7), 4, '0', STR_PAD_LEFT), 'name' => 'Nama rahasia',
            'created_at' => now(), 'updated_at' => now()], range(1, $count)));
    }
}
