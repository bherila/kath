<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\CmsItem;

/** Synchronous listeners may reject a change before its transaction commits. */
final readonly class CatalogChanging
{
    public function __construct(public CmsCollection|CmsItem $record, public string $action, public array $before) {}
}
