@extends('layouts.app')

@section('title', 'Page not found')
@section('private', 'true')

@section('content')
    <h1 class="page-title">Page not found</h1>
    <p class="lead">That page doesn’t exist, or it has moved.</p>
    <p class="mt-6"><a href="{{ route('home') }}" class="link">Go to the home page</a></p>
@endsection
