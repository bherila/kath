<?php

namespace App\Http\Requests;

use App\Layouts\Layout;
use App\Rules\PagePath;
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
        ];
    }

    public function messages(): array
    {
        return PagePath::MESSAGES;
    }
}
