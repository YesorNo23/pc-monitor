<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_admin')->default(false);
        });

        Schema::create('agents', function (Blueprint $table): void {
            $table->id();
            $table->char('agent_id', 32)->unique();
            $table->string('agent_name')->default('');
            $table->string('agent_version', 40)->nullable();
            $table->string('location')->default('');
            $table->string('hostname')->default('');
            $table->string('platform', 20)->default('');
            $table->string('arch', 30)->default('');
            $table->unsignedSmallInteger('cpu_cores')->default(1);
            $table->string('logged_user')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('mac', 32)->nullable();
            $table->jsonb('interfaces')->nullable();
            $table->jsonb('system_info')->nullable();
            $table->unsignedInteger('interval_seconds')->default(300);
            $table->unsignedInteger('config_version')->default(0);
            $table->char('effective_config_hash', 64)->nullable();
            $table->jsonb('health_disks')->nullable();
            $table->boolean('pending_reboot')->nullable();
            $table->timestampTz('last_reported_at')->nullable()->index();
            $table->timestampsTz();
        });

        Schema::create('global_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->jsonb('agent_config');
            $table->timestampsTz();
        });

        DB::table('global_settings')->insert([
            'id' => 1,
            'agent_config' => json_encode(config('pc-monitor.default_agent_config'), JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('agent_config_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete()->unique();
            $table->jsonb('overrides');
            $table->timestampsTz();
        });

        Schema::create('metric_samples', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->timestampTz('sampled_at')->index();
            $table->decimal('cpu_idle', 24, 0)->nullable();
            $table->decimal('cpu_total', 24, 0)->nullable();
            $table->decimal('cpu_percent', 7, 3)->nullable();
            $table->decimal('memory_total', 24, 0)->nullable();
            $table->decimal('memory_available', 24, 0)->nullable();
            $table->decimal('ram_percent', 7, 3)->nullable();
            $table->jsonb('drives')->nullable();
            $table->jsonb('disk_io')->nullable();
            $table->jsonb('raw_metrics')->nullable();
            $table->index(['agent_id', 'sampled_at']);
        });

        Schema::create('process_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete()->unique();
            $table->timestampTz('sampled_at');
            $table->jsonb('processes');
            $table->timestampsTz();
        });

        Schema::create('process_top_samples', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->timestampTz('sampled_at')->index();
            $table->jsonb('top_processes');
            $table->index(['agent_id', 'sampled_at']);
        });

        Schema::create('health_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->char('event_hash', 64)->unique();
            $table->string('log', 40)->default('');
            $table->string('provider')->default('');
            $table->unsignedInteger('event_id')->default(0);
            $table->timestampTz('occurred_at')->nullable();
            $table->timestampTz('received_at')->useCurrent()->index();
            $table->text('message')->nullable();
            $table->index(['agent_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_events');
        Schema::dropIfExists('process_top_samples');
        Schema::dropIfExists('process_snapshots');
        Schema::dropIfExists('metric_samples');
        Schema::dropIfExists('agent_config_overrides');
        Schema::dropIfExists('global_settings');
        Schema::dropIfExists('agents');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_admin');
        });
    }
};
