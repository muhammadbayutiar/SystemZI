@if ($criterion->weight !== null || $criterion->is_scored)
    <span class="mt-2 inline-flex flex-wrap gap-2 text-xs">
        @if ($criterion->weight !== null)
            <span class="rounded bg-slate-100 px-2.5 py-2 text-slate-600">
                Bobot <span class="font-semibold text-slate-800">{{ rtrim(rtrim(number_format((float) $criterion->weight, 3), '0'), '.') }}</span>
            </span>
        @endif
        @if ($criterion->is_scored)
            <span class="rounded bg-indigo-50 px-2.5 py-2 text-slate-600">
                Nilai {{ $assessmentLabel ?? '' }} <span class="font-semibold text-slate-800" data-live-score-criterion="{{ $criterion->id }}" data-live-score-mode="{{ strtolower($assessmentLabel ?? '') }}" data-live-score-metric="score">{{ $metrics['score'] ?? '—' }}</span>
            </span>
            <span class="rounded bg-indigo-50 px-2.5 py-2 text-slate-600">
                % {{ $assessmentLabel ?? '' }} <span class="font-semibold text-slate-800" data-live-score-criterion="{{ $criterion->id }}" data-live-score-mode="{{ strtolower($assessmentLabel ?? '') }}" data-live-score-metric="percent">{{ $metrics['percent'] ?? '—' }}</span>
            </span>
        @endif
    </span>
@endif
