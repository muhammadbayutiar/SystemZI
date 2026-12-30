@props(['title', 'items', 'description' => null])

<section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-label="{{ $title }}">
    <div class="mb-4">
        <h3 class="text-sm font-bold text-slate-900">{{ $title }}</h3>
        @if ($description)
            <p class="mt-1 text-xs leading-5 text-slate-500">{{ $description }}</p>
        @endif
    </div>

    @if (count($items) > 0)
        <div class="space-y-2">
            @foreach ($items as $item)
                @php($barValue = min(100, max(0, (float) $item['value'])))
                @if (! empty($item['href']))
                    <a href="{{ $item['href'] }}" class="group block rounded-lg px-3 py-2 transition hover:bg-slate-50 focus-visible:bg-slate-50">
                @else
                    <div class="group rounded-lg px-3 py-2 transition hover:bg-slate-50">
                @endif
                    <div class="mb-1.5 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <span class="text-xs font-semibold text-slate-700 group-hover:text-slate-900">{{ $item['label'] }}</span>
                        <span class="text-xs font-bold tabular-nums text-slate-700">{{ number_format($barValue, 1) }}%</span>
                    </div>
                    <div
                        class="dashboard-chart-track relative h-3 overflow-hidden rounded-full bg-slate-100"
                        role="progressbar"
                        aria-label="{{ $item['label'] }}"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $barValue }}"
                    >
                        <div class="absolute inset-y-0 left-0 rounded-full bg-asin-green transition-[width] duration-500 ease-out group-hover:bg-emerald-600" style="width: {{ $barValue }}%"></div>
                        <span class="pointer-events-none absolute inset-y-0 left-1/4 z-10 w-px bg-white/80"></span>
                        <span class="pointer-events-none absolute inset-y-0 left-1/2 z-10 w-px bg-white/80"></span>
                        <span class="pointer-events-none absolute inset-y-0 left-3/4 z-10 w-px bg-white/80"></span>
                    </div>
                    @if (! empty($item['detail']))
                        <p class="mt-1.5 text-[11px] leading-4 text-slate-500">{{ $item['detail'] }}</p>
                    @endif
                @if (! empty($item['href']))
                    </a>
                @else
                    </div>
                @endif
            @endforeach
        </div>
    @else
        <p class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm text-slate-500">Belum ada data untuk ditampilkan.</p>
    @endif
</section>
