<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;

final class LayoutPartVersion extends Model
{
    use BelongsToSite;

    protected $fillable = ['user_id', 'nodes', 'name', 'published'];

    protected function casts(): array
    {
        return ['nodes' => 'array', 'published' => 'boolean'];
    }
}
