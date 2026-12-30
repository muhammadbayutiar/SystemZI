@props(['name', 'label', 'options', 'selected' => null, 'disabled' => false])

<fieldset class="space-y-2">
    <legend class="mb-2 text-sm font-semibold text-slate-700">{{ $label }}</legend>
    <div class="flex flex-wrap items-start gap-2">
        @foreach ($options as $option)
            <label class="choice-option inline-flex max-w-full cursor-pointer items-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition">
                <input
                    type="radio"
                    name="{{ $name }}"
                    value="{{ $option }}"
                    @checked($selected !== null && (string) $selected === (string) $option)
                    @disabled($disabled)
                    class="sr-only"
                >
                <span class="max-w-full whitespace-pre-line break-words leading-6">{{ $option }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
