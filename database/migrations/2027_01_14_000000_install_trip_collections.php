<?php

use App\Collections\TripRecords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->json('collection_values')->nullable());
        foreach (DB::table('sites')->pluck('id') as $site) {
            TripRecords::install($site);
        }
    }

    public function down(): void
    {
        throw new LogicException('Rolling back this migration would orphan collection data. Restore a consistent backup.');
    }
};
