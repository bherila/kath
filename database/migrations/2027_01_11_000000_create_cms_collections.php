<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $record = static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained();
            $table->unique(['site_id', 'id']);
            $table->json('draft');
            $table->json('live')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('published_revision')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        };
        Schema::create('cms_collections', function (Blueprint $table) use ($record): void {
            $record($table);
            $table->string('system_key', 64)->nullable();
            $table->unique(['site_id', 'system_key']);
        });
        Schema::create('cms_items', function (Blueprint $table) use ($record): void {
            $record($table);
            $table->unsignedBigInteger('collection_id');
            $table->unsignedBigInteger('post_id')->nullable();
            $table->unique(['site_id', 'post_id']);
            $table->foreign(['site_id', 'collection_id'])->references(['site_id', 'id'])->on('cms_collections');
            $table->foreign(['site_id', 'post_id'])->references(['site_id', 'id'])->on('posts');
            $table->index(['site_id', 'collection_id', 'archived_at', 'id']);
        });
        // Keep snapshots with their schema so labels and values remain legible after a rename.
        Schema::create('cms_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained();
            $table->unsignedBigInteger('collection_id');
            $table->unsignedBigInteger('item_id')->nullable();
            $table->foreign(['site_id', 'collection_id'])->references(['site_id', 'id'])->on('cms_collections');
            $table->foreign(['site_id', 'item_id'])->references(['site_id', 'id'])->on('cms_items');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('revision');
            $table->string('action', 16);
            $table->json('snapshot');
            $table->json('fields')->nullable();
            $table->timestamp('created_at');
            $table->index(['site_id', 'collection_id', 'item_id', 'id']);
        });
        // The ordered values live in the item. This reverse index covers published dependencies only.
        Schema::create('cms_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained();
            $table->string('field_id', 64);
            foreach (['source_id' => 'cms_items', 'item_id' => 'cms_items', 'post_id' => 'posts'] as $column => $target) {
                $table->unsignedBigInteger($column)->nullable($column !== 'source_id');
                $table->foreign(['site_id', $column])->references(['site_id', 'id'])->on($target);
            }
        });
    }

    public function down(): void
    {
        foreach (['cms_references', 'cms_versions', 'cms_items', 'cms_collections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
