@extends('layouts.app')

@section('content')
    <h1 class="page-title">{{ \App\Models\SiteSettings::read()['name'] }}</h1>
    <p class="lead">{{ \App\View\Tags::inSite(\App\Models\SiteSettings::read()['tagline']) }}</p>

    <section class="mt-10" aria-label="Latest posts">
        @if ($posts->isEmpty())
            <p class="text-muted-foreground">The first trip report is on its way.</p>
        @else
            @include('partials.post-list')
            <p class="mt-8"><a href="{{ route('blog.index') }}" class="link">See all posts</a></p>
        @endif
    </section>
@endsection
