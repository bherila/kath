<?php

namespace App\Http\Requests;

use App\Layouts\Layout;
use App\Rules\PagePath;
use App\View\PageMeta;
use App\View\TripCover;
use Illuminate\Foundation\Http\FormRequest;

class SavePageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'revision' => [$this->isMethod('PUT') ? 'required' : 'prohibited', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:150'],
            'template_id' => Layout::templateRules(),
            'summary' => ['required', 'string', 'max:500'],
            'page_path' => PagePath::rules($this->route('post')),
            ...TripCover::rules($this->isMethod('POST')),
            'seo' => [$this->isMethod('POST') ? 'prohibited' : 'sometimes', 'nullable', 'array:title,description,site_name,hidden,tags'],
            ...PageMeta::rules('seo', 150, 500),
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('cover.key') === null && $this->has('cover.key')) {
            $this->merge(['cover' => null]);
        }
    }

    public function messages(): array
    {
        return PagePath::MESSAGES;
    }
}
