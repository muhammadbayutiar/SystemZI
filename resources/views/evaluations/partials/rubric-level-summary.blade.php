<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2">
    <p class="text-sm font-semibold text-slate-800">{{ $criterion->label }}</p>
    @include('evaluations.partials.criterion-score', [
        'criterion' => $criterion,
        'metrics' => $metrics,
        'assessmentLabel' => $assessmentLabel,
    ])
</div>
