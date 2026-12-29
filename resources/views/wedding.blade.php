@extends('layouts.app')

@section('title', 'Wedding')
@section('description', 'Katherine and Jack’s wedding photos and videos have their own site.')

@section('content')
    <h1 class="page-title">Katherine &amp; Jack</h1>
    <p class="lead">Our wedding photos and videos have their own site.</p>
    <p class="mt-6"><a href="{{ config('site.wedding_url') }}" class="button">Go to the wedding gallery</a></p>
@endsection
