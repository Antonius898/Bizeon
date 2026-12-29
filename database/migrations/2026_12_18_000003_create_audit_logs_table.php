<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->restrictOnDelete();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 64);
            $table->uuid('subject_id');
            $table->jsonb('metadata')->default(new Expression("'{}'::jsonb"));
            $table->string('ip_address', 45)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['workspace_id', 'created_at'], 'audit_logs_workspace_created_at_index');
            $table->index(['workspace_id', 'subject_type', 'subject_id'], 'audit_logs_workspace_subject_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE audit_logs
                ADD CONSTRAINT audit_logs_action_subject_not_blank_check
                    CHECK (length(trim(action)) > 0 AND length(trim(subject_type)) > 0)
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
