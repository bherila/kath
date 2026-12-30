<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class CmsRecord extends Model
{
    use BelongsToSite;

    protected function casts(): array
    {
        return ['draft' => 'array', 'live' => 'array', 'revision' => 'integer', 'published_revision' => 'integer', 'archived_at' => 'datetime'];
    }

    public function status(): string
    {
        return match (true) {
            $this->archived_at !== null => 'Archived',
            $this->live === null => 'Draft',
            $this->revision !== $this->published_revision => 'Changed',
            default => 'Published',
        };
    }

    public function versions(): Builder
    {
        return CmsVersion::query()
            ->where('collection_id', $this instanceof CmsItem ? $this->collection_id : $this->id)
            ->where('item_id', $this instanceof CmsItem ? $this->id : null)->latest('id');
    }
}
