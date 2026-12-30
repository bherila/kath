<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CollectionLayoutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:save,publish,restore'],
            'revision' => ['required', 'integer', 'min:0'],
            'version' => ['required_if:action,restore', 'integer', 'min:1'],
            'bindings' => ['required_if:action,save', 'string', 'max:100000', 'json'],
            'sample' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function design(): array
    {
        // Preserve spaces around labels and units through TrimStrings. Presentation
        // validates each field against the current published schema under lock.
        return $this->only('prefix', 'sort', 'direction', 'limit', 'filter', 'operator', 'match') + [
            'lines' => json_decode($this->validated('bindings'), true, flags: JSON_THROW_ON_ERROR),
        ];
    }
}
