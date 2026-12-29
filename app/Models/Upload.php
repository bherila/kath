<?php

namespace App\Models;

use App\Uploads\PhotoCopies;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** A photo or attachment. Blocks refer to it by key, and its file never changes. */
class Upload extends Model
{
    public const KEY_PATTERN = '[a-z0-9]{20}';

    protected $fillable = ['key', 'kind', 'name', 'size', 'width', 'height', 'widths', 'user_id'];

    public static function disk(): Filesystem
    {
        return Storage::disk('uploads');
    }

    public static function photoPath(string $key, int $width): string
    {
        return "photos/{$key}/{$width}.webp";
    }

    public function filePath(): string
    {
        return "files/{$this->key}";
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
        self::disk()->putFileAs('files', $file, $upload->key);
        $upload->save();

        return $upload;
    }

    private static function describe(UploadedFile $file, User $user, string $kind): self
    {
        return new self([
            // Drafts are not listed anywhere, so an address must not be guessable.
            'key' => Str::lower(Str::random(20)),
            'kind' => $kind,
            'name' => Str::substr($file->getClientOriginalName(), -200),
            'size' => (int) $file->getSize(),
            'user_id' => $user->id,
        ]);
    }

    /** @return array<string, mixed> What a block keeps about this upload */
    public function forBlock(): array
    {
        return $this->kind === 'photo'
            ? ['key' => $this->key, 'width' => $this->width, 'height' => $this->height, 'widths' => $this->widths]
            : ['key' => $this->key, 'name' => $this->name, 'size' => $this->size];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'width' => 'integer', 'height' => 'integer', 'widths' => 'array'];
    }
}
