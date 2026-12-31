@extends('layouts.app')
@section('private','true')
@section('title','Publish drafts')
@section('content')
    <a class="link" href="{{ route('admin.collections.items',$collection) }}">{{ $collection->draft['name'] }}</a>
    <h1 class="page-title mt-3">Publish drafts</h1>
    @include('admin.collections.messages')
    @if ($items->isEmpty())
        <p class="lead">{{ $items->total() ? 'Nothing is waiting on this page.' : 'Everything is published.' }}</p>
    @else
        <p class="lead">Readers see the items you tick as soon as you publish.</p>
        @if ($items->hasPages())<p class="notice mt-4">Showing {{ $items->firstItem() }}–{{ $items->lastItem() }} of {{ $items->total() }}. Publish what you tick here before changing pages.</p>@endif
        <form method="post" action="{{ route('admin.collections.drafts.publish',$collection) }}" data-drafts>
            @csrf
            <div class="mt-6 divide-y divide-border border-y border-border">
                <label class="flex min-h-11 items-center gap-3 font-semibold" hidden data-all>
                    <input type="checkbox" class="size-5 accent-primary"> All {{ $items->count() }}
                </label>
                @foreach ($items as $item)
                    @php($title = $item->draft['values']['title'])
                    <div class="flex items-start gap-3">
                        <label class="flex min-h-11 items-center">
                            <input type="checkbox" class="size-5 accent-primary" name="items[{{ $item->id }}]" value="{{ $item->revision }}" aria-label="{{ $title }}" @checked(isset($ticked[$item->id]))>
                        </label>
                        <details class="min-w-0 flex-1">
                            <summary class="min-h-11 cursor-pointer py-2.5 wrap-anywhere">{{ $title }} <span class="field-hint">{{ $item->status() }}</span></summary>
                            <div class="mb-4 grid gap-4 sm:grid-cols-2">
                                @foreach (array_filter(['Live' => $item->live, 'Draft' => $item->draft]) as $label => $data)
                                    <section class="card min-w-0 wrap-anywhere">
                                        <h2 class="mb-3 font-semibold">{{ $label }}</h2>
                                        @include('admin.collections.snapshot')
                                    </section>
                                @endforeach
                            </div>
                            <p class="mb-4"><a class="link" href="{{ route('admin.collections.items.edit',[$collection,$item]) }}">Edit {{ $title }}</a></p>
                        </details>
                    </div>
                @endforeach
            </div>
            <div class="sticky bottom-0 flex flex-wrap items-center gap-5 bg-background py-4">
                <button class="button min-h-11" data-publish>Publish ticked items</button>
                <a class="link" href="{{ route('admin.collections.items',$collection) }}">Leave as drafts</a>
            </div>
        </form>
        <script @cspNonce>
            (() => {
                const form = document.querySelector('[data-drafts]');
                const label = form.querySelector('[data-all]');
                const all = label.querySelector('input');
                const items = [...form.querySelectorAll('input[name^="items["]')];
                const button = form.querySelector('[data-publish]');
                const count = () => {
                    const ticked = items.filter((item) => item.checked).length;
                    all.checked = ticked === items.length;
                    all.indeterminate = ticked > 0 && ticked < items.length;
                    button.disabled = ticked === 0;
                    button.textContent = ticked === 0 ? 'Publish' : `Publish ${ticked} ${ticked === 1 ? 'item' : 'items'}`;
                };
                label.hidden = false;
                all.addEventListener('change', () => { items.forEach((item) => { item.checked = all.checked; }); count(); });
                items.forEach((item) => item.addEventListener('change', count));
                window.addEventListener('pageshow', count);
                count();
            })();
        </script>
    @endif
    {{ $items->links('partials.pagination', ['previousLabel' => 'Previous', 'nextLabel' => 'Next']) }}
@endsection
