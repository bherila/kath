<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CollectionImportRequest extends FormRequest
{
    public function rules(): array
    {
        return $this->routeIs('admin.collections.import.apply')
            ? ['token' => ['required', 'uuid'], 'confirm' => ['required', 'accepted']]
            : ['file' => ['bail', 'required', 'file', 'max:2048', 'extensions:csv,json']];
    }
}
