<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_addresses', function (Blueprint $table): void {
            $table->string('path', 190)->primary();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->boolean('was_public');
        });

        DB::table('page_addresses')->insertUsing(
            ['path', 'post_id', 'was_public'],
            DB::table('posts')->whereNotNull('page_path')->where('page_path', '!=', '/')
                ->select('page_path', 'id')->selectRaw('published_at is not null'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('page_addresses');
    }
};
