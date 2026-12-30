@forelse ($evaluations as $evaluation)
    @php
        $progress = $worksheetProgresses[$evaluation->id] ?? ['completed' => 0, 'total' => 0, 'percent' => 0];
        $isUnit = $mode === 'unit';
        $statusLabels = [
            'draft' => 'Draf unit',
            'unit_submitted' => $evaluation->tpp_started_at ? 'Sedang dinilai TPP' : 'Menunggu penilaian TPP',
            'revision_required' => $isUnit ? 'Perlu perbaikan unit' : 'Menunggu pengiriman ulang Unit',
            'final' => 'Final',
        ];
    @endphp

    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
                @if ($isUnit)
                    <h3 class="font-semibold uppercase text-slate-800">
                        {{ $evaluation->worksheet_title }}
                    </h3>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $evaluation->unit?->name ?? 'Unit kerja' }} · {{ $cycle?->year }}
                        @if ($sheetLayout['evaluation_type'] !== '')
                            · {{ $sheetLayout['evaluation_type'] }}
                        @endif
                    </p>
                @else
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Unit kerja yang dinilai</p>
                    <h3 class="mt-1 text-lg font-semibold text-slate-900">
                        {{ $evaluation->unit?->name ?? 'Unit kerja' }}
                    </h3>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $evaluation->worksheet_title }} · {{ $cycle?->year }}
                        @if ($sheetLayout['evaluation_type'] !== '')
                            · {{ $sheetLayout['evaluation_type'] }}
                        @endif
                    </p>
                @endif
            </div>
            <div class="flex items-center gap-3">
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700">
                    {{ $statusLabels[$evaluation->status] ?? $evaluation->status }}
                </span>
                @if ($isUnit && in_array($evaluation->status, ['draft', 'revision_required', 'unit_submitted'], true))
                    <a href="{{ route('evaluations.unit', $evaluation) }}" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                        {{ $evaluation->status === 'unit_submitted' ? 'Lihat lembar kerja' : 'Lanjutkan pengisian' }}
                    </a>
                @elseif ($isUnit && $evaluation->status === 'final')
                    <a href="{{ route('evaluations.unit', $evaluation) }}" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                        Lihat hasil dan catatan TPP
                    </a>
                @elseif (! $isUnit && $evaluation->status === 'unit_submitted')
                    <a href="{{ route('evaluations.tpp', $evaluation) }}" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                        Lanjutkan penilaian
                    </a>
                    @if ($progress['total'] > 0 && $progress['completed'] === $progress['total'])
                        <form method="POST" action="{{ route('evaluations.tpp.submit', $evaluation) }}" onsubmit="return confirm('Finalisasi penilaian TPP? Setelah final, lembar kerja menjadi hanya baca sampai dibuka kembali.')">
                            @csrf
                            <button type="submit" class="rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">
                                Finalisasi penilaian
                            </button>
                        </form>
                    @endif
                @elseif ($evaluation->status === 'final')
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('evaluations.export', $evaluation) }}" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                            Unduh Excel
                        </a>
                    </div>
                @endif
            </div>
            @if ($evaluation->revision_note)
                <p class="mt-2 text-sm text-amber-800">{{ $evaluation->revision_note }}</p>
            @endif
        </div>

        <div class="border-b border-slate-100 bg-indigo-50/60 px-5 py-4">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                <span class="font-semibold text-slate-800">
                    {{ $isUnit
                        ? 'Progres pengisian unit kerja'
                        : ($evaluation->status === 'revision_required'
                            ? 'Progres perbaikan unit kerja'
                            : 'Progres penilaian TPP') }}
                </span>
                <span class="font-semibold text-indigo-800">
                    {{ $progress['completed'] }} / {{ $progress['total'] }} butir · {{ number_format($progress['percent'], 1) }}%
                </span>
            </div>
            <div class="h-2.5 overflow-hidden rounded-full bg-white">
                <div class="h-full rounded-full bg-indigo-600 transition-all" style="width: {{ min(100, max(0, $progress['percent'])) }}%"></div>
            </div>
        </div>

        @if ($sheetLayout)
            <div class="space-y-5 p-5">
                @if ($isUnit)
                    @include('dashboard.partials.score-summary-table', [
                        'summary' => $unitSummaries[$evaluation->id],
                        'assessmentTitle' => 'Penilaian Mandiri Unit Kerja',
                        'emptyMessage' => 'Nilai penilaian mandiri akan tersedia setelah lembar kerja Unit lengkap.',
                        'showTableWhenEmpty' => true,
                    ])
                @endif

                @include('dashboard.partials.score-summary-table', [
                    'summary' => $tppSummaries[$evaluation->id],
                    'assessmentTitle' => 'Penilaian TPP',
                    'emptyMessage' => $evaluation->tpp_started_at
                        ? 'TPP sedang menilai. Ringkasan nilai akan tampil setelah lembar kerja TPP lengkap.'
                        : 'TPP belum mulai menilai. Nilai akan tampil setelah penilaian TPP dimulai dan lembar kerjanya lengkap.',
                ])

                @unless ($isUnit)
                    <details class="rounded-lg border border-slate-200 bg-white">
                        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-indigo-700 hover:text-indigo-900">
                            Tampilkan penilaian mandiri unit kerja
                        </summary>
                        <div class="border-t border-slate-100 p-4">
                            @include('dashboard.partials.score-summary-table', [
                                'summary' => $unitSummaries[$evaluation->id],
                                'assessmentTitle' => 'Penilaian Mandiri Unit Kerja',
                                'emptyMessage' => 'Nilai penilaian mandiri akan tersedia setelah lembar kerja Unit lengkap.',
                                'showTableWhenEmpty' => true,
                            ])
                        </div>
                    </details>
                @endunless
            </div>
        @endif
    </section>
@empty
    <section class="rounded-xl border border-slate-200 bg-white px-5 py-10 text-center text-sm text-slate-500 shadow-sm">
        Belum ada penilaian untuk akun/periode ini. Hubungi admin sistem untuk pengaturan periode dan penugasan.
    </section>
@endforelse
