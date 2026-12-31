<?php

namespace App\Http\Requests;

use App\Models\Upload;
use App\Rules\AccentColor;
use App\Rules\MetaTags;
use BWH\Ui\Accent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveSettingsRequest extends FormRequest
{
    /** Settings are saved one page at a time, so a field that wasn't sent keeps its value. */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'tagline' => ['sometimes', 'required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:320'],
            'title_format' => ['sometimes', 'required', 'string', 'max:100', 'regex:/^(?:[^{}]|\{site\})*\{page\}(?:[^{}]|\{site\})*$/uD'],
            'meta_tags' => ['nullable', 'string', 'max:20000', new MetaTags],
            'palette' => ['sometimes', 'required', 'string', Rule::in(['custom', ...array_column(Accent::cases(), 'value')])],
            'accent_light' => ['sometimes', 'required', new AccentColor(false)],
            'accent_dark' => ['sometimes', 'required', new AccentColor(true)],
            'preview_key' => ['nullable', 'string', 'regex:/^'.Upload::KEY_PATTERN.'$/D'],
            'social' => ['nullable', 'array', 'list', 'max:10'],
            'social.*' => ['array:label,url'],
            'social.*.label' => ['required', 'string', 'max:60'],
            'social.*.url' => ['required', 'string', 'max:1024', 'url:https'],
            'categories' => ['sometimes', 'required', 'array', 'list', 'max:50'],
            'categories.*' => ['array:slug,label'],
            'categories.*.slug' => ['required', 'string', 'max:60', 'distinct:strict', 'regex:/^(?=.*[a-z])[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'categories.*.label' => ['required', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'title_format.regex' => 'Include {page} once. Only {page} and {site} can be in braces.',
            'categories.required' => 'Keep at least one category so editors can create posts.',
            'categories.*.slug.regex' => 'Use lowercase letters, digits and single hyphens in category addresses. Include at least one letter.',
            'categories.*.slug.distinct' => 'Use each category address only once.',
            'social.*.url.url' => 'Enter an HTTPS address for each social link.',
        ];
    }
}
