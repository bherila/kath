<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_designs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained();
            $table->unsignedBigInteger('collection_id');
            $table->foreign(['site_id', 'collection_id'])->references(['site_id', 'id'])->on('cms_collections');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('revision');
            $table->json('design');
            $table->boolean('published');
            $table->timestamp('created_at');
            $table->unique(['site_id', 'collection_id', 'revision']);
        });
        Schema::create('cms_addresses', function (Blueprint $table): void {
            $table->foreignId('site_id')->constrained();
            $table->string('path', 190);
            $table->unsignedBigInteger('item_id');
            $table->boolean('current');
            $table->foreign(['site_id', 'item_id'])->references(['site_id', 'id'])->on('cms_items');
            $table->primary(['site_id', 'path']);
        });
        Schema::create('cms_list_uses', function (Blueprint $table): void {
            $table->foreignId('site_id')->constrained();
            $table->unsignedBigInteger('post_id');
            $table->unsignedBigInteger('collection_id');
            $table->foreign(['site_id', 'collection_id'])->references(['site_id', 'id'])->on('cms_collections');
            $table->foreign(['site_id', 'post_id'])->references(['site_id', 'id'])->on('posts')->cascadeOnDelete();
            $table->primary(['site_id', 'post_id', 'collection_id']);
        });
    }

    public function down(): void
    {
        foreach (['cms_list_uses', 'cms_addresses', 'cms_designs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
