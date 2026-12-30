<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;

final class CmsVersion extends Model
{
    use BelongsToSite;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'fields' => 'array', 'revision' => 'integer'];
    }
}
