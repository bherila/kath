<?php

namespace App\Http\Requests;

use App\Layouts\Layout;
use App\Models\SiteSettings;
use App\Models\Upload;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePostRequest extends FormRequest
{
    /** @return array<string, list<ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:150'],
            'template_id' => Layout::templateRules(),
            'summary' => ['required', 'string', 'max:500'],
            'happened_on' => ['required', 'date_format:Y-m-d'],
            'categories' => ['required', 'array'],
            'categories.*' => ['string', 'distinct', Rule::in(array_keys(SiteSettings::categories()))],
            'cover' => [$this->isMethod('POST') ? 'prohibited' : 'sometimes', 'nullable', 'array:key,alt,focus'],
            'cover.key' => ['required_with:cover', 'string', 'regex:/^'.Upload::KEY_PATTERN.'$/D'],
            'cover.alt' => ['nullable', 'string', 'max:500'],
            'cover.focus' => ['required_with:cover', Rule::in(['start', 'center', 'end'])],
            'schema_revision' => ['sometimes', 'integer', 'min:1'],
            'complete' => ['required_with:schema_revision', 'in:1'],
            'extra' => ['sometimes', 'array', 'max:60'],
            'peaks' => ['array', 'max:30'],
            'peaks.*.name' => ['required', 'string', 'max:100'],
            'peaks.*.elevation' => ['required', 'integer', 'between:1,29032'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'complete.*' => 'The form arrived incomplete. Reload the saved draft and try a smaller change.',
            'happened_on.*' => 'Enter the date of the trip.',
            'categories.*' => 'Choose at least one category from the list.',
            'peaks.*.*.*' => 'Write one peak on each line, with its elevation in feet: Example Peak, 14,000',
        ];
    }

    /** The form takes one peak per line, such as "Example Peak, 14,000 ft". */
    protected function prepareForValidation(): void
    {
        if ($this->input('cover.key') === null && $this->has('cover.key')) {
            $this->merge(['cover' => null]);
        }
        $peaks = [];
        foreach (preg_split('/\R/', (string) $this->string('peaks_text')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $matched = preg_match('/^(.*\S)[\s,]+(\d{1,2},?\d{3}|\d{1,3})(?:\s*(?:ft|feet|\'))?\.?$/iU', $line, $parts) === 1;
            $peaks[] = [
                'name' => $matched ? rtrim($parts[1], ', ') : $line,
                'elevation' => $matched ? (int) str_replace(',', '', $parts[2]) : null,
            ];
        }
        $this->merge(['peaks' => $peaks]);
    }
}
