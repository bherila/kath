@php
    $rows = old('social', session()->hasOldInput('revision') ? [] : $site['social']);
@endphp
<p class="field-hint">Use the full HTTPS address of each profile.</p>
@include('admin.settings.rows', ['group' => 'social', 'isCategory' => false, 'rows' => $rows ?: []])
