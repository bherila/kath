@foreach ($row['parts'] as $part)
    <div class="mt-2 wrap-anywhere">
        @foreach ($part['content'] as $piece)
            @php($before=$loop->first?$part['before']:', ')
            @php($after=$loop->last?$part['after']:'')
            @if (isset($piece['image']))
                @php($image=$piece['image'])
                {{ $before }}<img class="my-2 h-auto w-full rounded-lg" alt="{{ $image['alt'] }}" loading="lazy" decoding="async"
                    width="{{ $image['width'] }}" height="{{ $image['height'] }}"
                    src="{{ route('media',[$image['key'],\App\View\TripCover::width($image)],false) }}">{{ $after }}
            @elseif (isset($piece['place']))
                {{ $before }}@include('collections.place', ['place'=>$piece['place'], 'title'=>$row['title']]){{ $after }}
            @elseif (isset($piece['track']))
                {{ $before }}@include('collections.track', ['track'=>$piece['track']]){{ $after }}
            @elseif(isset($piece['markdown']))
                {{ $before }}<div class="block-text">{!! $piece['markdown'] !!}</div>{{ $after }}
            @elseif (!empty($piece['url']))
                {{ $before }}<a class="link" href="{{ $piece['url'] }}">{{ $piece['text'] }}</a>{{ $after }}
            @else
                {{ $before.$piece['text'].$after }}
            @endif
        @endforeach
    </div>
@endforeach
