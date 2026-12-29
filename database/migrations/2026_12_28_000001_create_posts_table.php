<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('summary');
            // The day of the trip, which orders the blog. Not when it was written.
            $table->date('happened_on');
            $table->json('categories'); // ["14ers", "backpacking"], keys of site.categories
            $table->json('peaks'); // [{"name": "Example Peak", "elevation": 14000}]
            $table->timestamp('published_at')->nullable(); // null is a draft
            $table->timestamps();

            $table->index(['happened_on', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
