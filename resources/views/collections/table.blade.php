<div class="item-list">
@if ($heading !== '')<h2 class="mb-4 text-2xl font-semibold">{{ $heading }}</h2>@endif
<div class="overflow-x-auto">
    <table class="item-table">
        <thead>
            <tr>
                <th scope="col">Name</th>
                @foreach ($columns as $label)<th scope="col">{{ $label }}</th>@endforeach
                @if ($trips !== null)<th scope="col">{{ $tripsLabel }}</th>@endif
            </tr>
        </thead>
        @foreach ($groups as $name => $rows)
            <tbody>
                @if ($name !== '')<tr><th scope="rowgroup" colspan="{{ count($columns) + ($trips === null ? 1 : 2) }}">{{ $name }}</th></tr>@endif
                @foreach ($rows as $row)
                    @php($parts = array_column($row['parts'], null, 'field'))
                    <tr>
                        <th scope="row">@if ($row['url'])<a class="link" href="{{ $row['url'] }}">{{ $row['title'] }}</a>@else{{ $row['title'] }}@endif</th>
                        @foreach (array_keys($columns) as $field)
                            @php($part = $parts[$field] ?? null)
                            <td @class(['whitespace-nowrap' => mb_strlen(implode('', array_column($part['content'] ?? [], 'text'))) < 16])>@if ($part)@include('collections.cell', ['before' => ''])@endif</td>
                        @endforeach
                        @if ($trips !== null)
                            <td>
                                @foreach ($trips[$row['id']] ?? [] as $trip)
                                    <a class="link whitespace-nowrap" href="{{ $trip->publicPath() }}" title="{{ $trip->title }}">{{ $trip->happened_on->format('M j, Y') }}</a>@if (! $loop->last), @endif
                                @endforeach
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>
</div>
</div>
