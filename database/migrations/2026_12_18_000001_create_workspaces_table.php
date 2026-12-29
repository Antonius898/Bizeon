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
        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('slug', 64)->unique();
            $table->string('business_type', 60)->nullable();
            $table->char('country_code', 2);
            $table->char('default_currency', 3);
            $table->string('timezone', 64);
            $table->string('locale', 35);
            $table->string('status', 32)->default('active');
            $table->timestampsTz();

            $table->index('status', 'workspaces_status_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE workspaces
                ADD CONSTRAINT workspaces_status_check
                    CHECK (status IN ('active', 'suspended', 'pending_deletion')),
                ADD CONSTRAINT workspaces_slug_format_check
                    CHECK (slug ~ '^[a-z0-9]+(?:-[a-z0-9]+)*$' AND char_length(slug) BETWEEN 2 AND 64),
                ADD CONSTRAINT workspaces_country_code_check
                    CHECK (country_code ~ '^[A-Z]{2}$'),
                ADD CONSTRAINT workspaces_default_currency_check
                    CHECK (default_currency ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT workspaces_name_not_blank_check
                    CHECK (length(trim(name)) > 0)
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspaces');
    }
};
