<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A post's blocks as they were at one moment. The blocks never change once written. */
class PostVersion extends Model
{
    use BelongsToSite;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'published', 'blocks', 'html', 'details'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['published' => 'boolean', 'blocks' => 'array', 'details' => 'array'];
    }
}
