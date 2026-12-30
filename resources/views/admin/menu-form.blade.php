<form id="menus" action="{{ route('admin.menus.update') }}" method="POST">
    @csrf
    <div class="flex flex-wrap items-center gap-3">
        @if ($embedded ?? false)
            <h3 class="mr-auto text-lg font-semibold">Navigation links</h3>
        @else
            <h1 class="page-title mr-auto">Menus</h1>
        @endif
        <a class="button-quiet" data-discard-menu href="{{ url()->current() }}">Discard</a>
        <button class="button" id="publish" disabled>{{ ($embedded ?? false) ? 'Publish menus' : 'Publish' }}</button>
    </div>
    <p class="mt-2 text-muted-foreground">Choose where each link goes. Page links follow address changes. Both menus go live together when you publish.</p>
    @unless ($embedded ?? false) @include('admin.status') @endunless
    <noscript>Enable JavaScript to edit menus.</noscript>
    <p id="menu-status" role="status" class="mt-3 text-sm font-medium"></p>
    <p id="menu-error" role="alert" class="field-error" tabindex="-1"></p>
    <section class="card mt-5" aria-label="Preview">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="mr-auto text-lg font-semibold">Preview</h2>
            @foreach (['desktop' => 'Desktop', 'phone' => 'Phone'] as $mode => $label)
                <button class="button-quiet min-h-11 text-sm aria-pressed:bg-muted" type="button" data-width="{{ $mode }}" aria-pressed="{{ $mode === 'desktop' ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div id="preview" class="mx-auto mt-4 overflow-hidden rounded-lg border border-border bg-background wrap-anywhere">
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <strong>{{ \App\Models\SiteSettings::read()['name'] }}</strong>
                <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm" data-preview="header"></div>
            </div>
            <div class="border-y border-border bg-muted py-6 text-center text-sm text-muted-foreground">Page content</div>
            <div class="flex flex-wrap justify-between gap-2 px-4 py-3 text-sm">
                <span>© {{ date('Y') }} {{ \App\Models\SiteSettings::read()['name'] }}</span>
                <div class="flex flex-wrap gap-x-4 gap-y-2" data-preview="footer"></div>
            </div>
        </div>
    </section>
    @foreach (['header' => 'Header', 'footer' => 'Footer'] as $key => $name)
        <section class="mt-9 scroll-mt-6" id="{{ $key }}" aria-labelledby="{{ $key }}-heading">
            <div class="flex items-center justify-between gap-4">
                <h2 id="{{ $key }}-heading" class="text-xl font-semibold">{{ $name }} menu</h2>
                <button type="button" class="button-quiet min-h-11" data-add="{{ $key }}">Add link</button>
            </div>
            <ol class="mt-3 divide-y divide-border border-y border-border"></ol>
            <p class="field-hint mt-2" data-empty>No links in this menu.</p>
            @if ($key === 'footer')
                <p class="mt-4 text-sm"><strong>Edit posts</strong> · Always available to editors. Hidden from readers.</p>
            @endif
        </section>
    @endforeach
</form>
<template id="menu-row">
    <li class="py-3">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <div class="mr-auto min-w-0 flex-1 basis-44 wrap-anywhere">
                <span class="font-semibold" data-label></span>
                <span class="ml-1 rounded bg-muted px-2 py-1 text-xs" data-hidden>Hidden</span>
                <p class="field-hint" data-path></p>
            </div>
            <button type="button" class="button-quiet min-h-11 disabled:opacity-40" data-act="up">↑</button>
            <button type="button" class="button-quiet min-h-11 disabled:opacity-40" data-act="down">↓</button>
            <button type="button" class="button-quiet min-h-11" aria-expanded="false" data-act="edit">Edit</button>
        </div>
        <div class="mt-3 rounded-lg bg-muted p-4" data-fields hidden>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="field-label">Link label<input class="field" maxlength="{{ \App\Models\SiteMenu::MAX_LABEL }}" data-input="label"></label>
                <label class="field-label min-w-0">Destination
                    <select data-input="target" class="field">
                        <option value="">Choose a destination</option>
                        <option value="external">External website</option>
                        @foreach ($choices as $choice)
                            <option value="{{ $choice['id'] }}">{{ $choice['title'] }} · {{ $choice['path'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field-label sm:col-span-2" hidden>External HTTPS address<input type="url" maxlength="2048" placeholder="https://example.test/" data-input="url" class="field"></label>
            </div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" data-input="hidden">Hide from readers</label>
                <button type="button" class="link min-h-11 text-destructive" data-act="remove">Remove link</button>
            </div>
        </div>
    </li>
</template>
@include('admin.menu-script')
