<ul class="mt-4 flex flex-wrap gap-2" aria-label="Categories">
    @foreach ($post->categoryNames() as $slug => $name)
        <li><a href="{{ route('category', $slug) }}" class="tag">{{ $name }}</a></li>
    @endforeach
</ul>
