<?php

namespace Database\Seeders;

use App\Services\EventData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || ! str_starts_with(DB::connection()->getDatabaseName(), 'silverrun_test')) {
            throw new \RuntimeException('DemoSeeder hanya dapat dijalankan di basis data silverrun_test yang terisolasi.');
        }
        $this->call(DatabaseSeeder::class);
        $event = app(EventData::class)->event();
        $now = now();
        $type = DB::table('prize_types')->insertGetId(['event_id' => $event->id, 'name' => 'Simulasi', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('prizes')->insert(['event_id' => $event->id, 'prize_type_id' => $type, 'name' => 'Hadiah Simulasi', 'quantity' => 30, 'created_at' => $now, 'updated_at' => $now]);
        foreach (range(1, 120) as $number) {
            DB::table('participants')->insert(['event_id' => $event->id, 'ticket_number' => str_pad((string) ($number * 3), 4, '0', STR_PAD_LEFT), 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
