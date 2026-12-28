@extends('layouts.app')

@section('title', 'All posts')

@section('content')
    <h1 class="page-title">All posts</h1>

    <div class="mt-8">
        @if ($posts->isEmpty())
            <p class="text-muted-foreground">Nothing here yet.</p>
        @else
            @include('partials.post-list')
            <div class="mt-8">{{ $posts->links('partials.pagination') }}</div>
        @endif
    </div>
@endsection
