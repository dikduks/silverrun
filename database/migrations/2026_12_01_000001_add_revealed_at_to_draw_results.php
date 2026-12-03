<?php

use App\Models\DrawSession;
use App\Services\DrawEngine;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('draw_results', fn (Blueprint $table) => $table->timestamp('revealed_at')->nullable());
        $draw = app(DrawEngine::class);
        foreach (DrawSession::query()->lazyById() as $session) {
            $size = $draw->pageSize($session);
            foreach ($session->exposed_pages as $page) {
                DB::table('draw_results')->where('session_id', $session->id)
                    ->whereBetween('ordinal', [($page * $size) + 1, ($page + 1) * $size])
                    ->update(['revealed_at' => $session->reveal_at]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('draw_results', fn (Blueprint $table) => $table->dropColumn('revealed_at'));
    }
};
