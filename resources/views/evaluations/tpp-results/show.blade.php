<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('tpp.results.index') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Hasil Penilaian</a>
            <h2 class="mt-2 text-xl font-semibold text-slate-800">{{ $evaluation->unit->name }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $evaluation->cycle->name }} · {{ $evaluation->cycle->year }}</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
            Halaman ini hanya untuk melihat hasil. Jawaban Unit dan penilaian TPP ditampilkan dalam mode baca saja.
        </div>

        <section class="grid gap-6 xl:grid-cols-2">
            @include('dashboard.partials.score-summary-table', [
                'summary' => $unitSummary,
                'sheetLayout' => $sheetLayout,
                'assessmentTitle' => 'Penilaian Mandiri Unit Kerja',
                'emptyMessage' => 'Nilai penilaian mandiri belum tersedia.',
                'showTableWhenEmpty' => true,
            ])
            @include('dashboard.partials.score-summary-table', [
                'summary' => $tppSummary,
                'sheetLayout' => $sheetLayout,
                'assessmentTitle' => 'Penilaian TPP',
                'emptyMessage' => 'Nilai penilaian TPP belum tersedia.',
                'showTableWhenEmpty' => true,
            ])
        </section>

        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div>
                <h3 class="text-lg font-semibold text-slate-800">Rincian jawaban dan penilaian</h3>
                <p class="mt-1 text-sm text-slate-500">Setiap butir menampilkan isian Unit, jawaban TPP, dan catatan penilai.</p>
            </div>

            @forelse ($worksheet['steps'] as $step)
                <details class="rounded-lg border border-slate-200 bg-white" @if ($step['complete']) open @endif>
                    <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-800">
                        {{ implode(' · ', $step['breadcrumb']) ?: $step['title'] }}
                        <span class="ml-2 font-normal text-slate-500">{{ $step['completed'] }} / {{ $step['total'] }} terisi</span>
                    </summary>
                    <div class="space-y-3 border-t border-slate-100 p-3 sm:p-4">
                        @foreach ($step['guidance'] as $criterion)
                            @include('evaluations.partials.rubric-level-summary', [
                                'criterion' => $criterion,
                                'metrics' => $calculatedScores['tpp'][$criterion->id] ?? [],
                                'assessmentLabel' => 'TPP',
                            ])
                        @endforeach
                        @foreach ($step['guidance'] as $criterion)
                            @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
                        @endforeach
                        @foreach ($step['nodes'] as $node)
                            @include('evaluations.partials.criterion-node', [
                                'node' => $node,
                                'mode' => 'tpp',
                                'depth' => 0,
                                'readOnly' => true,
                                'calculatedScores' => $calculatedScores,
                                'unitCalculatedAnswers' => $unitCalculatedAnswers,
                                'tppCalculatedAnswers' => $tppCalculatedAnswers,
                                'unitChangeHistory' => $unitChangeHistory,
                            ])
                        @endforeach
                    </div>
                </details>
            @empty
                <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-500">Belum ada butir penilaian pada periode ini.</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
