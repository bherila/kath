@extends('layouts.app')
@section('title', $title)
@section('private', 'true')
@section('content')
    <div class="max-w-3xl">
        <h1 class="page-title">{{ $title }}</h1>
        <p class="mt-2 text-muted-foreground">{{ $intro }}</p>
        @include('admin.status')
        @if ($errors->any())
            <div class="notice notice-error mt-6" role="alert">
                <p class="font-medium">Settings weren't saved.</p>
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @error('revision')<a class="link" href="{{ url()->current() }}">Reload settings</a>@enderror
            </div>
        @endif

        <form method="post" action="{{ route('admin.settings.update') }}" class="mt-8 space-y-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $site['revision']) }}">
            @include('admin.settings.'.$page)
            <div class="flex flex-wrap items-center gap-6 border-t border-border pt-6">
                <button class="button" type="submit">Save</button>
                <a class="link" href="{{ url()->current() }}">Discard changes</a>
                <p class="field-hint">Changes go live as soon as you save.</p>
            </div>
        </form>
    </div>
@endsection
