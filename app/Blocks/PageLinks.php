<?php

namespace App\Blocks;

use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\Upload;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Parser\MarkdownParser;

/** Markdown carries an identity. Only a response to a reader contains its current URL. */
final class PageLinks
{
    /** @return array<string, array{title: string, path: string}> */
    private static function fixed(bool $includeCategories = true): array
    {
        $links = [
            'home' => ['title' => 'Site home', 'path' => route('home', absolute: false)],
            'blog' => ['title' => 'All posts', 'path' => route('blog.index', absolute: false)],
            'contact' => ['title' => 'Contact', 'path' => route('contact', absolute: false)],
        ];
        foreach ($includeCategories ? SiteSettings::categories() : [] as $slug => $name) {
            $links['category-'.$slug] = ['title' => $name, 'path' => route('category', $slug, false)];
        }

        return $links;
    }

    /** @return list<array{id: string, title: string, path: string, published: bool}> */
    public static function choices(): array
    {
        $choices = [];
        $content = Post::orderBy('title')->get(['id', 'title', 'page_path', 'slug', 'published_at']);
        $fixed = self::fixed();
        if ($content->contains('page_path', '/')) {
            unset($fixed['home']);
        }
        foreach ($fixed as $key => $link) {
            $choices[] = ['id' => $key, ...$link, 'published' => true];
        }
        foreach ($content as $post) {
            $choices[] = ['id' => (string) $post->id, 'title' => $post->title, 'path' => $post->publicPath(), 'published' => $post->isPublished()];
        }

        return $choices;
    }

    private static function document(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
    }

    /** @param array<int, int|string> $keys
     * @return array<int|string, string>
     */
    public static function paths(array $keys, ?Post $source = null, bool $lock = false): array
    {
        $hasCategory = array_any($keys, fn ($id) => str_starts_with((string) $id, 'category-'));
        $paths = array_map(fn ($link) => $link['path'], self::fixed($hasCategory));
        $ids = array_filter(array_unique($keys), fn ($id) => preg_match('/^[1-9][0-9]{0,17}$/D', $id));
        if ($ids !== []) {
            $query = Post::query()->whereKey(array_map('intval', $ids))->published()->orderBy('id');
            if ($lock) {
                $query->lockForUpdate();
            }
            foreach ($query->get(['id', 'slug', 'page_path']) as $target) {
                $paths[$target->id] = $target->publicPath();
            }
        }
        if ($source) {
            $paths[$source->id] = $source->publicPath();
        }

        return $paths;
    }

    public static function resolve(?string $html): string
    {
        if (! str_contains($html ?? '', 'data-page=')) {
            return $html ?? '';
        }
        $doc = self::document($html);
        $anchors = iterator_to_array($doc->querySelectorAll('a[data-page]'));
        $paths = self::paths(array_map(fn ($a) => $a->getAttribute('data-page'), $anchors));
        foreach ($anchors as $anchor) {
            $path = $paths[$anchor->getAttribute('data-page')] ?? null;
            $anchor->removeAttribute('data-page');
            if ($path === null) {
                $anchor->replaceWith(...iterator_to_array($anchor->childNodes));
            } else {
                $anchor->setAttribute('href', $path);
            }
        }

        return $doc->body->innerHTML;
    }

    /** @param array<mixed> $tree
     * @return \Generator<int, string>
     */
    private static function markdown(array $tree): \Generator
    {
        if (($tree['type'] ?? null) === 'Markdown') {
            yield $tree['props']['text'] ?? '';

            return;
        }
        foreach ($tree as $item) {
            if (is_array($item)) {
                yield from self::markdown($item);
            }
        }
    }

    private static function literalPath(string $url): bool
    {
        if ($url === '' || str_starts_with($url, '#') || str_starts_with(strtolower($url), 'mailto:')) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, (string) Site::current()->primary_host) !== 0) {
            return false;
        }

        // File, photo and track blocks have stable asset URLs outside the page directory.
        $key = Upload::KEY_PATTERN;

        return ! preg_match("~^/(?:files/{$key}|tracks/{$key}\\.gpx|media/{$key}/[0-9]{1,4}\\.webp)$~D", $url);
    }

    /** @param array<mixed> $blocks
     * @return array<int|string, string> Page ID to readable label. Ignore code samples and escaped Markdown.
     */
    public static function references(array $blocks): array
    {
        $parser = new MarkdownParser((new Environment)->addExtension(new CommonMarkCoreExtension));
        $references = [];
        foreach (self::markdown($blocks) as $text) {
            if (! str_contains($text, '[') && ! str_contains($text, '<')) {
                continue;
            }
            foreach ($parser->parse($text)->iterator() as $node) {
                if (! $node instanceof Link) {
                    continue;
                }
                if (str_starts_with($node->getUrl(), 'page:')) {
                    $key = substr($node->getUrl(), 5);
                    $label = '';
                    foreach ($node->iterator() as $child) {
                        if ($child instanceof StringContainerInterface) {
                            $label .= $child->getLiteral();
                        }
                    }
                    $references[$key] = $label ?: 'Link';
                } elseif (self::literalPath($node->getUrl())) {
                    $references['path:'.$node->getUrl()] = 'Use the link picker for '.$node->getUrl();
                }
            }
        }

        return $references;
    }

    /** Called under the source row lock, both on publish and when regenerating the live HTML.
     * @param  array<mixed>  $blocks
     */
    public static function publish(Post $source, array $blocks, ?string $html): void
    {
        $expected = self::references($blocks);
        $markers = [];
        if (str_contains($html ?? '', '<a ')) {
            foreach (self::document($html)->querySelectorAll('a') as $anchor) {
                if ($anchor->hasAttribute('data-page')) {
                    $markers[$anchor->getAttribute('data-page')] = true;
                } elseif (self::literalPath($anchor->getAttribute('href') ?? '')) {
                    throw ValidationException::withMessages(['links' => 'Use the link picker to replace the address on “'.$anchor->textContent.'” before publishing.']);
                }
            }
        }
        if (array_diff_key($expected, $markers) || array_diff_key($markers, $expected)) {
            throw ValidationException::withMessages(['links' => 'The links differ from the saved text. Check the links in the editor and save again.']);
        }
        $paths = self::paths(array_keys($expected), $source, lock: true);
        $missing = array_diff_key($expected, $paths);
        if ($missing) {
            throw ValidationException::withMessages(['links' => 'Fix links to missing or unpublished pages before publishing. '.self::labels($missing)]);
        }

        // Only explicit selections are dependencies. Automatic lists change with publication.
        $expected += TripLists::publishedTargets($source, $blocks, $html);

        self::clear($source);
        $rows = [];
        foreach (array_keys($expected) as $id) {
            if (is_int($id) && $id !== $source->id) {
                $rows[] = ['site_id' => Site::currentId(), 'source_id' => $source->id, 'target_id' => $id];
            }
        }
        if ($rows) {
            DB::table('published_page_links')->insert($rows);
        }
    }

    public static function clear(Post $source): void
    {
        DB::table('published_page_links')->where('site_id', Site::currentId())->where('source_id', $source->id)->delete();
    }

    /** @param array<int|string,string> $links */
    private static function labels(array $links): string
    {
        $labels = [];
        foreach ($links as $id => $label) {
            $labels[] = str_starts_with((string) $id, 'path:') ? $label : "“{$label}” (page:{$id})";
        }

        return implode(', ', $labels);
    }

    public static function broken(Post $post): string
    {
        $refs = self::references($post->draft ?? []);

        return self::labels(array_diff_key($refs, self::paths(array_keys($refs), $post)) + TripLists::broken($post));
    }
}
