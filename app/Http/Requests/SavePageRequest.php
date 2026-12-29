<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePageRequest extends FormRequest
{
    public function rules(): array
    {
        $reserved = ['admin', 'blog', 'contact', 'login', 'logout', 'oauth', 'media', 'files', 'tracks', 'build', 'storage', 'up', 'wedding', ...array_keys(config('site.categories'))];

        return [
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:500'],
            'page_path' => ['bail', 'required', 'string', 'max:190',
                'regex:~^/(?:[a-z0-9]+(?:[-/][a-z0-9]+)*)?$~D',
                function (string $attribute, string $value, \Closure $fail) use ($reserved): void {
                    if (in_array(explode('/', $value)[1], $reserved, true)) {
                        $fail('That address belongs to the site. Choose another.');
                    }
                },
                Rule::unique('posts', 'page_path')->ignore($this->route('post')),
            ],
        ];
    }

    public function messages(): array
    {
        return ['page_path.regex' => 'Start with / and use lowercase letters, numbers and hyphens between words.'];
    }
}
