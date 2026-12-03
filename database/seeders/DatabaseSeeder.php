<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Services\EventData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $event = Event::firstOrCreate(['name' => 'Polkesma Silver Run 2026'], [
            'event_date' => '2026-12-05', 'venue' => 'Kampus Utama Poltekkes Kemenkes Malang', 'status' => 'active',
        ]);
        DB::table('draw_settings')->insertOrIgnore(['event_id' => $event->id,
            'options' => json_encode(EventData::DEFAULTS, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('stage_states')->insertOrIgnore(['event_id' => $event->id, 'created_at' => now(), 'updated_at' => now()]);
    }
}
