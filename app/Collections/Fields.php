<?php

namespace App\Collections;

use App\Models\CmsCollection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Fields
{
    public const TYPES = [
        'text' => 'Text', 'long_text' => 'Long text / Markdown', 'number' => 'Number', 'date' => 'Date',
        'datetime' => 'Date and time', 'choice' => 'Choice', 'multi_choice' => 'Multiple choice',
        'boolean' => 'Yes or no', 'image' => 'Image', 'gallery' => 'Image gallery', 'file' => 'File attachment',
        'link' => 'Link', 'post' => 'Page or post', 'reference' => 'Another collection',
        'location' => 'Map location', 'track' => 'GPX track',
    ];

    public const SCALARS = ['text', 'long_text', 'number', 'date', 'datetime', 'choice', 'boolean'];

    public static function title(): array
    {
        return ['id' => 'title', 'label' => 'Name', 'type' => 'text', 'required' => true];
    }

    /** The browser does not choose new identifiers. Never recycle a removed field's ID. */
    public static function definition(CmsCollection $collection, array $draft, bool $restoring = false): array
    {
        Validator::make($draft, [
            'name' => ['required', 'string', 'max:100'],
            'fields' => ['required', 'array', 'list', 'max:60'],
            'fields.*' => ['array:id,type,label,required,description,default,unit,options,labels,multiple,collection_id'],
            'fields.*.id' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]*$/D'],
            'fields.*.type' => ['required', 'string', Rule::in(array_keys(self::TYPES))],
            'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.description' => ['nullable', 'string', 'max:500'],
            'fields.*.unit' => ['nullable', 'string', 'max:30'],
            'fields.*.default' => ['nullable', function ($attribute, $value, $fail) {
                if (! is_scalar($value)) {
                    $fail('Choose a single default value.');
                }
            }],
            'fields.*.required' => ['sometimes', 'boolean'],
            'fields.*.multiple' => ['sometimes', 'boolean'],
            'fields.*.collection_id' => ['nullable', 'integer', 'min:1'],
            'fields.*.labels' => ['sometimes', 'array', 'max:120'],
            'fields.*.options' => ['nullable', 'array', 'list', 'max:120'],
            'fields.*.options.*' => ['required', 'string', 'max:120'],
        ])->validate();

        $prior = array_column($collection->draft['fields'] ?? [self::title()], null, 'id');
        $protected = $collection->protectedFields();
        $fields = [];
        $targets = [];
        $labels = [];
        foreach ($draft['fields'] as $raw) {
            $id = $raw['id'] ?? 'f_'.Str::ulid();
            $type = $raw['type'];
            $label = trim($raw['label']);
            $key = Str::lower($label);
            if (isset($labels[$key]) || isset($fields[$id])) {
                self::error("Each field needs a distinct name and identity. Check $label.");
            }
            $labels[$key] = true;
            if (! $restoring && isset($raw['id']) && ! isset($prior[$id])) {
                self::error('That field no longer exists. Reload the latest fields.');
            }
            $field = ['id' => $id, 'label' => $label, 'type' => $type, 'required' => (bool) ($raw['required'] ?? false)];
            if (isset($raw['description'])) {
                $field['description'] = trim($raw['description']);
            }
            if ($type === 'number' && isset($raw['unit'])) {
                $field['unit'] = trim($raw['unit']);
            }
            if (in_array($type, ['choice', 'multi_choice'], true) && $id !== 'categories') {
                $options = array_map('trim', $raw['options'] ?? []);
                if (! $options || count(array_unique($options)) !== count($options)) {
                    self::error("Provide distinct choices for $label.");
                }
                $field['options'] = $options;
                if (! empty($raw['labels'])) {
                    foreach ($raw['labels'] as $key => $display) {
                        if (! in_array((string) $key, $options, true) || ! is_string($display) || trim($display) === '' || mb_strlen($display) > 120 || preg_match('/\R/', $display)) {
                            self::error("Provide a single display label of up to 120 characters for each renamed choice in $label.");
                        }
                        $field['labels'][$key] = trim($display);
                    }
                    if (count(array_unique(ChoiceLabels::pairs($field))) !== count($options)) {
                        self::error("Provide distinct display labels for $label.");
                    }
                }
            }
            if (in_array($type, ['post', 'reference'], true)) {
                $field['multiple'] = (bool) ($raw['multiple'] ?? false);
            }
            if ($type === 'reference') {
                $target = (int) ($raw['collection_id'] ?? 0);
                $field['collection_id'] = $target;
                $targets[$target] = true;
            }
            if (isset($raw['default']) && $raw['default'] !== '' && in_array($type, self::SCALARS, true)) {
                $field['default'] = FieldValues::normalize([$field], [$id => $raw['default']], false)[$id];
            }
            if ($old = $prior[$id] ?? null) {
                $locked = in_array($id, $protected, true);
                $lossless = ! $locked && $old['type'] === 'text' && $type === 'long_text';
                if (($old['type'] !== $type && ! $lossless) ||
                    ($old['collection_id'] ?? null) !== ($field['collection_id'] ?? null) ||
                    ($old['multiple'] ?? false) !== ($field['multiple'] ?? false) ||
                    ($locked && ((bool) ($old['required'] ?? false) !== $field['required'] || ($old['unit'] ?? null) !== ($field['unit'] ?? null)))) {
                    self::error("The change to $label could invalidate saved data. Add a separate field instead.");
                }
            }
            $fields[$id] = $field;
        }
        if (array_diff($protected, array_keys($fields))) {
            self::error('The name and built-in fields must remain in this collection.');
        }
        if ($targets && CmsCollection::whereNull('archived_at')->whereKey(array_keys($targets))->count() !== count($targets)) {
            self::error('Choose an active collection on this site for each relationship.');
        }

        return ['name' => trim($draft['name']), 'fields' => array_values($fields)];
    }

    /** Check both reader and editor data, including false and numeric zero, before a schema change. */
    public static function compatible(CmsCollection $collection, array $fields, bool $publishing): void
    {
        $byId = array_column($fields, null, 'id');
        foreach ($collection->items()->whereNull('archived_at')->lazyById(100) as $item) {
            foreach (['draft' => $item->draft, 'live' => $item->live] as $state => $data) {
                if (! $data) {
                    continue;
                }
                foreach ($data['values'] as $id => $value) {
                    if (FieldValues::blank($value)) {
                        continue;
                    }
                    $field = $byId[$id] ?? null;
                    if (! $field || (isset($field['options']) && array_diff((array) $value, $field['options']))) {
                        self::error('This field or choice is used by “'.$data['values']['title'].'” ('.$state.'). Clear its value before removal.');
                    }
                }
                if ($publishing && $state === 'live') {
                    foreach ($fields as $field) {
                        if ($field['required'] && FieldValues::blank($data['values'][$field['id']] ?? null)) {
                            self::error('Make “'.$field['label'].'” optional first, then fill it in on “'.$data['values']['title'].'” before requiring it.');
                        }
                    }
                }
            }
        }
    }

    public static function error(string $message): never
    {
        throw ValidationException::withMessages(['fields' => $message]);
    }
}
