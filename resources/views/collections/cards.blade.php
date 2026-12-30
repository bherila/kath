@if ($rows)
    @if ($heading !== '')<h2 class="mb-4 text-2xl font-semibold">{{ $heading }}</h2>@endif
    <ul class="trip-cards">
        @foreach ($rows as $row)
            <li class="card">
                <h3 class="text-xl font-semibold">@if ($row['url'])<a class="link" href="{{ $row['url'] }}">{{ $row['title'] }}</a>@else{{ $row['title'] }}@endif</h3>
                @include('collections.parts')
            </li>
        @endforeach
    </ul>
@endif
