<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Checks only the name and size. App\Uploads\Gpx checks what is inside. */
class StoreTrackRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['track' => ['bail', 'required', 'file', 'max:'.StoreFileRequest::MAX_KILOBYTES, 'extensions:gpx']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'track.uploaded' => 'That file is larger than the server accepts.',
            'track.max' => 'That file is over '.(StoreFileRequest::MAX_KILOBYTES / 1024).' MB.',
            'track.extensions' => 'Tracks must be GPX files.',
        ];
    }
}
