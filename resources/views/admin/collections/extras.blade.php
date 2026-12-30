@if ($collection->live && !$collection->archived_at)
    <a class="inline-flex min-h-11 items-center border-b-2 border-transparent text-muted-foreground hover:text-primary aria-[current=page]:border-primary aria-[current=page]:font-semibold aria-[current=page]:text-primary"
       href="{{ route('admin.collections.layout', ['collection'=>$collection, 'sample'=>($item?->live && !$item->archived_at) ? $item->id : null]) }}"
       @if(request()->routeIs('admin.collections.layout')) aria-current="page" @endif>Layout &amp; cards</a>
@endif
