<?php

namespace App\Rules;

use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

final class PagePath
{
    /** @return list<string> Also protect static directories and retired routes. */
    public static function reserved(): array
    {
        $segments = ['build', 'storage', 'wedding'];
        foreach (Route::getRoutes() as $route) {
            $first = explode('/', $route->uri())[0];
            if ($first !== '' && ! str_contains($first, '{')) {
                $segments[] = $first;
            }
        }

        return $segments;
    }

    /** The same rules apply when saving, restoring and publishing. */
    public static function rules(?Post $page): array
    {
        $reserved = [...self::reserved(), ...array_keys(SiteSettings::categories())];

        return [
            'bail', 'required', 'string', 'max:190',
            'regex:~^/(?:[a-z0-9]+(?:[-/][a-z0-9]+)*)?$~D',
            function (string $attribute, string $value, \Closure $fail) use ($reserved): void {
                if (in_array(explode('/', $value)[1], $reserved, true)) {
                    $fail('That address belongs to the site. Choose another.');
                }
            },
            Rule::unique('cms_addresses', 'path')->where('site_id', Site::currentId()),
            Rule::unique('posts', 'page_path')->where('site_id', Site::currentId())->ignore($page),
            Rule::unique('page_addresses', 'path')->where('site_id', Site::currentId())->ignore($page?->id, 'post_id'),
        ];
    }

    public static function check(Post $page, string $path): void
    {
        validator(['page_path' => $path], ['page_path' => self::rules($page)], self::MESSAGES)->validate();
    }

    public const MESSAGES = [
        'page_path.regex' => 'Start with / and use lowercase letters, numbers and hyphens between words.',
        'page_path.unique' => 'Another page or redirect uses that address. Choose another.',
    ];
}
