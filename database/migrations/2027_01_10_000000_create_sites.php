<?php

use App\Models\Site;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $host = Site::normalize((string) parse_url(config('app.url'), PHP_URL_HOST));
        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->string('primary_host', 253)->unique();
            $table->boolean('enabled')->default(true);
            $table->string('language', 35)->default('en');
            $table->json('editors')->nullable();
            $table->timestamps();
        });
        Schema::create('site_domains', function (Blueprint $table): void {
            $table->string('host', 253)->primary();
            $table->foreignId('site_id')->constrained()->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
        });
        DB::table('sites')->insert(['id' => 1, 'primary_host' => $host, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('site_domains')->insert(['host' => $host, 'site_id' => 1, 'verified_at' => now()]);

        $this->own('posts', function (Blueprint $table): void {
            $table->dropUnique(['page_path']);
            $table->dropUnique(['slug']);
            $table->unique(['site_id', 'id']);
            $table->unique(['site_id', 'slug']);
            $table->unique(['site_id', 'page_path']);
            $table->index(['site_id', 'happened_on', 'id']);
        });
        $this->own('uploads', function (Blueprint $table): void {
            $table->unique(['site_id', 'key']);
        });
        $this->own('post_versions', function (Blueprint $table): void {
            $table->foreign(['site_id', 'post_id'])->references(['site_id', 'id'])->on('posts')->cascadeOnDelete();
        });
        $this->own('published_page_links', function (Blueprint $table): void {
            $table->foreign(['site_id', 'source_id'])->references(['site_id', 'id'])->on('posts')->cascadeOnDelete();
            $table->foreign(['site_id', 'target_id'])->references(['site_id', 'id'])->on('posts')->restrictOnDelete();
        });
        $this->scopeAddresses();
        $this->own('site_settings', function (Blueprint $table): void {
            $table->unique('site_id');
            $table->foreign(['site_id', 'preview_key'])->references(['site_id', 'key'])->on('uploads')->restrictOnDelete();
        });
        $this->own('site_menus', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->change();
            $table->unique('site_id');
        });
        $this->own('daily_page_views', function (Blueprint $table): void {
            $table->dropUnique(['day', 'subject']);
            $table->unique(['site_id', 'day', 'subject']);
        });
        foreach (['external_link_checks' => 'url_hash', 'ignored_health_issues' => 'fingerprint'] as $name => $key) {
            $this->own($name, function (Blueprint $table) use ($key): void {
                $table->dropPrimary();
                $table->primary(['site_id', $key]);
            });
        }
    }

    public function scopeAddresses(): void
    {
        $this->own('page_addresses', function (Blueprint $table): void {
            $table->dropPrimary();
            $table->primary(['site_id', 'path']);
            $table->foreign(['site_id', 'post_id'])->references(['site_id', 'id'])->on('posts')->cascadeOnDelete();
        });
    }

    private function own(string $name, Closure $constraints): void
    {
        Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('site_id')->nullable());
        DB::table($name)->update(['site_id' => 1]);
        Schema::table($name, function (Blueprint $table) use ($constraints): void {
            $table->unsignedBigInteger('site_id')->nullable(false)->change();
            $table->foreign('site_id')->references('id')->on('sites')->restrictOnDelete();
            $constraints($table);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restoring single-site keys may discard other sites. Use the verified pre-release backup.');
    }
};
