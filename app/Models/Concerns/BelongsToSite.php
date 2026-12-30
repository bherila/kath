<?php

namespace App\Models\Concerns;

use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Use site ownership on model queries and ordinary saves. Bulk inserts must supply site_id. */
trait BelongsToSite
{
    public static function bootBelongsToSite(): void
    {
        static::addGlobalScope('site', static function (Builder $query): void {
            $query->where($query->qualifyColumn('site_id'), Site::currentId());
        });
        static::saving(static function (Model $model): void {
            if (! $model->exists && $model->getAttribute('site_id') === null) {
                $model->setAttribute('site_id', Site::currentId());
            }
            $model->assertSiteOwner();
        });
        static::deleting(static fn (Model $model) => $model->assertSiteOwner());
    }

    /** Laravel otherwise restores queued models without any global scopes. */
    public function newQueryForRestoration($ids): Builder
    {
        return $this->newQuery()->whereKey($ids);
    }

    private function assertSiteOwner(): void
    {
        if ((int) $this->getAttribute('site_id') !== Site::currentId()
            || ($this->exists && (int) $this->getRawOriginal('site_id') !== Site::currentId())) {
            throw new LogicException('This record does not belong to the active site.');
        }
    }
}
