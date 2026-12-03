<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role', 20)->default('operator'));
        Schema::create('events', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->id();
            $t->string('name');
            $t->date('event_date');
            $t->string('venue');
            $t->string('status', 20)->default('active');
            $t->timestamps();
        });
        Schema::create('participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->string('ticket_number', 32);
            $t->string('name')->nullable();
            $t->string('category')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['event_id', 'ticket_number']);
            $t->index(['event_id', 'is_active']);
        });
        Schema::create('prize_types', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->string('name');
            $t->string('animation_theme', 20)->default('normal');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['event_id', 'name']);
        });
        Schema::create('prizes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->foreignId('prize_type_id')->constrained();
            $t->string('name');
            $t->string('image_path')->nullable();
            $t->unsignedInteger('quantity');
            $t->string('sponsor')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['event_id', 'is_active']);
        });
        Schema::create('excluded_numbers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->foreignId('participant_id')->constrained();
            $t->string('reason', 500);
            $t->boolean('is_active')->default(true);
            $t->foreignId('excluded_by')->constrained('users');
            $t->timestamp('excluded_at');
            $t->timestamps();
            $t->unique(['event_id', 'participant_id']);
        });
        Schema::create('draw_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->unique()->constrained();
            $t->json('options');
            $t->timestamps();
        });
        Schema::create('draw_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->foreignId('prize_id')->constrained();
            $t->foreignId('operator_id')->constrained('users');
            $t->foreignId('parent_session_id')->nullable()->constrained('draw_sessions');
            $t->unsignedInteger('winner_count');
            $t->json('settings_snapshot');
            $t->json('prize_snapshot');
            $t->unsignedInteger('eligible_count');
            $t->char('pool_hash', 64);
            $t->json('candidate_ids');
            $t->string('status', 30);
            $t->uuid('idempotency_key');
            $t->char('request_hash', 64);
            $t->dateTime('started_at', 3);
            $t->dateTime('spin_at', 3);
            $t->dateTime('reveal_at', 3);
            $t->dateTime('next_at', 3)->nullable();
            $t->unsignedInteger('revealed_index')->default(0);
            $t->json('exposed_pages');
            $t->dateTime('completed_at', 3)->nullable();
            $t->boolean('stopped')->default(false);
            $t->timestamps();
            $t->unique(['event_id', 'idempotency_key']);
            $t->index(['event_id', 'status']);
        });
        Schema::create('draw_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->constrained('draw_sessions');
            $t->foreignId('participant_id')->constrained();
            $t->string('ticket_snapshot', 32);
            $t->unsignedInteger('ordinal');
            $t->string('status', 20)->default('pending');
            $t->foreignId('replacement_for_result_id')->nullable()->unique()->constrained('draw_results');
            $t->timestamp('drawn_at');
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('rejected_at')->nullable();
            $t->string('rejection_reason', 500)->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['session_id', 'participant_id']);
            $t->unique(['session_id', 'ordinal']);
            $t->index(['participant_id', 'status']);
        });
        Schema::create('import_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->string('filename');
            $t->char('file_hash', 64);
            $t->unsignedInteger('total_rows');
            $t->unsignedInteger('valid_rows');
            $t->unsignedInteger('invalid_rows');
            $t->foreignId('imported_by')->constrained('users');
            $t->timestamp('created_at');
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->string('action', 60);
            $t->string('entity_type', 60);
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->uuid('request_id');
            $t->json('old_value')->nullable();
            $t->json('new_value')->nullable();
            $t->timestamp('created_at');
            $t->index(['event_id', 'created_at']);
        });
        Schema::create('stage_states', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->unique()->constrained();
            $t->foreignId('session_id')->nullable()->constrained('draw_sessions');
            $t->foreignId('selected_prize_id')->nullable()->constrained('prizes');
            $t->string('phase', 30)->default('idle');
            $t->unsignedInteger('page_index')->default(0);
            $t->unsignedBigInteger('revision')->default(0);
            $t->unsignedBigInteger('pairing_version')->default(0);
            $t->char('pairing_hash', 64)->nullable();
            $t->timestamp('pairing_expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('import_previews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('event_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->uuid('token')->unique();
            $t->string('kind', 20);
            $t->json('payload');
            $t->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['import_previews', 'stage_states', 'audit_logs', 'import_logs', 'draw_results', 'draw_sessions', 'draw_settings', 'excluded_numbers', 'prizes', 'prize_types', 'participants', 'events'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
