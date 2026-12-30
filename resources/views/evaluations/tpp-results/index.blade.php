<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold text-slate-800">Hasil Penilaian</h2>
            <p class="mt-1 text-sm text-slate-500">Daftar periode dan lembar kerja unit yang ditugaskan kepada Anda.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @forelse ($periods as $period)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                    <div>
                        <h3 class="font-semibold text-slate-900">{{ $period['cycle']?->name ?? 'Periode Penilaian' }}</h3>
                        <p class="mt-1 text-sm text-slate-500">Tahun {{ $period['cycle']?->year ?? '—' }} · {{ $period['evaluations']->count() }} lembar kerja</p>
                    </div>
                    <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-800">Periode</span>
                </div>

                <div class="divide-y divide-slate-100">
                    @foreach ($period['evaluations'] as $evaluation)
                        @php
                            $statusLabel = match ($evaluation->status) {
                                \App\Models\Evaluation::STATUS_DRAFT => 'Menunggu pengisian Unit',
                                \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'Menunggu perbaikan Unit',
                                \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => $evaluation->tpp_started_at
                                    ? 'Sedang dinilai TPP'
                                    : 'Menunggu penilaian TPP',
                                \App\Models\Evaluation::STATUS_FINAL => 'Final',
                                default => $evaluation->status,
                            };
                            $statusClass = match ($evaluation->status) {
                                \App\Models\Evaluation::STATUS_DRAFT => 'bg-slate-100 text-slate-700',
                                \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'bg-amber-100 text-amber-900',
                                \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => 'bg-indigo-100 text-indigo-800',
                                \App\Models\Evaluation::STATUS_FINAL => 'bg-emerald-100 text-emerald-800',
                                default => 'bg-slate-100 text-slate-700',
                            };
                            $scores = $summaries[$evaluation->id];
                        @endphp
                        <article class="flex flex-col gap-4 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="font-semibold text-slate-900">{{ $evaluation->unit?->name ?? 'Unit Kerja' }}</h4>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                                </div>
                                <p class="mt-1 text-sm text-slate-500">{{ $evaluation->cycle?->name }} · {{ $evaluation->cycle?->year }}</p>
                                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm text-slate-600">
                                    <span>Nilai mandiri:
                                        {{ $scores['unit']['has_scores'] && $scores['unit']['final_score'] !== null ? number_format((float) $scores['unit']['final_score'], 2) : 'Belum tersedia' }}
                                    </span>
                                    <span>Nilai TPP:
                                        {{ $scores['tpp']['has_scores'] && $scores['tpp']['final_score'] !== null ? number_format((float) $scores['tpp']['final_score'], 2) : 'Belum tersedia' }}
                                    </span>
                                </div>
                            </div>
                            <a href="{{ route('tpp.results.show', $evaluation) }}" class="shrink-0 rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                                Detail hasil
                            </a>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <section class="rounded-xl border border-slate-200 bg-white px-5 py-10 text-center text-sm text-slate-500 shadow-sm">
                Belum ada periode atau lembar kerja yang ditugaskan kepada Anda.
            </section>
        @endforelse
    </div>
</x-app-layout>
