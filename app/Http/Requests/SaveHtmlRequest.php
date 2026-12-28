<?php

namespace App\Http\Requests;

use App\Blocks\BlockHtml;
use Illuminate\Foundation\Http\FormRequest;

class SaveHtmlRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'html' => ['present', 'nullable', 'string', 'max:'.SaveDraftRequest::MAX_LENGTH],
            'revision' => ['integer', 'min:0'],
        ];
    }

    public function html(): string
    {
        return BlockHtml::clean((string) $this->input('html'));
    }
}
