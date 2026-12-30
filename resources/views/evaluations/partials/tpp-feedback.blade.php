@php
    $tppAnswer = $criterion->tpp_answer_is_formula
        ? ($tppCalculatedAnswers[$criterion->id] ?? null)
        : $response?->tpp_answer;
    $tppMetrics = $calculatedScores['tpp'][$criterion->id] ?? [];
    $tppScore = $tppMetrics['score'] ?? (
        $response?->tpp_score !== null ? number_format((float) $response->tpp_score, 2) : null
    );
    $hasTppFeedback = ($tppAnswer !== null && $tppAnswer !== '')
        || $tppScore !== null
        || ($tppMetrics['percent'] ?? null) !== null
        || ($response?->tpp_note !== null && $response?->tpp_note !== '');
@endphp

@if ($hasTppFeedback)
    <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm">
        <p class="font-semibold text-emerald-900">Hasil penilaian TPP</p>
        @if ($tppAnswer !== null && $tppAnswer !== '')
            <p class="mt-1 text-slate-700">Jawaban TPP: <span class="font-medium">{{ $tppAnswer }}</span></p>
        @endif
        @if ($tppScore !== null)
            <p class="mt-1 text-slate-700">Nilai TPP: <span class="font-medium">{{ $tppScore }}</span></p>
        @endif
        @if (($tppMetrics['percent'] ?? null) !== null)
            <p class="mt-1 text-slate-700">Persentase TPP: <span class="font-medium">{{ $tppMetrics['percent'] }}</span></p>
        @endif
        @if ($response?->tpp_note)
            <p class="mt-2 whitespace-pre-line text-slate-700">Catatan TPP: {{ $response->tpp_note }}</p>
        @endif
    </div>
@endif
