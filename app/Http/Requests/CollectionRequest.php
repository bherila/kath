<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CollectionRequest extends FormRequest
{
    public function rules(): array
    {
        $revision = ['revision' => ['required', 'integer', 'min:0']];
        $name = ['name' => ['required', 'string', 'max:100']];

        $complete = ['complete' => ['required', 'accepted']];

        return match ($this->route()->getActionMethod()) {
            'store' => $name,
            'saveFields' => $revision + $name + $complete + ['fields' => ['required', 'array', 'max:60'], 'fields.*' => ['array'], 'fields.*.choices' => ['nullable', 'string', 'max:30000']],
            'apply' => $revision + ['action' => ['required', 'string', Rule::in(['publish', 'archive', 'withdraw', 'restore'])],
                'version' => ['required_if:action,restore', 'integer', 'min:1']],
            default => $revision + $complete + ['values' => ['required', 'array'], 'slug' => ['nullable', 'string', 'max:150'],
                'schema_revision' => ['required', 'integer', 'min:1']],
        };
    }
}
