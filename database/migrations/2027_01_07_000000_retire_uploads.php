<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uploads', function (Blueprint $table): void {
            $table->softDeletes();
            $table->timestamp('purged_at')->nullable();
            $table->index(['deleted_at', 'purged_at']);
        });
    }

    public function down(): void
    {
        Schema::table('uploads', function (Blueprint $table): void {
            $table->dropIndex(['deleted_at', 'purged_at']);
            $table->dropColumn(['deleted_at', 'purged_at']);
        });
    }
};
