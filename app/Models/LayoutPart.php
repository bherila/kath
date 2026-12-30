<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

final class LayoutPart extends Model
{
    use BelongsToSite, SoftDeletes;

    protected $attributes = ['revision' => 0];

    protected $fillable = ['kind', 'name', 'draft'];

    protected function casts(): array
    {
        return ['draft' => 'array', 'published' => 'array', 'revision' => 'integer'];
    }

    public function history(): HasMany
    {
        return $this->hasMany(LayoutPartVersion::class);
    }
}
