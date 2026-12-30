<?php

use App\Layouts\LayoutLibrary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('layout_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained();
            $table->string('code', 20)->nullable();
            $table->string('kind', 12);
            $table->string('name', 100);
            $table->json('draft');
            $table->json('published')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['site_id', 'code']);
            $table->unique(['site_id', 'id']);
        });
        Schema::create('layout_part_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('site_id');
            $table->unsignedBigInteger('layout_part_id');
            $table->foreign(['site_id', 'layout_part_id'])->references(['site_id', 'id'])->on('layout_parts');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->json('nodes');
            $table->boolean('published');
            $table->timestamps();
        });
        Schema::table('posts', function (Blueprint $table): void {
            $table->unsignedBigInteger('template_id')->nullable();
            $table->json('published_parts')->nullable();
            $table->foreign(['site_id', 'template_id'])->references(['site_id', 'id'])->on('layout_parts')->restrictOnDelete();
        });
        foreach (DB::table('sites')->pluck('id') as $site) {
            LayoutLibrary::install($site);
        }
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropForeign(['site_id', 'template_id']);
            $table->dropColumn(['template_id', 'published_parts']);
        });
        Schema::dropIfExists('layout_part_versions');
        Schema::dropIfExists('layout_parts');
    }
};
