<?php

namespace App\Http\Controllers\Admin;

use App\Collections\Catalog;
use App\Collections\ChoiceLabels;
use App\Collections\Choices;
use App\Collections\Exchange;
use App\Collections\Fields;
use App\Collections\FieldValues;
use App\Http\Controllers\Controller;
use App\Http\Requests\CollectionRequest;
use App\Http\Requests\PublishItemsRequest;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class CollectionController extends Controller
{
    public function __construct(private readonly Catalog $catalog) {}

    public function index(): View
    {
        return view('admin.collections.index', [
            'collections' => CmsCollection::withCount(['items' => fn ($q) => $q->whereNull('archived_at')])
                ->orderByRaw('archived_at IS NOT NULL')->orderBy('id')->paginate(30),
        ]);
    }

    public function store(CollectionRequest $request): RedirectResponse
    {
        $collection = $this->catalog->saveCollection(null, ['name' => $request->validated('name'), 'fields' => [Fields::title()]], 0, $request->user());

        return to_route('admin.collections.fields', $collection)->with('status', 'Collection created. Add fields and publish them to start adding items.');
    }

    public function fields(CmsCollection $collection): View|RedirectResponse
    {
        if ($collection->archived_at) {
            return to_route('admin.collections.review', $collection);
        }
        $other = CmsCollection::whereNull('archived_at')->orderBy('id')->get(['id', 'draft']);
        $uses = [];
        foreach ($collection->items()->whereNull('archived_at')->select(['id', 'draft', 'live'])->lazyById(100) as $item) {
            foreach ([$item->draft, $item->live] as $data) {
                foreach ($data['values'] ?? [] as $id => $value) {
                    if (! FieldValues::blank($value) && count($uses[$id] ?? []) < 5) {
                        $uses[$id][$item->id] = $item->draft['values']['title'];
                    }
                }
            }
        }

        return view('admin.collections.fields', compact('collection', 'other', 'uses'));
    }

    public function saveFields(CollectionRequest $request, CmsCollection $collection): RedirectResponse
    {
        $fields = [];
        $prior = array_column($collection->draft['fields'], null, 'id');
        foreach ($request->array('fields') as $field) {
            if (isset($field['choices'])) {
                $id = Choices::scalar($field['id'] ?? null);
                $field = array_replace($field, ChoiceLabels::parse($field['choices'], $prior[$id]['options'] ?? []));
            }
            unset($field['choices']);
            $fields[] = $field;
        }
        $this->catalog->saveCollection($collection, ['name' => $request->validated('name'), 'fields' => $fields], $request->integer('revision'), $request->user());

        return to_route('admin.collections.review', $collection)->with('status', 'Draft saved. Review these fields before publishing.');
    }

    public function items(Request $request, CmsCollection $collection): View
    {
        $query = $collection->items()->latest('id');
        $filter = (string) $request->string('filter');
        if ($filter === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }
        match ($filter) {
            'draft' => $query->whereNull('live'),
            'changed' => $query->whereNotNull('live')->whereColumn('revision', '<>', 'published_revision'),
            'published' => $query->whereColumn('revision', 'published_revision'),
            default => null,
        };

        $search = $request->string('q')->trim()->limit(100, '')->toString();
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $title = $query->getModel()->getConnection()->getQueryGrammar()->wrap('draft->values->title');
            $query->whereRaw("lower($title) like ? escape '!'", [$pattern]);
        }
        $choice = collect($collection->live['fields'] ?? [])->firstWhere('type', 'choice');
        $selected = $request->string('choice')->toString();
        if ($choice && in_array($selected, $choice['options'], true)) {
            $query->where('draft->values->'.$choice['id'], $selected);
        }
        $items = $query->paginate(25)->withQueryString();

        $drafts = $collection->live && $collection->system_key !== 'trips' ? self::unpublished($collection)->count() : 0;

        return view('admin.collections.items', compact('collection', 'items', 'filter', 'search', 'choice', 'selected', 'drafts'));
    }

    /** Items with something that readers don't see yet. */
    private static function unpublished(CmsCollection $collection): HasMany
    {
        return $collection->items()->whereNull('archived_at')
            ->where(fn ($query) => $query->whereNull('live')->orWhereColumn('revision', '<>', 'published_revision'));
    }

    public function drafts(CmsCollection $collection): View
    {
        $this->editable($collection);
        abort_unless($collection->live && ! $collection->archived_at, 404);
        // Only a new import is ticked. Other drafts may be unfinished, or offline on purpose.
        $imported = session('imported', []);
        session()->keep('imported');
        $query = self::unpublished($collection)->when($imported, fn ($query) => $query->whereKey($imported));

        return view('admin.collections.drafts', [
            'collection' => $collection, 'total' => $query->count(), 'items' => $query->orderBy('id')->limit(Exchange::LIMIT)->get(),
            'ticked' => old('items', array_fill_keys($imported, true)), 'fields' => $collection->live['fields'], 'choices' => Choices::forFields($collection->live['fields']),
        ]);
    }

    public function publishDrafts(PublishItemsRequest $request, CmsCollection $collection): RedirectResponse
    {
        $this->editable($collection);
        $revisions = array_map(intval(...), $request->validated('items'));
        $this->catalog->publishItems($collection, $revisions, $request->user());

        return to_route('admin.collections.items', $collection)->with('status', count($revisions).' published.');
    }

    private function editable(CmsCollection $collection): void
    {
        abort_if($collection->system_key === 'trips', 404);
    }

    public function create(CmsCollection $collection): View|RedirectResponse
    {
        if ($collection->system_key === 'trips') {
            return to_route('admin.posts.create');
        }
        if (! $collection->live) {
            return to_route('admin.collections.fields', $collection)->withErrors(['fields' => 'Publish the collection fields first.']);
        }

        return view('admin.collections.item', ['collection' => $collection, 'item' => null, 'incoming' => []]);
    }

    public function edit(CmsCollection $collection, CmsItem $item): View|RedirectResponse
    {
        if ($collection->system_key === 'trips') {
            return to_route('admin.posts.edit', Post::findOrFail($item->post_id));
        }
        if ($item->archived_at) {
            return to_route('admin.collections.review', [$collection, $item]);
        }

        return view('admin.collections.item', ['collection' => $collection, 'item' => $item, 'incoming' => Catalog::incoming($item)]);
    }

    public function storeItem(CollectionRequest $request, CmsCollection $collection): RedirectResponse
    {
        return $this->writeItem($request, $collection, null);
    }

    public function saveItem(CollectionRequest $request, CmsCollection $collection, CmsItem $item): RedirectResponse
    {
        return $this->writeItem($request, $collection, $item);
    }

    private function writeItem(CollectionRequest $request, CmsCollection $collection, ?CmsItem $item): RedirectResponse
    {
        $this->editable($collection);
        if ($collection->published_revision !== $request->integer('schema_revision')) {
            throw ValidationException::withMessages(['revision' => 'The collection fields changed. Reload and check your values before saving.']);
        }
        $values = FieldValues::fromForm($collection->live['fields'], $request->validated('values'));
        $saved = $this->catalog->saveItem($collection, $item, ['slug' => $request->validated('slug'), 'values' => $values], $request->integer('revision'), $request->user());

        return to_route($request->input('next') === 'review' ? 'admin.collections.review' : 'admin.collections.items.edit', [$collection, $saved])->with('status', 'Item saved as a draft.');
    }

    public function review(CmsCollection $collection, ?CmsItem $item = null): View
    {
        if ($item) {
            $this->editable($collection);
        }
        $record = $item ?? $collection;

        return view('admin.collections.review', [
            'collection' => $collection, 'item' => $item, 'record' => $record,
            'incoming' => $item ? Catalog::incoming($item) : [],
            'versions' => $record->versions()->paginate(15),
        ]);
    }

    public function apply(CollectionRequest $request, CmsCollection $collection, ?CmsItem $item = null): RedirectResponse
    {
        if ($item) {
            $this->editable($collection);
        }
        $record = $item ?? $collection;
        $revision = $request->integer('revision');
        $actor = $request->user();
        $action = $request->validated('action');
        match ($action) {
            'publish' => $this->catalog->publish($record, $revision, $actor),
            'withdraw' => $this->catalog->withdraw($record, $revision, $actor),
            'archive' => $this->catalog->archive($record, $revision, $actor),
            'restore' => $this->catalog->restore($record, $revision, $actor, $request->integer('version')),
        };
        $message = match ($action) {
            'publish' => 'Published.',
            'withdraw' => 'Moved back to drafts.',
            'archive' => 'Archived. Earlier versions are preserved.',
            'restore' => 'Restored as a draft. Review and publish when ready.',
        };

        return to_route('admin.collections.review', array_filter([$collection, $item]))->with('status', $message);
    }
}
