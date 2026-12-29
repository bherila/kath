<?php

namespace App\Rules;

use App\Models\Post;
use Illuminate\Validation\Rule;

final class PagePath
{
    /** The same rules apply when saving, restoring and publishing. */
    public static function rules(?Post $page): array
    {
        $reserved = ['admin', 'blog', 'contact', 'login', 'logout', 'oauth', 'media', 'files', 'tracks', 'build', 'storage', 'up', 'wedding', ...array_keys(config('site.categories'))];

        return [
            'bail', 'required', 'string', 'max:190',
            'regex:~^/(?:[a-z0-9]+(?:[-/][a-z0-9]+)*)?$~D',
            function (string $attribute, string $value, \Closure $fail) use ($reserved): void {
                if (in_array(explode('/', $value)[1], $reserved, true)) {
                    $fail('That address belongs to the site. Choose another.');
                }
            },
            Rule::unique('posts', 'page_path')->ignore($page),
            Rule::unique('page_addresses', 'path')->ignore($page?->id, 'post_id'),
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
