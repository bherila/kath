<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // A null path denotes a trip, addressed by its blog slug.
            $table->string('page_path', 190)->nullable()->unique();
            $table->date('happened_on')->nullable()->change();
        });
        Schema::create('published_page_links', function (Blueprint $table): void {
            $table->foreignId('source_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('posts')->restrictOnDelete();
            $table->primary(['source_id', 'target_id']);
            $table->index('target_id');
        });
    }

    public function down(): void
    {
        if (DB::table('posts')->whereNotNull('page_path')->exists()) {
            throw new RuntimeException('Move standalone pages before rolling back.');
        }
        Schema::dropIfExists('published_page_links');
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropUnique(['page_path']);
            $table->dropColumn('page_path');
            $table->date('happened_on')->nullable(false)->change();
        });
    }
};
