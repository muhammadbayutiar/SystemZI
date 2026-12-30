@php
    $criterion = $node['criterion'];
    $response = $node['response'];
    $answer = $mode === 'unit' ? $response?->unit_answer : $response?->tpp_answer;
    $shouldOpen = ! $node['locked'] && ! $node['complete'] && $node['total'] > 0;
    $readOnly = $readOnly ?? false;
    $unitCalculatedAnswers = $unitCalculatedAnswers ?? [];
    $tppCalculatedAnswers = $tppCalculatedAnswers ?? [];
    $calculatedAnswers = $mode === 'unit' ? $unitCalculatedAnswers : $tppCalculatedAnswers;
    $calculatedScores = $calculatedScores ?? ['unit' => [], 'tpp' => []];
    $unitChangeHistory = $unitChangeHistory ?? collect();
@endphp

@if ($node['is_question'])
    @if ($node['locked'])
        <article class="rounded-lg border border-slate-200 bg-slate-50 p-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <h5 class="whitespace-pre-line text-sm font-semibold leading-6 text-slate-700">{{ $criterion->label }}</h5>
                <span class="rounded-full bg-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-600">Terkunci</span>
            </div>
            @include('evaluations.partials.criterion-score', [
                'criterion' => $criterion,
                'metrics' => $calculatedScores[$mode][$criterion->id] ?? [],
                'assessmentLabel' => $mode === 'unit' ? 'Unit' : 'TPP',
            ])
            @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
            @if ($answer !== null && $answer !== '')
                <p class="mt-2 text-xs text-slate-500">Jawaban tersimpan: <span class="font-semibold text-slate-700">{{ $answer }}</span></p>
            @else
                <p class="mt-2 text-xs text-slate-500">Selesaikan semua butir pada subbagian sebelumnya untuk membuka isian ini.</p>
            @endif
            @if ($mode === 'unit')
                @include('evaluations.partials.tpp-feedback', [
                    'criterion' => $criterion,
                    'response' => $response,
                    'tppCalculatedAnswers' => $tppCalculatedAnswers,
                    'calculatedScores' => $calculatedScores,
                ])
            @else
                @include('evaluations.partials.unit-change-history', [
                    'criterion' => $criterion,
                    'unitChangeHistory' => $unitChangeHistory,
                ])
            @endif
        </article>
    @else
        <article class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
            <div class="max-w-5xl">
                <div class="flex flex-wrap items-start gap-2">
                    <span class="rounded-md bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-600">Baris {{ $criterion->source_row }}</span>
                </div>
                @include('evaluations.partials.criterion-score', [
                    'criterion' => $criterion,
                    'metrics' => $calculatedScores[$mode][$criterion->id] ?? [],
                    'assessmentLabel' => $mode === 'unit' ? 'Unit' : 'TPP',
                ])
                <h5 class="mt-4 whitespace-pre-line text-[15px] font-semibold leading-7 text-slate-900">{{ $criterion->label }}</h5>
                @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
            </div>

            @if ($mode === 'unit')
                <div class="max-w-4xl border-t border-slate-100 pt-5">
                    <h6 class="text-sm font-bold text-slate-800">Isian Unit Kerja</h6>
                    <div class="mt-4 space-y-4">
                        @if ($criterion->answer_type === 'choice' && $criterion->answer_options)
                            <x-choice-options
                                :name="'responses['.$criterion->id.'][answer]'"
                                label="Jawaban Unit *"
                                :options="$criterion->answer_options"
                                :selected="old('responses.'.$criterion->id.'.answer', $answer)"
                                :disabled="$readOnly"
                            />
                        @else
                            <label class="block text-sm font-semibold text-slate-700">Jawaban Unit *
                                @if ($criterion->answer_type === 'text')
                                    <textarea name="responses[{{ $criterion->id }}][answer]" rows="3" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal leading-6">{{ old("responses.{$criterion->id}.answer", $answer) }}</textarea>
                                @else
                                    <input name="responses[{{ $criterion->id }}][answer]" type="number" @if ($criterion->answer_type === 'integer') step="1" min="0" @else step="any" @endif @if ($criterion->answer_min !== null) min="{{ (float) $criterion->answer_min }}" @endif @if ($criterion->answer_max !== null) max="{{ (float) $criterion->answer_max }}" @endif value="{{ old("responses.{$criterion->id}.answer", $answer) }}" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal">
                                @endif
                            </label>
                        @endif
                        <label class="block text-sm font-semibold text-slate-700">Catatan / penjelasan
                            <textarea name="responses[{{ $criterion->id }}][explanation]" rows="4" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal leading-6">{{ old("responses.{$criterion->id}.explanation", $response?->unit_explanation) }}</textarea>
                        </label>
                        <label class="block text-sm font-semibold text-slate-700">Bukti dukung <span class="font-normal text-slate-500">(tautan atau daftar dokumen)</span>
                            <textarea name="responses[{{ $criterion->id }}][evidence]" rows="3" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal leading-6">{{ old("responses.{$criterion->id}.evidence", $response?->unit_evidence) }}</textarea>
                        </label>
                        @include('evaluations.partials.tpp-feedback', [
                            'criterion' => $criterion,
                            'response' => $response,
                            'tppCalculatedAnswers' => $tppCalculatedAnswers,
                            'calculatedScores' => $calculatedScores,
                        ])
                    </div>
                </div>
            @else
                <div class="max-w-5xl space-y-5 border-t border-slate-100 pt-5">
                    <section class="space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-5 sm:p-6">
                        <h6 class="text-xs font-bold uppercase tracking-wide text-slate-500">Isian Unit Kerja</h6>
                        @if ($criterion->unit_answer_is_formula)
                            <p class="text-sm font-medium leading-6 text-slate-800">Hasil otomatis: {{ $unitCalculatedAnswers[$criterion->id] ?? '—' }}</p>
                        @else
                            <p class="text-sm font-medium leading-6 text-slate-800">Jawaban: {{ $response?->unit_answer ?: '—' }}</p>
                        @endif
                        @include('evaluations.partials.criterion-score', [
                            'criterion' => $criterion,
                            'metrics' => $calculatedScores['unit'][$criterion->id] ?? [],
                            'assessmentLabel' => 'Unit',
                        ])
                        @if ($response?->unit_explanation)
                            <div class="border-t border-slate-200 pt-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Catatan / penjelasan Unit</p>
                                <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $response->unit_explanation }}</p>
                            </div>
                        @endif
                        @if ($response?->unit_evidence)
                            <div class="border-t border-slate-200 pt-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Bukti dukung Unit</p>
                                <p class="mt-1 whitespace-pre-line break-words text-sm leading-6 text-emerald-800">{{ $response->unit_evidence }}</p>
                            </div>
                        @endif
                    </section>
                    <div class="space-y-4">
                        <h6 class="text-sm font-bold text-slate-800">Penilaian TPP</h6>
                        @if ($criterion->answer_type === 'choice' && $criterion->answer_options)
                            <x-choice-options
                                :name="'responses['.$criterion->id.'][answer]'"
                                label="Jawaban TPP *"
                                :options="$criterion->answer_options"
                                :selected="old('responses.'.$criterion->id.'.answer', $answer)"
                                :disabled="$readOnly"
                            />
                        @else
                            <label class="block text-sm font-semibold text-slate-700">Jawaban TPP *
                                @if ($criterion->answer_type === 'text')
                                    <textarea name="responses[{{ $criterion->id }}][answer]" rows="3" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal leading-6 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">{{ old("responses.{$criterion->id}.answer", $answer) }}</textarea>
                                @else
                                    <input name="responses[{{ $criterion->id }}][answer]" type="number" @if ($criterion->answer_type === 'integer') step="1" min="0" @else step="any" @endif @if ($criterion->answer_min !== null) min="{{ (float) $criterion->answer_min }}" @endif @if ($criterion->answer_max !== null) max="{{ (float) $criterion->answer_max }}" @endif value="{{ old("responses.{$criterion->id}.answer", $answer) }}" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">
                                @endif
                            </label>
                        @endif
                        <label class="block text-sm font-semibold text-slate-700">Catatan / reviu TPP
                            <textarea name="responses[{{ $criterion->id }}][note]" rows="4" @disabled($readOnly) class="mt-1.5 block w-full border-slate-300 text-sm font-normal leading-6 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">{{ old("responses.{$criterion->id}.note", $response?->tpp_note) }}</textarea>
                        </label>
                    </div>
                    @include('evaluations.partials.unit-change-history', [
                        'criterion' => $criterion,
                        'unitChangeHistory' => $unitChangeHistory,
                    ])
                </div>
            @endif
        </article>
    @endif
@elseif ($node['is_calculated'])
    <article class="rounded-lg border border-indigo-100 bg-indigo-50 p-4">
        <div class="grid gap-4 lg:grid-cols-12">
            <div class="space-y-2 lg:col-span-5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded bg-white/80 px-2 py-1 text-xs font-semibold text-slate-600">Baris {{ $criterion->source_row }}</span>
                    @if ($criterion->weight !== null)
                        <span class="text-xs text-slate-500">Bobot {{ rtrim(rtrim(number_format((float) $criterion->weight, 3), '0'), '.') }}</span>
                    @endif
                </div>
                <p class="whitespace-pre-line text-sm font-semibold leading-6 text-slate-800">{{ $criterion->label }}</p>
                @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
                @if (! isset($calculatedAnswers[$criterion->id]) || $calculatedAnswers[$criterion->id] === null)
                    <p class="text-xs text-slate-600">Lengkapi butir manual terkait pada subbagian ini agar nilai dapat dihitung.</p>
                @endif
                <p class="text-sm text-indigo-900">
                    <span class="mr-2 text-xs font-semibold uppercase tracking-wide text-indigo-700">Hasil otomatis Excel</span>
                    <strong>{{ $calculatedAnswers[$criterion->id] ?? '—' }}</strong>
                </p>
            </div>

            @if ($mode === 'unit')
                <div class="space-y-3 lg:col-span-7">
                    <label class="block text-xs font-semibold text-slate-600">Catatan / keterangan / penjelasan Unit
                        <textarea name="responses[{{ $criterion->id }}][explanation]" rows="3" @disabled($node['locked'] || $readOnly) class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old("responses.{$criterion->id}.explanation", $response?->unit_explanation) }}</textarea>
                    </label>
                    <label class="block text-xs font-semibold text-slate-600">Bukti dukung Unit (tautan atau daftar dokumen)
                        <textarea name="responses[{{ $criterion->id }}][evidence]" rows="2" @disabled($node['locked'] || $readOnly) class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old("responses.{$criterion->id}.evidence", $response?->unit_evidence) }}</textarea>
                    </label>
                    @include('evaluations.partials.tpp-feedback', [
                        'criterion' => $criterion,
                        'response' => $response,
                        'tppCalculatedAnswers' => $tppCalculatedAnswers,
                    ])
                </div>
            @else
                <div class="space-y-3 lg:col-span-7">
                    <div class="rounded-lg border border-indigo-100 bg-white/80 p-3 text-sm">
                        @if ($criterion->unit_answer_is_formula)
                            <p class="font-semibold text-slate-600">Hasil otomatis Unit: <span class="font-normal text-slate-800">{{ $unitCalculatedAnswers[$criterion->id] ?? '—' }}</span></p>
                        @else
                            <p class="font-semibold text-slate-600">Jawaban Unit: <span class="font-normal text-slate-800">{{ $response?->unit_answer ?: '—' }}</span></p>
                        @endif
                        @include('evaluations.partials.criterion-score', [
                            'criterion' => $criterion,
                            'metrics' => $calculatedScores['unit'][$criterion->id] ?? [],
                            'assessmentLabel' => 'Unit',
                        ])
                        @if ($response?->unit_explanation)
                            <p class="mt-2 whitespace-pre-line text-slate-600">{{ $response->unit_explanation }}</p>
                        @endif
                        @if ($response?->unit_evidence)
                            <p class="mt-2 whitespace-pre-line text-xs text-indigo-700">{{ $response->unit_evidence }}</p>
                        @endif
                    </div>
                    <label class="block text-xs font-semibold text-slate-600">Catatan / reviu TPP
                        <textarea name="responses[{{ $criterion->id }}][note]" rows="3" @disabled($node['locked'] || $readOnly) class="mt-1 block w-full rounded-md border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500">{{ old("responses.{$criterion->id}.note", $response?->tpp_note) }}</textarea>
                    </label>
                    @include('evaluations.partials.unit-change-history', [
                        'criterion' => $criterion,
                        'unitChangeHistory' => $unitChangeHistory,
                    ])
                </div>
            @endif
        </div>
    </article>
@elseif (count($node['children']) > 0)
    <details class="rounded-lg border border-slate-200 bg-white" @if ($shouldOpen || $criterion->guideline || $criterion->answer_definition) open @endif>
        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50">
            <span class="whitespace-pre-line text-sm font-semibold text-slate-800">{{ $criterion->label }}</span>
            @include('evaluations.partials.criterion-score', [
                'criterion' => $criterion,
                'metrics' => $calculatedScores[$mode][$criterion->id] ?? [],
                'assessmentLabel' => $mode === 'unit' ? 'Unit' : 'TPP',
            ])
            @if ($node['locked'])
                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500">Terkunci</span>
            @elseif ($node['total'] > 0)
                <span class="rounded-full {{ $node['complete'] ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800' }} px-2.5 py-1 text-xs font-semibold">
                    {{ $node['complete'] ? 'Selesai' : $node['completed'].' / '.$node['total'].' terisi' }}
                </span>
            @endif
        </summary>
        <div class="space-y-3 border-t border-slate-100 p-3 sm:p-4">
            @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
            @foreach ($node['children'] as $child)
                @include('evaluations.partials.criterion-node', [
                    'node' => $child,
                    'mode' => $mode,
                    'depth' => $depth + 1,
                    'readOnly' => $readOnly,
                    'tppCalculatedAnswers' => $tppCalculatedAnswers,
                    'calculatedScores' => $calculatedScores,
                    'unitChangeHistory' => $unitChangeHistory,
                ])
            @endforeach
        </div>
    </details>
@else
    <div class="rounded-lg bg-slate-50 px-4 py-3">
        @include('evaluations.partials.criterion-score', [
            'criterion' => $criterion,
            'metrics' => $calculatedScores[$mode][$criterion->id] ?? [],
            'assessmentLabel' => $mode === 'unit' ? 'Unit' : 'TPP',
        ])
        <p class="text-sm font-medium text-slate-700">{{ $criterion->label }}</p>
        @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
    </div>
@endif
