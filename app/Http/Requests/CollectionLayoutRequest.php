<?php

namespace App\Http\Requests;

use App\Collections\MetaPattern;
use App\Models\CmsCollection;
use App\View\PageMeta;
use App\View\Tags;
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
            'meta' => ['sometimes', 'array:title,description,image,site_name,hidden,tags'],
            'meta.image' => ['nullable', 'string', 'max:64'],
            ...PageMeta::rules('meta', 300, 1000),
            'sample' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function design(CmsCollection $collection): array
    {
        $fields = Tags::definitions($collection);
        $meta = PageMeta::fromInput($this->validated('meta'));
        foreach (['title', 'description'] as $key) {
            if (isset($meta[$key])) {
                $meta[$key] = MetaPattern::encode($meta[$key], $fields);
            }
        }
        foreach ($meta['tags'] ?? [] as $i => $tag) {
            $meta['tags'][$i]['content'] = MetaPattern::encode($tag['content'], $fields);
        }

        // Preserve spaces around labels and units through TrimStrings. Presentation
        // validates each field against the current published schema under lock.
        return $this->only('prefix', 'sort', 'direction', 'limit', 'filter', 'operator', 'match') + [
            'lines' => json_decode($this->validated('bindings'), true, flags: JSON_THROW_ON_ERROR),
        ] + ($meta ? ['meta' => $meta] : []);
    }
}
