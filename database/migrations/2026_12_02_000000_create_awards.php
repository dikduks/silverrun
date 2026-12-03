<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained();
            $table->string('title', 180);
            $table->json('entries');
            $table->timestamps();
        });
        Schema::table('stage_states', fn (Blueprint $table) => $table->json('award_snapshot')->nullable());
    }

    public function down(): void
    {
        Schema::table('stage_states', fn (Blueprint $table) => $table->dropColumn('award_snapshot'));
        Schema::dropIfExists('awards');
    }
};
