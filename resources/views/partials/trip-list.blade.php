@if (trim($heading) !== '')
    <h2 class="mb-4 text-2xl font-semibold tracking-tight">{{ $heading }}</h2>
@endif
<ul class="trip-cards">
    @foreach ($posts as $trip)
        <li class="card">
            @include('partials.trip-cover', ['cover' => $trip->cover])
            <time class="text-sm text-muted-foreground" datetime="{{ $trip->happened_on->toDateString() }}">{{ $trip->happened_on->format('M j, Y') }}</time>
            <h3 class="mt-1 text-xl font-semibold tracking-tight"><a class="card-link" href="{{ route('blog.show', $trip, false) }}">{{ $trip->title }}</a></h3>
            <p class="mt-2 text-muted-foreground">{{ $trip->summaryText() }}</p>
        </li>
    @endforeach
</ul>
