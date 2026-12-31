<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The settings of a List, Map or Progress block that the editor hasn't saved yet. */
final class PreviewBlockRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'in:CollectionList,Track,Progress'],
            'view' => ['sometimes', 'in:cards,table'],
            'height' => ['sometimes', 'in:small,medium,large'],
            'place' => ['nullable', 'string', 'max:64'],
            'group' => ['nullable', 'string', 'max:64'],
            'words' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return array_filter($this->validated(), fn (?string $value) => $value !== null) + ['type' => 'CollectionList'];
    }
}
