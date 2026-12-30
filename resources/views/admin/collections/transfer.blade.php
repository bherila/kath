@if ($collection->live)
    <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.collections.transfer',$collection) }}">{{ $collection->system_key==='trips' ? 'Export' : 'Import & export' }}</a>
@endif
