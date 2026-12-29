<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // Public updated_at intentionally does not change with an unpublished edit.
            $table->timestamp('draft_changed_at')->nullable();
        });
        Schema::create('external_link_checks', function (Blueprint $table): void {
            $table->char('url_hash', 64)->primary();
            $table->timestamp('checked_at');
            $table->unsignedSmallInteger('failed_days');
        });
        Schema::create('ignored_health_issues', function (Blueprint $table): void {
            $table->char('fingerprint', 64)->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ignored_health_issues');
        Schema::dropIfExists('external_link_checks');
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn('draft_changed_at');
        });
    }
};
