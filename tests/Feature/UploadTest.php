<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('uploads');
        config(['site.editors' => ['editor-1'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->editor = User::factory()->create(['oauth_subject' => 'editor-1']);
        $this->actingAs($this->editor);
    }

    public function test_a_photo_is_kept_as_webp_copies_without_its_metadata(): void
    {
        $jpeg = (string) UploadedFile::fake()->image('peak.jpg', 1200, 900)->getContent();
        $exif = "Exif\0\0taken at 39.1178,-106.4454";
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $photo = $this->uploadPhoto(UploadedFile::fake()->createWithContent('peak.jpg', $jpeg))->assertCreated()->json();

        $this->assertSame([1200, 900, [480, 960, 1200]], [$photo['width'], $photo['height'], $photo['widths']]);
        $this->assertCount(3, Storage::disk('uploads')->allFiles());
        foreach ([480 => 360, 960 => 720, 1200 => 900] as $width => $height) {
            $copy = $this->get("/media/{$photo['key']}/{$width}.webp")->assertOk()->assertHeader('Content-Type', 'image/webp')->streamedContent();
            $this->assertSame([$width, $height, IMAGETYPE_WEBP], array_slice((array) getimagesizefromstring($copy), 0, 3));
            $this->assertStringNotContainsString('taken at', $copy);
        }
    }

    public function test_a_small_photo_is_not_enlarged(): void
    {
        $this->uploadPhoto(UploadedFile::fake()->image('icon.png', 200, 100))->assertCreated()->assertJson(['width' => 200, 'widths' => [200]]);
    }

    public function test_photos_can_be_cached_briefly_and_set_no_cookies(): void
    {
        $key = $this->uploadPhoto(UploadedFile::fake()->image('a.jpg', 100, 100))->json('key');
        Post::factory()->create(['html' => '<img src="/media/'.$key.'/100.webp">']);
        $this->app['auth']->forgetGuards();

        $response = $this->get("/media/{$key}/100.webp")->assertOk();

        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->get("/media/{$key}/99.webp")->assertNotFound();
        $this->get('/media/'.str_repeat('a', 20).'/100.webp')->assertNotFound();
    }

    public function test_files_that_are_not_photos_are_refused(): void
    {
        $this->uploadPhoto(UploadedFile::fake()->createWithContent('a.jpg', '<?php echo 1;'))->assertUnprocessable();
        $broken = "\xFF\xD8\xFF\xE0".str_repeat('x', 100);
        $this->uploadPhoto(UploadedFile::fake()->createWithContent('a.jpg', $broken))->assertUnprocessable();
        $this->uploadPhoto(UploadedFile::fake()->image('wide.jpg', 2561, 10))->assertUnprocessable();

        $this->assertSame([], Storage::disk('uploads')->allFiles());
        $this->assertSame(0, Upload::query()->count());
    }

    public function test_an_attachment_is_always_a_download(): void
    {
        $file = $this->uploadFile(UploadedFile::fake()->createWithContent('Packing list é.txt', '<script>alert(1)</script>'))
            ->assertCreated()->assertJson(['name' => 'Packing list é.txt', 'size' => 25])->json();
        Post::factory()->create(['html' => '<a href="/files/'.$file['key'].'">Packing</a>']);
        $this->app['auth']->forgetGuards();

        $response = $this->get("/files/{$file['key']}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('<script>alert(1)</script>', $response->streamedContent());
    }

    /** @return array<string, array{UploadedFile}> */
    public static function refusedFiles(): array
    {
        return [
            'web page' => [UploadedFile::fake()->create('page.html', 1, 'text/html')],
            'photo' => [UploadedFile::fake()->create('peak.jpg', 1, 'image/jpeg')],
            'photo named as a PDF' => [UploadedFile::fake()->create('peak.pdf', 1, 'image/jpeg')],
            'too large' => [UploadedFile::fake()->create('big.pdf', 20 * 1024 + 1, 'application/pdf')],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_other_attachments_are_refused(UploadedFile $file): void
    {
        $this->uploadFile($file)->assertUnprocessable();
    }

    public function test_only_editors_can_upload(): void
    {
        $this->actingAs(User::factory()->create());

        $this->uploadPhoto(UploadedFile::fake()->image('a.jpg'))->assertForbidden();
        $this->uploadFile(UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'))->assertForbidden();
    }

    public function test_blocks_keep_what_the_site_knows_about_an_upload(): void
    {
        $photo = $this->uploadPhoto(UploadedFile::fake()->image('a.jpg', 600, 400))->json();
        $file = $this->uploadFile(UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'))->json();
        $post = Post::factory()->draft()->create();

        $this->saveBlocks($post, [
            self::photoBlock([...$photo, 'width' => 9, 'extra' => '<b>']),
            ['type' => 'Gallery', 'props' => ['id' => 'g', 'layout' => 'two', 'photos' => [['photo' => $photo, 'alt' => 'A lake', 'caption' => '', 'extra' => 1]]]],
            ['type' => 'File', 'props' => ['id' => 'f', 'file' => ['key' => $file['key'], 'name' => 'other.exe'], 'text' => '']],
        ])->assertOk();

        [$single, $gallery, $attachment] = $post->refresh()->draft;
        $this->assertSame($photo, $single['props']['photo']);
        $this->assertSame([['photo' => $photo, 'alt' => 'A lake', 'caption' => '']], $gallery['props']['photos']);
        $this->assertSame($file, $attachment['props']['file']);
    }

    public function test_gallery_keeps_a_valid_crop_position_and_shape(): void
    {
        $photo = $this->uploadPhoto(UploadedFile::fake()->image('a.jpg', 600, 400))->json();
        $post = Post::factory()->draft()->create();
        $save = fn (string $focus, string $ratio = 'wide') => $this->saveBlocks($post, [
            ['type' => 'Gallery', 'props' => ['id' => 'g', 'ratio' => $ratio, 'photos' => [['photo' => $photo, 'focus' => $focus]]]],
        ]);

        $save('other')->assertUnprocessable();
        $save('top', 'other')->assertUnprocessable();
        $save('bottom-right')->assertOk();
        $props = $post->refresh()->draft[0]['props'];
        $this->assertSame('bottom-right', $props['photos'][0]['focus']);
        $this->assertSame('wide', $props['ratio']);
    }

    public function test_blocks_cannot_use_uploads_the_site_does_not_have(): void
    {
        $post = Post::factory()->draft()->create();
        $file = $this->uploadFile(UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'))->json();

        $this->saveBlocks($post, [self::photoBlock(['key' => str_repeat('a', 20)])])->assertUnprocessable();
        $this->saveBlocks($post, [self::photoBlock($file)])->assertUnprocessable();
        $this->saveBlocks($post, [self::photoBlock('text')])->assertUnprocessable();
        $this->saveBlocks($post, [['type' => 'Gallery', 'props' => ['id' => 'g', 'photos' => ['text']]]])->assertUnprocessable();
    }

    public function test_a_post_shows_only_photos_from_this_site(): void
    {
        $post = Post::factory()->draft()->create();
        Upload::create(['key' => str_repeat('a', 20), 'kind' => 'photo', 'width' => 480, 'height' => 360, 'widths' => [480], 'size' => 3, 'name' => 'example.webp']);
        $url = '/media/'.str_repeat('a', 20).'/480.webp';
        $good = '<img src="'.$url.'" srcset="'.$url.' 480w, '.$url.' 960w" sizes="auto, 100vw" width="4" height="3" alt="A lake" loading="lazy" decoding="async" />';

        $this->saveBlocks($post, [self::photoBlock(null)], $good.'<img src="https://example.test/a.webp" srcset="'.$url.' 480w, //example.test/a.webp 960w" onerror="x" alt="" />')->assertOk();

        $this->assertSame($good.'<img alt />', $post->refresh()->draft_html);
    }

    private function uploadPhoto(UploadedFile $file): TestResponse
    {
        return $this->post('/admin/photos', ['photo' => $file], ['Accept' => 'application/json']);
    }

    private function uploadFile(UploadedFile $file): TestResponse
    {
        return $this->post('/admin/files', ['file' => $file], ['Accept' => 'application/json']);
    }

    /** @param list<array<string, mixed>> $blocks */
    private function saveBlocks(Post $post, array $blocks, string $html = ''): TestResponse
    {
        return $this->putJson("/admin/posts/{$post->slug}/draft", ['blocks' => $blocks, 'html' => $html, 'revision' => $post->refresh()->draft_revision]);
    }

    /** @return array{type: string, props: array<string, mixed>} */
    private static function photoBlock(mixed $photo): array
    {
        return ['type' => 'Photo', 'props' => ['id' => 'p', 'photo' => $photo, 'content' => []]];
    }
}
