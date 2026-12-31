@extends('layouts.app')
@section('private','true')
@section('title',$collection->draft['name'].' items')
@section('actions')
    @if ($drafts)<a href="{{ route('admin.collections.drafts',$collection) }}" class="button-quiet min-h-11">Publish drafts ({{ $drafts }})</a>@endif
    @if ($collection->live)<a href="{{ route('admin.collections.items.create',$collection) }}" class="button min-h-11">New item</a>@endif
@endsection
@section('content')
    @include('admin.collections.tabs')
    @if (!$collection->live)
        <p class="notice">Publish the <a href="{{ route('admin.collections.fields',$collection) }}" class="link">collection fields</a> before adding items.</p>
    @elseif ($collection->status()==='Changed')
        <p class="notice">Items use the published fields. <a class="link" href="{{ route('admin.collections.review',$collection) }}">Review field changes</a></p>
    @endif
    <form method="get" class="my-6 flex flex-wrap items-end gap-3">
        <label class="field-label min-w-40 flex-1">Search by name
            <input class="field min-h-11" type="search" name="q" value="{{ $search }}" maxlength="100">
        </label>
        @if ($choice)
            <label class="field-label">{{ $choice['label'] }}
                <select class="field min-h-11" name="choice"><option value="">All</option>
                    @foreach ($choice['options'] as $option)<option value="{{ $option }}" @selected($selected===$option)>{{ \App\Collections\ChoiceLabels::display($choice,$option) }}</option>@endforeach
                </select>
            </label>
        @endif
        <label class="field-label">Status
            <select class="field min-h-11" name="filter">
                @foreach ([''=>'All active','published'=>'Published','draft'=>'Draft','changed'=>'Changed','archived'=>'Archived'] as $key=>$name)
                    <option value="{{ $key }}" @selected($key===$filter)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button class="button-quiet min-h-11">Search</button>
        @if ($search!=='' || $filter!=='' || $selected!=='')<a href="{{ route('admin.collections.items',$collection) }}" class="link inline-flex min-h-11 items-center">Clear</a>@endif
    </form>
    @php
        $columns = collect($collection->live['fields'] ?? [])->filter(fn ($field) => $field['id']!=='title' && in_array($field['type'],['text','number','date','choice','boolean'],true))->take(2);
    @endphp
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead class="text-sm text-muted-foreground"><tr>
                <th class="py-3">Name</th>
                @foreach ($columns as $column)<th class="hidden px-3 sm:table-cell">{{ $column['label'] }}</th>@endforeach
                <th class="text-right">Status</th>
            </tr></thead>
            <tbody class="divide-y divide-border border-y border-border">
                @forelse ($items as $row)
                    <tr>
                        <th scope="row" class="py-2 pr-3 font-medium wrap-anywhere">
                            @if ($row->archived_at && $collection->system_key==='trips')
                                {{ $row->draft['values']['title'] }}
                            @else
                                <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.collections.items.edit',[$collection,$row]) }}">{{ $row->draft['values']['title'] }}</a>
                            @endif
                            <span class="field-hint block">/{{ $row->draft['slug'] }}</span>
                        </th>
                        @foreach ($columns as $column)
                            @php($value = $row->draft['values'][$column['id']] ?? null)
                            <td class="hidden max-w-60 px-3 wrap-anywhere sm:table-cell">
                                @if ($value===null) — @else {{ is_bool($value) ? ($value ? 'Yes':'No') : \App\Collections\ChoiceLabels::display($column,$value) }} {{ $column['unit'] ?? '' }} @endif
                            </td>
                        @endforeach
                        <td class="text-right"><span class="rounded-full bg-muted px-3 py-1 text-sm">{{ $row->status() }}</span></td>
                    </tr>
                @empty
                    <tr><td class="py-8 text-muted-foreground" colspan="{{ $columns->count()+2 }}">No items here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links('partials.pagination') }}
@endsection
