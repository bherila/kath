<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // No backfill. Null means the draft inherits the current details.
            $table->json('draft_details')->nullable();
            $table->unsignedInteger('last_block_revision')->nullable();
        });
        Schema::table('post_versions', function (Blueprint $table): void {
            // Older versions only have content and restore without replacing details.
            $table->json('details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('post_versions', function (Blueprint $table): void {
            $table->dropColumn('details');
        });
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn(['draft_details', 'last_block_revision']);
        });
    }
};
