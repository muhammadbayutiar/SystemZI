<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">Dashboard Unit Kerja</p>
            <h2 class="mt-1 text-xl font-semibold text-slate-900">Ringkasan lembar kerja</h2>
            <p class="mt-1 text-sm text-slate-500">Pantau progres dan hasil seluruh periode penilaian Unit Kerja Anda.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">Lembar kerja belum dapat dikirim:</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $inProgressCount = $evaluations->whereIn('status', [
                \App\Models\Evaluation::STATUS_DRAFT,
                \App\Models\Evaluation::STATUS_REVISION_REQUIRED,
            ])->count();
            $submittedCount = $evaluations->where('status', \App\Models\Evaluation::STATUS_UNIT_SUBMITTED)->count();
            $statusSegments = [
                ['label' => 'Dikerjakan', 'value' => $inProgressCount, 'color' => '#2b6b8e'],
                ['label' => 'Menunggu TPP', 'value' => $submittedCount, 'color' => '#94a3b8'],
                ['label' => 'Final', 'value' => $finalEvaluations, 'color' => '#16b674'],
            ];
            $finalPercent = $totalEvaluations === 0 ? 0 : $finalEvaluations / $totalEvaluations * 100;
            $chartItems = $evaluations->map(function ($evaluation) use ($worksheetProgresses): array {
                $progress = $worksheetProgresses[$evaluation->id];

                return [
                    'label' => ($evaluation->cycle?->name ?? 'Periode').' · '.($evaluation->cycle?->year ?? '—'),
                    'value' => $progress['percent'],
                    'detail' => $progress['completed'].' / '.$progress['total'].' butir terisi',
                    'href' => route('unit.worksheets.dashboard', $evaluation),
                ];
            })->all();
        @endphp

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan progres">
            <x-dashboard-metric-card
                title="Jumlah lembar kerja"
                :value="$totalEvaluations"
                chart-type="distribution"
                detail="Sebaran status seluruh periode"
                :segments="$statusSegments"
            />
            <x-dashboard-metric-card
                title="Lembar selesai dinilai"
                :value="$finalEvaluations"
                chart-type="ring"
                :percent="$finalPercent"
                :detail="$finalEvaluations.' dari '.$totalEvaluations.' lembar'"
            />
            <x-dashboard-metric-card
                title="Total butir terisi"
                :value="$totalCompleted.' / '.$totalItems"
                chart-type="bar"
                :percent="$overallProgress"
                detail="Butir Unit Kerja yang telah diisi"
            />
            <x-dashboard-metric-card
                title="Progres keseluruhan"
                :value="number_format($overallProgress, 1).' %'"
                chart-type="ring"
                :percent="$overallProgress"
                :detail="$totalCompleted.' dari '.$totalItems.' butir'"
            />
        </section>

        <x-dashboard-progress-chart
            title="Progres per periode"
            description="Pilih batang grafik untuk membuka ringkasan hasil dan nilai pada periode tersebut."
            :items="$chartItems"
        />

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h3 class="font-semibold text-slate-900">Daftar lembar kerja</h3>
                    <p class="mt-1 text-sm text-slate-500">Setiap periode memiliki progres dan hasil tersendiri.</p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700">{{ $totalEvaluations }} lembar</span>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse ($evaluations as $evaluation)
                    @php
                        $progress = $worksheetProgresses[$evaluation->id];
                        $isFinal = $evaluation->status === \App\Models\Evaluation::STATUS_FINAL;
                        $autoSubmittedWithoutProgress = $evaluation->status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED
                            && $evaluation->tpp_started_at === null
                            && $progress['total'] > 0
                            && $progress['completed'] === 0;
                        $statusLabel = $autoSubmittedWithoutProgress
                            ? 'Terkirim otomatis · 0% terisi'
                            : match ($evaluation->status) {
                                \App\Models\Evaluation::STATUS_DRAFT => $progress['is_complete'] ? 'Siap dikirim ke TPP' : 'Dalam pengerjaan',
                                \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'Perlu perbaikan dari TPP',
                                \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => $evaluation->tpp_started_at ? 'Sedang dinilai TPP' : 'Menunggu penilaian TPP',
                                \App\Models\Evaluation::STATUS_FINAL => 'Final',
                                default => $evaluation->status,
                            };
                        $statusClass = $autoSubmittedWithoutProgress
                            ? 'bg-amber-100 text-amber-900'
                            : match ($evaluation->status) {
                                \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'bg-amber-100 text-amber-900',
                                \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => 'bg-sky-100 text-sky-800',
                                \App\Models\Evaluation::STATUS_FINAL => 'bg-emerald-100 text-emerald-800',
                                default => 'bg-slate-100 text-slate-700',
                            };
                        $canContinue = in_array($evaluation->status, [
                            \App\Models\Evaluation::STATUS_DRAFT,
                            \App\Models\Evaluation::STATUS_REVISION_REQUIRED,
                        ], true);
                        $canSubmit = $canContinue && $progress['is_complete'];
                    @endphp

                    <article class="px-5 py-5 transition-colors hover:bg-slate-50/50 sm:px-6 lg:py-6">
                        <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-base font-semibold text-slate-900">{{ $evaluation->cycle?->name ?? 'Lembar kerja evaluasi' }}</h4>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                                </div>
                                <p class="mt-1 text-sm text-slate-500">
                                    Tahun {{ $evaluation->cycle?->year ?? '—' }}
                                    <span class="mx-1 text-slate-300">·</span>
                                    Penilai TPP: {{ $evaluation->evaluator?->name ?? 'Belum ditugaskan' }}
                                </p>

                                @if ($progress['total'] > 0)
                                    <div class="mt-4 w-full">
                                        <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-slate-600">Progres pengisian Unit Kerja</span>
                                            <span class="font-medium text-slate-600">{{ $progress['completed'] }} / {{ $progress['total'] }} butir · {{ number_format($progress['percent'], 1) }}%</span>
                                        </div>
                                        <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full {{ $progress['is_complete'] ? 'bg-emerald-500' : 'bg-asin-green' }}" style="width: {{ min(100, max(0, $progress['percent'])) }}%"></div>
                                        </div>
                                    </div>
                                @else
                                    <p class="mt-3 text-xs text-amber-700">Progres belum tersedia karena rubrik periode ini belum memiliki butir isian.</p>
                                @endif

                                @if ($autoSubmittedWithoutProgress)
                                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-900">
                                        Batas Unit telah berakhir saat progres masih 0%; sistem mengirim lembar ini ke TPP secara otomatis.
                                        @if ($evaluation->dashboard_unit_deadline_at)
                                            Batas: {{ $evaluation->dashboard_unit_deadline_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB.
                                        @endif
                                    </p>
                                @endif
                                @if ($evaluation->status === \App\Models\Evaluation::STATUS_REVISION_REQUIRED && $evaluation->revision_note)
                                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                        <strong>Catatan TPP:</strong> {{ $evaluation->revision_note }}
                                    </p>
                                @endif
                                @if ($isFinal)
                                    <p class="mt-3 text-sm font-semibold text-slate-700">
                                        Nilai akhir TPP:
                                        {{ isset($evaluation->tpp_summary['final_score']) ? number_format((float) $evaluation->tpp_summary['final_score'], 2) : 'Belum tersedia' }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2 lg:w-[18.5rem] lg:justify-end">
                                @if ($canContinue)
                                    <a href="{{ route('evaluations.unit', $evaluation) }}" class="rounded-lg bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-800">
                                        Lanjutkan pengerjaan
                                    </a>
                                @elseif ($evaluation->status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED)
                                    <a href="{{ route('evaluations.unit', $evaluation) }}" class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                        Lihat lembar kerja
                                    </a>
                                @endif
                                <a href="{{ route('unit.worksheets.dashboard', $evaluation) }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">
                                    Lihat detail
                                </a>
                                @if ($isFinal)
                                    <a href="{{ route('evaluations.export', $evaluation) }}" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-white px-4 py-2.5 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50" aria-label="Unduh hasil {{ $evaluation->cycle?->name }} dalam Excel">
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M10 2.75a.75.75 0 0 1 .75.75v7.69l2.22-2.22a.75.75 0 1 1 1.06 1.06l-3.5 3.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.22 2.22V3.5a.75.75 0 0 1 .75-.75ZM3.5 13.25a.75.75 0 0 1 .75.75v1.5c0 .14.11.25.25.25h11c.14 0 .25-.11.25-.25V14a.75.75 0 0 1 1.5 0v1.5A1.75 1.75 0 0 1 15.5 17.25h-11A1.75 1.75 0 0 1 2.75 15.5V14a.75.75 0 0 1 .75-.75Z" clip-rule="evenodd" />
                                        </svg>
                                        Unduh Excel
                                    </a>
                                @endif
                                @if ($canSubmit)
                                    <form method="POST" action="{{ route('evaluations.unit.submit', $evaluation) }}" onsubmit="return confirm('Kirim lembar kerja yang sudah tersimpan kepada TPP? Setelah dikirim, TPP akan mulai melakukan penilaian.')">
                                        @csrf
                                        <button type="submit" class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                            {{ $evaluation->status === \App\Models\Evaluation::STATUS_REVISION_REQUIRED ? 'Kirim ulang ke TPP' : 'Kirim ke TPP' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="px-5 py-12 text-center text-sm text-slate-500">
                        Belum ada lembar kerja untuk Unit Kerja Anda. Hubungi admin sistem untuk pengaturan periode penilaian.
                    </p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
