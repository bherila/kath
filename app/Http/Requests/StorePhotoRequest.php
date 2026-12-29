<?php

namespace App\Http\Requests;

use App\Uploads\PhotoCopies;
use Illuminate\Foundation\Http\FormRequest;

class StorePhotoRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $side = PhotoCopies::MAX_SIDE;

        return ['photo' => ['bail', 'required', 'file', 'mimes:jpg,png,webp', "dimensions:max_width={$side},max_height={$side}"]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.uploaded' => 'That photo is larger than the server accepts.',
            'photo.mimes' => 'Photos must be JPEG, PNG or WebP.',
            'photo.dimensions' => 'That photo is too large, or could not be read.',
        ];
    }
}
