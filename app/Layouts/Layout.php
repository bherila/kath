<?php

namespace App\Layouts;

use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\SiteMenu;
use App\Models\SiteSettings;
use App\View\Tags;
use Dom\HTMLDocument;
use Illuminate\Validation\ValidationException;

final class Layout
{
    /** A public template always leaves the body and skip link under application control. */
    public static function shell(?int $templateId = null): array
    {
        $parts = LayoutLibrary::all();
        $template = $parts->get($templateId) ?? $parts->firstWhere('code', 'default');
        if (! $template || $template->kind !== 'template' || $template->published === null) {
            $template = $parts->firstWhere('code', 'default');
        }
        $nodes = LayoutLibrary::expand($template?->published ?? [['kind' => 'content']], $parts);
        $slot = array_search('content', array_column($nodes, 'kind'), true);

        return ['before' => array_slice($nodes, 0, $slot), 'after' => array_slice($nodes, $slot + 1)];
    }

    /** Draft validation checks site ownership. Publication checks again under the same locks as archival. */
    public static function templateRules(): array
    {
        return ['bail', 'nullable', 'integer', 'min:1', static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! LayoutPart::query()->where('kind', 'template')->whereNotNull('published')->whereKey((int) $value)->exists()) {
                $fail('Choose a published template for this site.');
            }
        }];
    }

    public static function templateLabel(?int $templateId): string
    {
        return $templateId === null ? 'Site default' : (LayoutPart::find($templateId)?->name ?? 'Unavailable template');
    }

    /** Map editor instance IDs to stable component IDs. HTML alone is never authoritative. */
    public static function bindings(array $tree): array
    {
        $bindings = [];
        foreach ($tree as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (($item['type'] ?? null) === 'SharedPart') {
                $bindings[$item['props']['id']] = (int) $item['props']['component'];
            } else {
                $bindings += self::bindings($item);
            }
        }

        return $bindings;
    }

    /** @return list<int> Published references indexed on the post, independent of its changing draft. */
    public static function publish(?int $templateId, array $tree): array
    {
        $ids = array_values(array_unique(self::bindings($tree)));
        if ($templateId === null && ! $ids) {
            return [];
        }
        $parts = LayoutLibrary::all(true);
        if ($templateId !== null) {
            $template = $parts->get($templateId);
            if (! $template || $template->kind !== 'template' || $template->published === null) {
                throw ValidationException::withMessages(['template_id' => 'Choose a published template for this site.']);
            }
        }
        foreach ($ids as $id) {
            $part = $parts->get($id);
            if (! $part || $part->kind !== 'component' || $part->published === null) {
                throw ValidationException::withMessages(['component' => 'Choose an available shared component in every shared block before publishing.']);
            }
        }

        return $ids;
    }

    public static function editor(Post $post): array
    {
        $parts = LayoutLibrary::all();
        $shared = [];
        foreach ($parts as $part) {
            if ($part->kind === 'component' && $part->published !== null) {
                $nodes = LayoutLibrary::expand($part->published, $parts);
                $shared[] = ['id' => (string) $part->id, 'name' => $part->name,
                    'summary' => implode(' · ', array_map(fn ($node) => isset($node['text']) ? Tags::readable($node['text']) : LayoutLibrary::ELEMENTS[$node['kind']], $nodes)),
                    'edit' => route('admin.components.edit', $part, false)];
            }
        }
        $template = $parts->get($post->template_id) ?? $parts->firstWhere('code', 'default');

        return ['components' => $shared, 'template' => $template ? route('admin.components.edit', $template, false) : route('admin.components.index', absolute: false)];
    }

    public static function render(Post $source, string $html, ?array $blocks): string
    {
        if (! str_contains($html, 'data-shared-part=')) {
            return $html;
        }
        $blocks ??= $source->liveVersion()?->blocks ?? [];
        $bindings = self::bindings($blocks);
        $parts = LayoutLibrary::all();
        $navigation = SiteMenu::visible();
        $rendered = [];
        $used = [];
        $doc = HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        foreach ($doc->querySelectorAll('div[data-shared-part]') as $marker) {
            $key = $marker->getAttribute('data-shared-part');
            $id = $bindings[$key] ?? 0;
            $part = $parts->get($id);
            if (! $part || $part->kind !== 'component' || $part->published === null || isset($used[$key])) {
                $marker->remove();

                continue;
            }
            $used[$key] = true;
            $rendered[$id] ??= view('layouts.parts.nodes', ['nodes' => LayoutLibrary::expand($part->published, $parts), 'site' => SiteSettings::read(), 'navigation' => $navigation, 'pageTitle' => $source->title])->render();
            $marker->removeAttribute('data-shared-part');
            $marker->setAttribute('class', 'shared-section');
            $marker->innerHTML = $rendered[$id];
        }

        return $doc->body->innerHTML;
    }
}
