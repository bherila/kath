<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_page_locations', function (Blueprint $table): void {
            // The parent already uniquely identifies the site, published subject and UTC day.
            $table->foreignId('daily_page_view_id')->constrained('daily_page_views')->cascadeOnDelete();
            $table->char('country', 2);
            $city = $table->string('city', 96);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $city->collation('utf8mb4_bin');
            }
            $table->unsignedBigInteger('views');
            $table->primary(['daily_page_view_id', 'country', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_page_locations');
    }
};
