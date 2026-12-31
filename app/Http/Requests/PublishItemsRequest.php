<?php

namespace App\Http\Requests;

use App\Collections\Exchange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The drafts to publish together: the revision the editor saw, by item ID. */
final class PublishItemsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:'.Exchange::LIMIT],
            'items.*' => ['required', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_any(array_keys((array) $this->input('items')), fn (int|string $id) => ! is_int($id) || $id < 1)) {
                $validator->errors()->add('items', 'Choose items from the list.');
            }
        }];
    }

    public function messages(): array
    {
        return ['items.required' => 'Tick at least one item to publish.'];
    }
}
