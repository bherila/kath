<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // What readers see: the HTML of the version published last.
            $table->mediumText('html')->nullable();

            // What the editor is working on, as a tree of blocks and as HTML.
            $table->json('draft')->nullable();
            $table->mediumText('draft_html')->nullable();

            // Goes up with every save, so two open tabs can't overwrite each other.
            // The draft matches what readers see when both numbers are the same.
            $table->unsignedInteger('draft_revision')->default(0);
            $table->unsignedInteger('published_revision')->nullable();
        });

        Schema::create('post_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('published'); // false: a draft kept because an older version replaced it
            $table->json('blocks');
            $table->mediumText('html');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_versions');
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn(['html', 'draft', 'draft_html', 'draft_revision', 'published_revision']);
        });
    }
};
