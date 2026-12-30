@extends('layouts.app')
@section('title', $row['title'])
@section('content')
    <article class="mx-auto max-w-3xl">
        <h1 class="page-title">{{ $row['title'] }}</h1>
        @include('collections.parts')
    </article>
@endsection
