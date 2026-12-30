<?php

namespace App\Http\Requests;

use App\Layouts\LayoutLibrary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LayoutRequest extends FormRequest
{
    public function rules(): array
    {
        $name = ['name' => ['required', 'string', 'max:100']];
        $revision = ['revision' => ['required', 'integer', 'min:0']];

        return match ($this->route()->getActionMethod()) {
            'store' => $name + ['kind' => ['required', Rule::in(['component', 'template'])]],
            'update' => $revision + self::draftRules(),
            'publish' => $revision + ['impact' => ['required', 'string', 'size:64']],
            default => $revision,
        };
    }

    public static function draftRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'nodes' => ['required', 'array', 'list', 'min:1', 'max:32'],
            'nodes.*' => ['array:kind,text,part,open'],
            'nodes.*.kind' => ['required', Rule::in(array_keys(LayoutLibrary::ELEMENTS))],
            'nodes.*.part' => ['nullable', 'integer', 'min:1'],
            'nodes.*.open' => ['nullable', 'boolean'],
            'nodes.*.text' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
