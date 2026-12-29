<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RevisionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            'page_path' => ['sometimes', 'required', 'string', 'max:190'],
        ];
    }
}
