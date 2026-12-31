<?php

namespace App\Http\Requests;

use App\Blocks\BlockTree;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreBlockPresetRequest extends FormRequest
{
    public function rules(): array
    {
        $choices = BlockTree::presetChoices($this->route('type'));
        $rules = [
            'name' => ['required', 'string', 'max:60'],
            'settings' => ['required', 'array:'.implode(',', array_keys($choices)), 'size:'.count($choices)],
        ];
        foreach ($choices as $name => $values) {
            $rules['settings.'.$name] = ['required', 'string', Rule::in($values)];
        }

        return $rules;
    }
}
