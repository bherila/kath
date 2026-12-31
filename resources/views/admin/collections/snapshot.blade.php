@if (isset($data['fields']))
    <p class="font-semibold">{{ $data['name'] }}</p>
    <ol class="mt-3 divide-y divide-border">
        @foreach ($data['fields'] as $field)
            <li class="py-2">
                <strong>{{ $field['label'] }}</strong>
                <span class="field-hint">{{ \App\Collections\Fields::TYPES[$field['type']] }}
                    @if ($field['unit'] ?? '') · {{ $field['unit'] }} @endif
                    @if ($field['required'] ?? false) · Required @endif
                    @if ($field['multiple'] ?? false) · Several @endif
                    @if ($field['collection_id'] ?? null) · Collection #{{ $field['collection_id'] }} @endif
                </span>
                @if ($field['description'] ?? '')<p>{{ $field['description'] }}</p>@endif
                @if ($field['options'] ?? null)<p>{{ str_replace("\n",' · ',\App\Collections\ChoiceLabels::lines($field)) }}</p>@endif
                @if (isset($field['default']))<p>Default · {{ is_bool($field['default']) ? ($field['default'] ? 'Yes' : 'No') : \App\Collections\ChoiceLabels::display($field,$field['default']) }}</p>@endif
            </li>
        @endforeach
    </ol>
@else
    <p class="field-hint">/{{ $data['slug'] }}</p>
    <dl class="mt-3">
        @foreach ($fields as $field)
            @php($value = $data['values'][$field['id']] ?? null)
            <dt class="mt-3 text-sm font-semibold">{{ $field['label'] }}</dt>
            <dd class="mt-1">
                @if ($value === null)
                    <span class="field-hint">Empty</span>
                @elseif (in_array($field['type'],['image','gallery','file','track'],true))
                    @foreach ($field['type']==='gallery' ? $value : [$value] as $entry)
                        @php($asset = ($choices['uploads'] ?? collect())->get(in_array($field['type'],['file','track'],true)?$field['type']:'photo',collect())->firstWhere('key',$entry['key']))
                        @if ($asset?->widths)
                            <img class="mb-1 max-h-36 rounded" loading="lazy" src="{{ route('media',[$asset->key,min($asset->widths)]) }}" alt="{{ $entry['alt'] ?? '' }}">
                        @endif
                        <p>{{ $asset?->name ?? 'Unavailable upload' }} {{ $entry['alt'] ?? '' }}@isset($entry['ends']) · {{ $entry['ends'] === 'shown' ? 'Whole track' : 'Start and end hidden' }}@endisset</p>
                    @endforeach
                @elseif ($field['type']==='link')
                    {{ $value['url'] ?? ($choices['posts'][$value['post_id']] ?? 'Unavailable page') }}
                @elseif (in_array($field['type'],['reference','post'],true))
                    @foreach ((array)$value as $target)
                        {{ $choices[$field['collection_id'] ?? 'posts'][$target] ?? 'Unavailable item' }} (#{{ $target }})@if (!$loop->last), @endif
                    @endforeach
                @elseif (is_bool($value))
                    {{ $value ? 'Yes' : 'No' }}
                @else
                    <span class="whitespace-pre-line">{{ \App\Collections\ChoiceLabels::display($field,$value) }}</span> {{ $field['unit'] ?? '' }}
                @endif
            </dd>
        @endforeach
    </dl>
@endif
