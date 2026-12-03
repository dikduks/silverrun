<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_states', fn (Blueprint $table) => $table->string('history_category')->nullable());
    }

    public function down(): void
    {
        Schema::table('stage_states', fn (Blueprint $table) => $table->dropColumn('history_category'));
    }
};
