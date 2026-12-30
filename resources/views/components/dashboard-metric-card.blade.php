@props([
    'title',
    'value',
    'chartType' => 'ring',
    'percent' => 0,
    'detail' => null,
    'segments' => [],
    'href' => null,
])

@php
    $chartPercent = min(100, max(0, (float) $percent));
    $segmentTotal = array_sum(array_column($segments, 'value'));
@endphp

@if ($href)
    <a href="{{ $href }}" class="block h-full rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
@endif
<article class="relative flex h-full min-h-[190px] flex-col rounded-xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
    <div class="flex min-h-[104px] flex-col">
        <div class="min-w-0">
            <p class="text-sm font-medium text-slate-500">{{ $title }}</p>
            <p class="mt-1.5 text-2xl font-semibold tabular-nums text-slate-900">{{ $value }}</p>
            @if ($detail)
                <p class="mt-1 min-h-8 text-xs leading-4 text-slate-500">{{ $detail }}</p>
            @endif
        </div>
        @if ($chartType === 'ring')
            <div
                class="absolute right-5 top-5 flex h-16 w-16 shrink-0 items-center justify-center rounded-full"
                style="background: conic-gradient(var(--asin-green) {{ $chartPercent }}%, #e2e8f0 {{ $chartPercent }}% 100%)"
                role="img"
                aria-label="{{ $title }}: {{ number_format($chartPercent, 1) }} persen"
            >
                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white text-xs font-bold tabular-nums text-slate-700">
                    {{ number_format($chartPercent, 0) }}%
                </div>
            </div>
        @endif
    </div>

    @if ($chartType === 'bar')
        <div class="mt-auto pt-4">
            <div
                class="h-3 overflow-hidden rounded-full bg-slate-100"
                role="progressbar"
                aria-label="{{ $title }}"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="{{ $chartPercent }}"
            >
                <div class="h-full rounded-full bg-asin-green transition-[width] duration-500" style="width: {{ $chartPercent }}%"></div>
            </div>
        </div>
    @elseif ($chartType === 'distribution')
        <div class="mt-auto pt-4">
            <div class="flex h-3 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="Distribusi {{ strtolower($title) }}">
                @if ($segmentTotal > 0)
                    @foreach ($segments as $segment)
                        <span
                            class="h-full transition-[width] duration-500"
                            style="width: {{ (float) $segment['value'] / $segmentTotal * 100 }}%; background-color: {{ $segment['color'] }}"
                            title="{{ $segment['label'] }}: {{ $segment['value'] }}"
                        ></span>
                    @endforeach
                @endif
            </div>
            <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1">
                @foreach ($segments as $segment)
                    <span class="inline-flex items-center gap-1.5 text-[11px] text-slate-500">
                        <span class="h-2 w-2 rounded-full" style="background-color: {{ $segment['color'] }}"></span>
                        {{ $segment['label'] }} <strong class="font-semibold text-slate-700">{{ $segment['value'] }}</strong>
                    </span>
                @endforeach
            </div>
        </div>
    @endif
</article>
@if ($href)
    </a>
@endif
