<?php

use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use App\Uploads\DeliveryCopy;
use App\Uploads\PublishedMedia;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_exports', function (Blueprint $table): void {
            $table->foreignId('site_id')->constrained();
            $table->string('asset', 20);
            $table->uuid('token');
            $table->primary(['site_id', 'asset']);
        });
        Schema::create('published_media', function (Blueprint $table): void {
            $table->foreignId('site_id')->constrained();
            $table->string('owner', 40);
            $table->string('asset', 20);
            $table->primary(['site_id', 'owner', 'asset']);
            $table->index(['site_id', 'asset']);
        });
        foreach (Site::available()->get() as $site) {
            $site->run(function (): void {
                DeliveryCopy::schedule([SiteSettings::previewKey()]);
                foreach (Post::published()->lazyById(100) as $post) {
                    PublishedMedia::post($post);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('media_exports');
        Schema::dropIfExists('published_media');
    }
};
