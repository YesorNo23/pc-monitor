<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table): void {
            $table->unsignedInteger('reported_config_version')->default(0);
            $table->timestampTz('config_synced_at')->nullable();
        });

        Schema::create('alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('agents')->cascadeOnDelete();
            $table->char('fingerprint_hash', 64);
            $table->string('type', 60);
            $table->string('resource_key', 255)->default('');
            $table->string('severity', 20)->default('warning');
            $table->string('title', 255);
            $table->text('message')->nullable();
            $table->string('status', 20)->default('open');
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('opened_at')->useCurrent();
            $table->timestampTz('last_seen_at')->useCurrent();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'severity', 'updated_at']);
            $table->index(['agent_id', 'created_at']);
            $table->index(['agent_id', 'fingerprint_hash', 'status']);
        });

        Schema::create('user_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete()->unique();
            $table->jsonb('preferences');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
        Schema::dropIfExists('alerts');

        Schema::table('agents', function (Blueprint $table): void {
            $table->dropColumn(['reported_config_version', 'config_synced_at']);
        });
    }
};
