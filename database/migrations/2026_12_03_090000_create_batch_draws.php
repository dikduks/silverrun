<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('batch_draws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained();
            $table->foreignId('parent_batch_id')->nullable()->constrained('batch_draws');
            $table->uuid('idempotency_key');
            $table->char('request_hash', 64);
            $table->json('session_ids');
            $table->timestamps();
            $table->unique(['event_id', 'idempotency_key']);
        });
        Schema::table('stage_states', fn (Blueprint $table) => $table->foreignId('batch_draw_id')->nullable()->constrained('batch_draws'));
    }

    public function down(): void
    {
        Schema::table('stage_states', fn (Blueprint $table) => $table->dropConstrainedForeignId('batch_draw_id'));
        Schema::dropIfExists('batch_draws');
    }
};
