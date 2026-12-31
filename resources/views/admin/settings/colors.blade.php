<fieldset>
    <legend class="field-label">Palette</legend>
    <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
        @foreach (\BWH\Ui\Accent::cases() as $accent)
            <label data-accent="{{ $accent->value }}" class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-ui-bar-line bg-ui-bar px-3 font-medium text-ui-title has-checked:ring-2">
                <input type="radio" name="palette" value="{{ $accent->value }}" @checked(old('palette',$site['palette']) === $accent->value)>
                {{ $accent->label() }}
            </label>
        @endforeach
        <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-border px-3 font-medium text-primary has-checked:ring-2">
            <input type="radio" name="palette" value="custom" @checked(old('palette',$site['palette']) === 'custom')>
            Custom
        </label>
    </div>
</fieldset>
<div>
    <h3 class="field-label">Custom accent colors</h3>
    <p class="field-hint">Links and buttons need a contrast ratio of at least 4.5 to 1 in each theme.</p>
    <div class="mt-3 flex flex-wrap gap-x-10 gap-y-3">
        @foreach (['accent_light' => 'Light theme', 'accent_dark' => 'Dark theme'] as $field => $label)
            <div>
                <label class="flex items-center gap-2">
                    <input type="color" name="{{ $field }}" class="size-10 cursor-pointer rounded border border-field"
                        value="{{ old($field, $site[$field]) }}">
                    {{ $label }}
                    <output class="font-mono text-sm text-muted-foreground">{{ old($field, $site[$field]) }}</output>
                </label>
                @error($field)<p class="field-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
</div>
<script @cspNonce>
    for (const input of document.querySelectorAll('input[type=color]')) {
        input.addEventListener('input', () => { input.nextElementSibling.value = input.value; });
    }
</script>
