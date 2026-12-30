<ul class="grid gap-5 sm:grid-cols-2">
    @foreach ($posts as $post)
        <li class="card">
            @include('partials.trip-cover', ['cover' => $post->cover])
            <p class="text-sm text-muted-foreground"><time datetime="{{ $post->happened_on->toDateString() }}">{{ $post->happened_on->format('F j, Y') }}</time></p>
            <h2 class="mt-1 text-xl font-semibold tracking-tight"><a href="{{ route('blog.show', $post) }}" class="card-link">{{ $post->title }}</a></h2>
            <p class="mt-2 text-muted-foreground">{{ $post->summaryText() }}</p>
            @include('partials.categories')
        </li>
    @endforeach
</ul>
