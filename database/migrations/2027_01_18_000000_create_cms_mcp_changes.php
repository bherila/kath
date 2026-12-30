<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_mcp_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('client_id');
            $table->string('action', 16);
            $table->string('kind', 16);
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('from_revision');
            $table->unsignedBigInteger('to_revision');
            $table->char('receipt', 64)->unique();
            $table->timestamp('created_at');
            $table->index(['site_id', 'kind', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_mcp_changes');
    }
};
