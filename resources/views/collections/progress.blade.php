<div class="block-progress">
    @if ($heading !== '')<h2 class="mb-4 text-2xl font-semibold">{{ $heading }}</h2>@endif
    <p><strong>{{ number_format($total['done']) }}</strong> of {{ number_format($total['all']) }} {{ $words }}</p>
    <progress aria-hidden="true" max="{{ $total['all'] }}" value="{{ $total['done'] }}"></progress>
    @if ($groups)
        <ul>
            @foreach ($groups as $name => $count)
                <li>
                    <span>{{ $name }}</span> <span>{{ number_format($count['done']) }} of {{ number_format($count['all']) }}</span>
                    <progress aria-hidden="true" max="{{ $count['all'] }}" value="{{ $count['done'] }}"></progress>
                </li>
            @endforeach
        </ul>
    @endif
</div>
