<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ContentIndexController extends Controller
{
    public function __invoke(Request $request): View
    {
        $pages = $request->routeIs('admin.pages.index');
        $filter = $request->query('filter');
        $filter = in_array($filter, ['drafts', 'changes'], true) ? $filter : 'all';
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';

        $query = Post::query()->select(['id', 'slug', 'title', 'page_path', 'draft_details', 'published_at', 'draft_revision', 'published_revision']);
        if ($pages) {
            $query->whereNotNull('page_path')->withCount('incoming')->orderBy('page_path');
        } else {
            $query->whereNull('page_path')->addSelect(['happened_on', 'categories'])->newestFirst();
        }

        if ($filter === 'drafts') {
            $query->whereNull('published_at');
        } elseif ($filter === 'changes') {
            // Match Post::hasUnpublishedChanges(), including posts predating revision tracking.
            $query->published()->whereRaw('draft_revision <> COALESCE(published_revision, 0)');
        }
        if ($search !== '') {
            // Literal substring search on SQLite and MariaDB, including % and _.
            $query->where(function (Builder $match) use ($pages, $search): void {
                $match->whereRaw('instr(lower(title), lower(?)) > 0', [$search]);
                $match->orWhereRaw("instr(lower(json_extract(draft_details, '$.title')), lower(?)) > 0", [$search]);
                if ($pages) {
                    $match->orWhereRaw("instr(lower(json_extract(draft_details, '$.page_path')), lower(?)) > 0", [$search]);
                    $match->orWhereRaw('instr(lower(page_path), lower(?)) > 0', [$search]);
                } else {
                    $match->orWhereRaw("instr(lower(concat('/blog/', slug)), lower(?)) > 0", [$search]);
                }
            });
        }

        $entries = $query->paginate(50)->through(fn (Post $entry) => $entry->draftCopy())->appends(['filter' => $filter, 'q' => $search]);
        $filtered = $filter !== 'all' || $search !== '';

        return view('admin.index', [
            'entries' => $entries,
            'pages' => $pages,
            'filter' => $filter,
            'search' => $search,
            'filtered' => $filtered,
            'offerHome' => $pages && ! $filtered && $entries->onFirstPage() && ! Post::where('page_path', '/')->exists(),
        ]);
    }
}
