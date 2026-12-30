<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

final class CmsCollection extends CmsRecord
{
    public function items(): HasMany
    {
        return $this->hasMany(CmsItem::class, 'collection_id');
    }

    public function protectedFields(): array
    {
        return match ($this->system_key) {
            'trips' => ['title', 'summary', 'happened_on', 'peaks', 'cover', 'categories'],
            'peaks' => ['title', 'elevation'],
            default => ['title'],
        };
    }
}
