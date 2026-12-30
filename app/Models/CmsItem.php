<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CmsItem extends CmsRecord
{
    public function collection(): BelongsTo
    {
        return $this->belongsTo(CmsCollection::class, 'collection_id');
    }
}
