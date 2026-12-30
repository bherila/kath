@extends('layouts.app')
@section('title', 'Resolve changes')
@section('private', 'true')

@section('content')
    <div class="mx-auto max-w-3xl wrap-anywhere">
        <h1 class="page-title">Not saved. The draft changed in another tab.</h1>
        <p class="lead">Your edits are still here. Choose which details to keep. The latest content blocks will stay in the draft.</p>
        <form class="mt-6 space-y-6" method="POST" action="{{ route($post->isPage() ? 'admin.pages.update' : 'admin.posts.update', $post) }}">
            @csrf @method('PUT')
            <input type="hidden" name="revision" value="{{ $post->draft_revision }}">
            @foreach ($mine as $key => $value)
                @if ($key === 'collection_values')
                    <input type="hidden" name="schema_revision" value="{{ request('schema_revision') }}">
                    @include('admin.hidden-values',['prefix'=>'extra','values'=>$value ?? []])
                @elseif ($key === 'cover')
                    @foreach (['key', 'alt', 'focus'] as $part)
                        <input type="hidden" name="cover[{{ $part }}]" value="{{ $value[$part] ?? '' }}">
                    @endforeach
                @elseif ($key === 'seo')
                    @php($siteName = $value['site_name'] ?? \App\View\PageMeta::trip($post)['site_name'] ?? true)
                    @foreach (['title' => $value['title'] ?? '', 'description' => $value['description'] ?? '', 'site_name' => (int) $siteName, 'hidden' => (int) ($value['hidden'] ?? false), 'tags' => \App\Rules\MetaTags::text($value['tags'] ?? [])] as $part => $text)
                        <input type="hidden" name="seo[{{ $part }}]" value="{{ $text }}">
                    @endforeach
                @elseif ($key === 'template_id')
                    <input type="hidden" name="template_id" value="{{ $value }}">
                @elseif ($key === 'categories')
                    @foreach ($value as $slug)<input type="hidden" name="categories[]" value="{{ $slug }}">@endforeach
                @else
                    <input type="hidden" name="{{ $key === 'peaks' ? 'peaks_text' : $key }}" value="{{ \App\View\Details::display($key, $value) }}">
                @endif
                @continue($saved[$key] === $value)
                <fieldset>
                    <legend class="text-lg font-semibold">{{ $key === 'cover' && $post->isPage() ? 'Share image' : \App\View\Details::LABELS[$key] }}</legend>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2">
                        @foreach (['Keep mine' => $value, 'Use saved' => $saved[$key]] as $choice => $data)
                            <label class="card min-w-0 cursor-pointer has-checked:border-primary has-checked:ring-1 has-checked:ring-primary">
                                <input class="mr-1 accent-primary" type="radio" name="keep_saved[{{ $key }}]" value="{{ $loop->first ? 'mine' : $key }}" required>
                                <span class="font-semibold">{{ $choice }}</span>
                                @if ($key === 'cover')
                                    @include('admin.cover-value', ['cover' => $data, 'crop' => ! $post->isPage()])
                                @else
                                    <span class="mt-2 block whitespace-pre-line">{{ \App\View\Details::display($key, $data) ?: 'None' }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            <div class="flex flex-wrap items-center gap-4">
                <button class="button">Save draft</button>
                <a class="link" href="{{ route('admin.posts.edit', $post) }}">Use the saved draft</a>
            </div>
            @if (! $post->isPage())<input type="hidden" name="complete" value="1">@endif
                </form>
    </div>
@endsection
