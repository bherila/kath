@extends('layouts.app')

@section('title', $name)
@section('description', "{$name} posts from ".\App\Models\SiteSettings::read()['name'].'.')

@section('content')
    <h1 class="page-title">{{ $name }}</h1>

    @if ($peaks->isNotEmpty())
        <section class="mt-8" aria-labelledby="climbed">
            <h2 id="climbed" class="text-xl font-semibold tracking-tight">Climbed so far: {{ $peaks->count() }}</h2>
            <table class="peaks">
                <thead><tr><th scope="col">Peak</th><th scope="col">Elevation</th><th scope="col">Climbed</th></tr></thead>
                <tbody>
                    @foreach ($peaks as $peak)
                        <tr>
                            <th scope="row">{{ $peak['name'] }}</th>
                            <td>{{ number_format($peak['elevation']) }} ft</td>
                            <td>
                                @foreach ($peak['posts'] as $post)
                                    <a href="{{ route('blog.show', $post) }}" class="link">{{ $post->happened_on->format('M j, Y') }}</a>@if (! $loop->last), @endif
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <div class="mt-10">
        @if ($posts->isEmpty())
            <p class="text-muted-foreground">Nothing here yet.</p>
        @else
            @include('partials.post-list')
            <div class="mt-8">{{ $posts->links('partials.pagination') }}</div>
        @endif
    </div>
@endsection
