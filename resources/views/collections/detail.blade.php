@extends('layouts.app')
@section('title', $row['title'])
@section('description', $summary)
@section('content')
    <article class="mx-auto max-w-3xl">
        @if ($list)<p class="mb-3"><a class="link" href="{{ $list->publicPath() }}">{{ $list->title }}</a></p>@endif
        <h1 class="page-title">{{ $row['title'] }}</h1>
        <div class="item-page">@include('collections.parts')</div>
    </article>
@endsection
