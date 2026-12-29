<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RemoveUploadRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['confirm' => ['required', 'accepted'], 'history' => ['sometimes', 'accepted']];
    }
}
