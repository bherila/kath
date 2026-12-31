<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Model;

final class BlockPreset extends Model
{
    use BelongsToSite;

    public $timestamps = false;

    protected $fillable = ['name', 'type', 'settings'];

    protected $visible = ['id', 'name', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}
