<a class="link" href="{{ route('admin.collections.index') }}">All collections</a>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="page-title mr-auto wrap-anywhere">{{ $collection->draft['name'] }}</h1>
    @yield('actions')
</div>
<nav class="mb-6 mt-4 flex flex-wrap items-center gap-x-5 border-b border-border text-sm" aria-label="Collection">
    @foreach (['items'=>'Items','fields'=>'Fields','review'=>'Review & history'] as $target=>$label)
        <a class="inline-flex min-h-11 items-center border-b-2 border-transparent text-muted-foreground hover:text-primary aria-[current=page]:border-primary aria-[current=page]:font-semibold aria-[current=page]:text-primary"
           href="{{ route('admin.collections.'.$target,$collection) }}"
           @if(request()->routeIs('admin.collections.'.$target)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    @includeIf('admin.collections.extras', ['item'=>$item ?? null])
    @includeIf('admin.collections.transfer')
</nav>
@include('admin.collections.messages')
