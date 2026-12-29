<?php

use Illuminate\Database\Migrations\Migration;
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
        Schema::create('workspace_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')
                ->constrained('workspaces')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('role', 32);
            $table->string('status', 32)->default('active');
            $table->timestampTz('joined_at')->nullable();
            $table->timestampsTz();

            $table->unique(['workspace_id', 'user_id'], 'workspace_memberships_workspace_user_unique');
            $table->index(['user_id', 'status'], 'workspace_memberships_user_status_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE workspace_memberships
                ADD CONSTRAINT workspace_memberships_role_check
                    CHECK (role IN ('owner', 'manager', 'staff')),
                ADD CONSTRAINT workspace_memberships_status_check
                    CHECK (status IN ('invited', 'active', 'suspended'))
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_memberships');
    }
};
