@foreach ($values as $id=>$part)
    @if (is_array($part))
        @include('admin.hidden-values',['prefix'=>$prefix.'['.$id.']','values'=>$part])
    @else
        <input type="hidden" name="{{ $prefix }}[{{ $id }}]" value="{{ is_bool($part) ? (int)$part : $part }}">
    @endif
@endforeach
