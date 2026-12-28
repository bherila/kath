@extends('layouts.app')

@section('title', 'You can’t edit this site')
@section('private', 'true')

@section('content')
    <h1 class="page-title">You can’t edit this site</h1>
    <p class="lead">You signed in, but this account isn’t on the list of editors.</p>
    <p class="mt-6">If it should be, send this account ID to the person who runs the site:</p>
    <p class="mt-2"><code class="rounded bg-muted px-2 py-1">{{ $subject }}</code></p>
@endsection
