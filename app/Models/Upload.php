<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use App\Uploads\Gpx;
use App\Uploads\PhotoCopies;
use App\Uploads\Track;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** A photo, attachment or GPX track. Blocks refer to it by key, and its file never changes. */
class Upload extends Model
{
    use BelongsToSite;
    use SoftDeletes;

    public const KEY_PATTERN = '[a-z0-9]{20}';

    protected $fillable = ['key', 'kind', 'name', 'size', 'width', 'height', 'widths', 'track', 'user_id'];

    public static function disk(): Filesystem
    {
        return Storage::disk('uploads');
    }

    public static function photoPath(string $key, int $width): string
    {
        return Site::storagePath("photos/{$key}/{$width}.webp");
    }

    public static function trackPath(string $key): string
    {
        return Site::storagePath("tracks/{$key}.json");
    }

    public function filePath(): string
    {
        return Site::storagePath("files/{$this->key}");
    }

    /** @throws InvalidArgumentException if the file is not a readable photo */
    public static function storePhoto(UploadedFile $file, User $user): self
    {
        ['width' => $width, 'height' => $height, 'copies' => $copies] = PhotoCopies::make($file->getRealPath());

        $upload = self::describe($file, $user, 'photo')->fill(['width' => $width, 'height' => $height, 'widths' => array_keys($copies)]);
        foreach ($copies as $copyWidth => $webp) {
            self::disk()->put(self::photoPath($upload->key, $copyWidth), $webp);
        }
        $upload->save();

        return $upload;
    }

    public static function storeFile(UploadedFile $file, User $user): self
    {
        $upload = self::describe($file, $user, 'file');
        self::disk()->putFileAs(Site::storagePath('files'), $file, $upload->key);
        $upload->save();

        return $upload;
    }

    /**
     * Keeps the track twice, with and without its ends, because the editor can switch
     * between them. The two addresses are unrelated, so the hidden ends can't be found
     * from the other one. The GPX file itself is not kept.
     *
     * @throws InvalidArgumentException if the file holds no readable track
     */
    public static function storeTrack(UploadedFile $file, User $user): self
    {
        $recordings = Gpx::read($file->getRealPath());

        $versions = [];
        foreach (['hidden' => true, 'whole' => false] as $name => $hideEnds) {
            $track = Track::make($recordings, $hideEnds);
            if ($track !== null) {
                $key = self::newKey();
                self::disk()->put(self::trackPath($key), json_encode(['lines' => $track['lines']], JSON_THROW_ON_ERROR));
                unset($track['lines']);
                $track = ['key' => $key, ...$track];
            }
            $versions[$name] = $track;
        }

        $upload = self::describe($file, $user, 'track')->fill(['track' => $versions]);
        $upload->save();

        return $upload;
    }

    /** Drafts are not listed anywhere, so an address must not be guessable. */
    private static function newKey(): string
    {
        return Str::lower(Str::random(20));
    }

    private static function describe(UploadedFile $file, User $user, string $kind): self
    {
        return new self([
            'key' => self::newKey(),
            'kind' => $kind,
            'name' => Str::substr($file->getClientOriginalName(), -200),
            'size' => (int) $file->getSize(),
            'user_id' => $user->id,
        ]);
    }

    /** @return array{key: string, distance: int, gain: int|null, high: int|null}|null Null if hiding the ends leaves nothing */
    public function shownTrack(string $ends): ?array
    {
        return $this->track[$ends === 'shown' ? 'whole' : 'hidden'];
    }

    /** @return array<string, mixed> What a block keeps about this upload */
    public function forBlock(): array
    {
        return match ($this->kind) {
            'photo' => ['key' => $this->key, 'width' => $this->width, 'height' => $this->height, 'widths' => $this->widths],
            'track' => ['key' => $this->key, 'name' => $this->name, ...$this->track],
            default => ['key' => $this->key, 'name' => $this->name, 'size' => $this->size],
        };
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'widths' => 'array', 'track' => 'array'];
    }
}
