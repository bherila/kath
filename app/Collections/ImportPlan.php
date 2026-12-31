<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ImportPlan
{
    public function __construct(private readonly Catalog $catalog) {}

    private function key(CmsCollection $collection, User $user, string $token): string
    {
        return implode(':', ['collection-import', Site::currentId(), $collection->id, $user->id, $token]);
    }

    private function check(CmsCollection $collection, User $user): void
    {
        Gate::forUser($user)->authorize('edit-site');
        abort_unless($collection->site_id === Site::currentId() && $collection->live && $collection->system_key !== 'trips', 404);
    }

    public function preview(CmsCollection $collection, array $rows, User $user): array
    {
        $this->check($collection, $user);
        Validator::make(['items' => $rows], [
            'items' => ['required', 'array', 'list', 'max:'.Exchange::LIMIT],
            'items.*' => ['array:id,revision,slug,values'],
            'items.*.id' => ['nullable', 'integer', 'min:1'],
            'items.*.revision' => ['nullable', 'integer', 'min:1'],
            'items.*.slug' => ['nullable', 'string', 'max:150'],
            'items.*.values' => ['required', 'array'],
        ])->validate();

        $ids = array_filter(array_column($rows, 'id'));
        if (count(array_unique($ids)) !== count($ids)) {
            Exchange::fail('A record appears twice. Keep one row per item ID.');
        }
        $existing = $collection->items()->whereNull('archived_at')->whereKey($ids)->get()->keyBy('id');
        $plan = [];
        $unchanged = 0;
        $errors = [];
        foreach ($rows as $i => $row) {
            $id = (int) ($row['id'] ?? 0);
            $item = $existing->get($id);
            $revision = (int) ($row['revision'] ?? 0);
            if (($id && ! $item) || ($item?->revision ?? 0) !== $revision) {
                $errors[] = 'Item '.($i + 1).' is missing, outside this collection or has changed. Export a fresh copy.';

                continue;
            }
            $values = $row['values'] + ($item?->draft['values'] ?? FieldValues::defaults($collection->live['fields']));
            $slug = ($row['slug'] ?? '') !== '' ? $row['slug'] : ($item?->draft['slug'] ?? null);
            try {
                $draft = $this->catalog->itemDraft($collection, compact('slug', 'values'), false);
            } catch (ValidationException $invalid) {
                $errors[] = 'Item '.($i + 1).' · '.collect($invalid->errors())->flatten()->first();

                continue;
            }
            if ($item && $item->draft === $draft) {
                $unchanged++;

                continue;
            }
            $plan[] = ['id' => $id, 'revision' => $revision, 'draft' => $draft, 'before' => $item?->draft];
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 20)]);
        }
        $token = (string) Str::uuid();
        $pending = ['revision' => $collection->revision, 'rows' => $plan];
        if (strlen(serialize($pending)) > 4 * 1024 * 1024) {
            Exchange::fail('Choose a smaller group of items for this preview.');
        }
        if ($plan && ! Cache::put($this->key($collection, $user, $token), $pending, now()->addMinutes(10))) {
            Exchange::fail('The preview could not be saved. Please try a smaller file.');
        }

        return compact('token', 'plan', 'unchanged');
    }

    /**
     * Only the opaque receipt comes back from the browser. Recheck all dependencies and revisions.
     *
     * @return list<int> The items that were saved
     */
    public function apply(CmsCollection $collection, User $user, string $token): array
    {
        $this->check($collection, $user);
        $key = $this->key($collection, $user, $token);

        return DB::transaction(function () use ($key, $collection, $user): array {
            Site::query()->lockForUpdate()->findOrFail(Site::currentId());
            $pending = Cache::pull($key);
            if (! $pending) {
                Exchange::fail('This preview has expired or was already used. Preview the file again.');
            }
            $current = CmsCollection::lockForUpdate()->findOrFail($collection->id);
            if ($current->revision !== $pending['revision']) {
                Exchange::fail('The collection changed. Preview the file again.');
            }
            $items = $current->items()->whereKey(array_column($pending['rows'], 'id'))->lockForUpdate()->get()->keyBy('id');
            $saved = [];
            foreach ($pending['rows'] as $row) {
                $item = $items->get($row['id']);
                if ($row['id'] && ! $item) {
                    Exchange::fail('An item has been removed. Nothing was imported.');
                }
                $saved[] = $this->catalog->saveItem($current, $item, $row['draft'], $row['revision'], $user)->id;
            }

            return $saved;
        });
    }
}
