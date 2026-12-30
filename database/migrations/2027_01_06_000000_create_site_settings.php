<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('revision')->default(0);
            $table->json('settings')->nullable();
            $table->string('preview_key', 20)->nullable();
        });
        // A real row to lock even before the first change. Defaults stay in code.
        DB::table('site_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
