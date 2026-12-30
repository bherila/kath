@extends('layouts.app')
@section('private','true')
@section('title','Collection transfer')
@section('content')
    <a class="link" href="{{ route('admin.collections.items',$collection) }}">{{ $collection->draft['name'] }}</a>
    @include('admin.collections.messages')
    @if (isset($plan))
        @php($updates = count(array_filter(array_column($plan,'id'))))
        <h1 class="page-title mt-3">Review import</h1>
        <p class="lead">{{ count($plan) - $updates }} new · {{ $updates }} changed · {{ $unchanged }} unchanged</p>
        <p class="notice mt-4">Nothing has been saved. This preview expires in ten minutes. Published content stays as it is.</p>
        <div class="my-6 divide-y divide-border border-y border-border">
            @foreach ($plan as $change)
                <details class="py-3">
                    <summary class="min-h-11 cursor-pointer py-2 font-semibold wrap-anywhere">{{ $change['id'] ? 'Update #'.$change['id'] : 'New' }} · {{ $change['draft']['values']['title'] }}</summary>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @if ($change['before'])
                            <section class="card min-w-0 wrap-anywhere">
                                <h2 class="font-semibold">Current draft</h2>
                                @include('admin.collections.snapshot',['data'=>$change['before']])
                            </section>
                        @endif
                        <section class="card min-w-0 wrap-anywhere">
                            <h2 class="font-semibold">Proposed draft</h2>
                            @include('admin.collections.snapshot',['data'=>$change['draft']])
                        </section>
                    </div>
                </details>
            @endforeach
        </div>
        <form class="flex flex-wrap items-center gap-5" method="post" action="{{ route('admin.collections.import.apply',$collection) }}">
            @csrf
            <a class="link" href="{{ route('admin.collections.transfer',$collection) }}">Choose another file</a>
            @if ($plan)
                <input type="hidden" name="token" value="{{ $token }}">
                <button class="button min-h-11" name="confirm" value="1">Save {{ count($plan) }} {{ Str::plural('draft',count($plan)) }}</button>
            @endif
        </form>
    @else
        <h1 class="page-title mt-3">{{ $collection->system_key==='trips' ? 'Export' : 'Import and export' }}</h1>
        <div class="mt-6 grid items-start gap-6 md:grid-cols-2">
            <section class="card">
                <h2 class="text-xl font-semibold">Download items</h2>
                <p class="my-3">Includes all active items with their latest drafts, even unpublished changes. Keep the file private.</p>
                <div class="flex flex-wrap gap-2">
                    @foreach (['csv','json'] as $format)
                        <a href="{{ route('admin.collections.export',[$collection,$format]) }}" class="button-quiet min-h-11">Download {{ strtoupper($format) }}</a>
                    @endforeach
                </div>
            </section>
            @if ($collection->system_key!=='trips')
                <section class="card">
                    <h2 class="text-xl font-semibold">Import drafts</h2>
                    <p class="my-3">Choose a UTF-8 CSV or JSON file with up to {{ \App\Collections\Exchange::LIMIT }} items and 2 MB. Review the changes before saving.</p>
                    <form class="space-y-4" method="post" enctype="multipart/form-data" action="{{ route('admin.collections.import.preview',$collection) }}">
                        @csrf
                        <label class="field-label block">File
                            <input type="file" class="field min-h-11" required name="file" accept=".json,.csv">
                        </label>
                        <button class="button min-h-11">Preview import</button>
                    </form>
                </section>
            @endif
        </div>
        <section class="mt-8">
            <h2 class="text-xl font-semibold">Field names and IDs</h2>
            @if ($collection->system_key!=='trips')
                <p class="my-3">For new items, use CSV field labels or IDs as column headers. For updates, edit an export and keep its IDs and revision numbers. Omitted columns preserve current values. Empty cells clear values. Rows without an ID create items.</p>
                <p class="field-hint">Use JSON inside CSV cells for links, images, files and lists. An apostrophe protects spreadsheet cells beginning with an operator. Choose JSON to preserve exact values.</p>
            @endif
            <dl class="mt-4 divide-y divide-border border-y border-border">
                @foreach ($collection->live['fields'] as $field)
                    <div class="grid gap-1 py-3 sm:grid-cols-2">
                        <dt>{{ $field['label'] }} <span class="field-hint">{{ \App\Collections\Fields::TYPES[$field['type']] }}</span></dt>
                        <dd><code class="text-sm wrap-anywhere">{{ $field['id'] }}</code></dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif
@endsection
