<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Dashboard TPP</p>
            <h2 class="mt-1 text-xl font-semibold text-slate-900">Ringkasan penilaian unit kerja</h2>
            <p class="mt-1 text-sm text-slate-500">Pantau penugasan, periode, dan progres penilaian TPP untuk seluruh unit.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        @php
            $waitingUnitCount = $evaluations->whereIn('status', [
                \App\Models\Evaluation::STATUS_DRAFT,
                \App\Models\Evaluation::STATUS_REVISION_REQUIRED,
            ])->count();
            $inTppCount = $evaluations->where('status', \App\Models\Evaluation::STATUS_UNIT_SUBMITTED)->count();
            $statusSegments = [
                ['label' => 'Menunggu Unit', 'value' => $waitingUnitCount, 'color' => '#94a3b8'],
                ['label' => 'Tahap TPP', 'value' => $inTppCount, 'color' => '#2b6b8e'],
                ['label' => 'Final', 'value' => $finalEvaluations, 'color' => '#16b674'],
            ];
            $finalPercent = $totalEvaluations === 0 ? 0 : $finalEvaluations / $totalEvaluations * 100;
            $chartItems = $evaluations->map(function ($evaluation) use ($worksheetProgresses): array {
                $progress = $worksheetProgresses[$evaluation->id];

                return [
                    'label' => ($evaluation->unit?->name ?? 'Unit kerja').' · '.($evaluation->cycle?->year ?? '—'),
                    'value' => $progress['percent'],
                    'detail' => ($evaluation->cycle?->name ?? 'Periode').' · '.$progress['completed'].' / '.$progress['total'].' butir',
                    'href' => route('tpp.evaluations.dashboard', $evaluation),
                ];
            })->all();
        @endphp

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan penilaian">
            <x-dashboard-metric-card
                title="Unit kerja dinilai"
                :value="$totalEvaluations"
                chart-type="distribution"
                detail="Sebaran status seluruh penugasan"
                :segments="$statusSegments"
            />
            <x-dashboard-metric-card
                title="Penilaian final"
                :value="$finalEvaluations"
                chart-type="ring"
                :percent="$finalPercent"
                :detail="$finalEvaluations.' dari '.$totalEvaluations.' penugasan'"
            />
            <x-dashboard-metric-card
                title="Total butir dinilai"
                :value="$totalCompleted.' / '.$totalItems"
                chart-type="bar"
                :percent="$overallProgress"
                detail="Butir penilaian TPP yang sudah terisi"
            />
            <x-dashboard-metric-card
                title="Progres penilaian TPP"
                :value="number_format($overallProgress, 1).' %'"
                chart-type="ring"
                :percent="$overallProgress"
                :detail="$totalCompleted.' dari '.$totalItems.' butir'"
            />
        </section>

        <x-dashboard-progress-chart
            title="Progres penilaian per unit kerja"
            description="Pilih batang grafik untuk membuka ringkasan penilaian pada periode tersebut."
            :items="$chartItems"
        />

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Daftar unit kerja yang dinilai</h3>
                    <p class="mt-1 text-sm text-slate-500">Progres TPP dan tahun periode ditampilkan untuk setiap penugasan.</p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700">{{ $totalEvaluations }} penugasan · {{ $periodYears }} periode</span>
            </div>

            <div class="divide-y divide-slate-200">
                @forelse ($evaluations as $evaluation)
                    @php
                        $progress = $worksheetProgresses[$evaluation->id];
                        $isFinal = $evaluation->status === \App\Models\Evaluation::STATUS_FINAL;
                        $canAssess = $evaluation->status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED;
                        $statusLabel = match ($evaluation->status) {
                            \App\Models\Evaluation::STATUS_DRAFT => 'Menunggu pengisian Unit',
                            \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'Menunggu perbaikan Unit',
                            \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => $evaluation->tpp_started_at ? 'Sedang dinilai' : 'Siap dinilai',
                            \App\Models\Evaluation::STATUS_FINAL => 'Final',
                            default => $evaluation->status,
                        };
                        $statusClass = match ($evaluation->status) {
                            \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'bg-amber-100 text-amber-900',
                            \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => 'bg-sky-100 text-sky-800',
                            \App\Models\Evaluation::STATUS_FINAL => 'bg-emerald-100 text-emerald-800',
                            default => 'bg-slate-100 text-slate-700',
                        };
                    @endphp

                    <article class="px-5 py-5 transition-colors hover:bg-slate-50/50 sm:px-6 lg:py-6">
                        <div class="grid gap-5 lg:grid-cols-[minmax(0,0.9fr)_minmax(380px,1.1fr)] lg:items-center lg:gap-8">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-base font-semibold text-slate-900">{{ $evaluation->unit?->name ?? 'Unit kerja' }}</h4>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                                </div>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ $evaluation->cycle?->name ?? 'Periode penilaian' }} · Tahun {{ $evaluation->cycle?->year ?? '—' }}
                                </p>

                                @if ($evaluation->status === \App\Models\Evaluation::STATUS_REVISION_REQUIRED && $evaluation->revision_note)
                                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                        <strong>Catatan perbaikan:</strong> {{ $evaluation->revision_note }}
                                    </p>
                                @endif
                            </div>

                            <div class="border-t border-slate-100 pt-4 lg:border-t-0 lg:pt-0">
                                @if ($progress['total'] > 0)
                                    <div>
                                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-slate-600">Progres penilaian TPP</span>
                                            <span class="font-semibold tabular-nums text-slate-700">{{ $progress['completed'] }} / {{ $progress['total'] }} butir <span class="px-1 text-slate-300">·</span> {{ number_format($progress['percent'], 1) }}%</span>
                                        </div>
                                        <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full {{ $progress['is_complete'] ? 'bg-emerald-500' : 'bg-asin-green' }} transition-[width] duration-500" style="width: {{ min(100, max(0, $progress['percent'])) }}%"></div>
                                        </div>
                                    </div>
                                @else
                                    <p class="text-xs text-amber-700">Progres belum tersedia karena rubrik periode ini belum memiliki butir penilaian.</p>
                                @endif

                                <div class="mt-4 flex flex-wrap items-center gap-2 lg:justify-end">
                                    @if ($canAssess)
                                        <a href="{{ route('evaluations.tpp', $evaluation) }}" class="rounded-lg bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-800 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                                            Lanjutkan pengerjaan
                                        </a>
                                        @if ($progress['total'] > 0 && $progress['completed'] === $progress['total'])
                                            <form method="POST" action="{{ route('evaluations.tpp.submit', $evaluation) }}" onsubmit="return confirm('Finalisasi penilaian TPP? Setelah final, lembar kerja menjadi hanya baca sampai dibuka kembali.')">
                                                @csrf
                                                <button type="submit" class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100 focus:outline-none focus:ring-2 focus:ring-emerald-300">
                                                    Finalisasi penilaian
                                                </button>
                                            </form>
                                        @endif
                                    @else
                                        <span class="rounded-lg bg-slate-50 px-3 py-2.5 text-xs font-medium text-slate-500">
                                            {{ $isFinal ? 'Penilaian selesai' : 'Menunggu Unit' }}
                                        </span>
                                    @endif
                                    <a href="{{ route('tpp.evaluations.dashboard', $evaluation) }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100 focus:outline-none focus:ring-2 focus:ring-emerald-300">
                                        Lihat detail
                                    </a>
                                </div>
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="px-5 py-12 text-center text-sm text-slate-500">Belum ada unit kerja yang ditugaskan kepada Anda.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
