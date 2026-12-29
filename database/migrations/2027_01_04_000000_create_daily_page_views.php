<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_page_views', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('subject', 80);
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('opted_in_views')->default(0);
            $table->unsignedBigInteger('browsers')->default(0);
            $table->binary('registers', 1024)->nullable();
            $table->unique(['day', 'subject']);
            $table->index(['subject', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_page_views');
    }
};
