<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold text-slate-800">Penilaian Unit Kerja</h2>
            <p class="mt-1 text-sm text-slate-500">Daftar unit kerja yang ditugaskan kepada Anda untuk dinilai.</p>
        </div>
    </x-slot>

    @php
        $evaluationCount = $unitGroups->reduce(
            fn ($total, $group) => $total + $group['evaluations']->count(),
            0,
        );
    @endphp

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="font-semibold text-slate-800">Daftar unit kerja yang dinilai</h3>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <p class="text-sm text-slate-500">Progres pengisian dan status penilaian setiap periode.</p>
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                        {{ $unitGroups->count() }} unit <span class="px-0.5 text-slate-300">·</span> {{ $evaluationCount }} lembar
                    </span>
                </div>
            </div>

            @forelse ($unitGroups as $group)
                <div class="border-b border-slate-200 last:border-b-0">
                    <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50/70 px-5 py-3 sm:px-6">
                        <h4 class="text-sm font-bold text-slate-800">{{ $group['unit']?->name ?? 'Unit Kerja' }}</h4>
                        <span class="text-xs font-medium text-slate-500">
                            {{ $group['evaluations']->count() }} lembar penilaian
                        </span>
                    </div>

                    <div class="divide-y divide-slate-200">
                        @foreach ($group['evaluations'] as $evaluation)
                            @php
                                $progress = $worksheetProgresses[$evaluation->id] ?? [
                                    'completed' => 0,
                                    'total' => 0,
                                    'percent' => 0,
                                ];
                                $statusLabel = match ($evaluation->status) {
                                    \App\Models\Evaluation::STATUS_DRAFT => 'Menunggu pengisian Unit',
                                    \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'Menunggu perbaikan Unit',
                                    \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => $evaluation->tpp_started_at
                                        ? 'Sedang dinilai'
                                        : 'Siap dinilai',
                                    \App\Models\Evaluation::STATUS_FINAL => 'Final',
                                    default => $evaluation->status,
                                };
                                $statusDetail = match ($evaluation->status) {
                                    \App\Models\Evaluation::STATUS_DRAFT => 'Menunggu Unit mengirim isian.',
                                    \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'Menunggu Unit mengirim ulang perbaikan.',
                                    \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => $evaluation->tpp_started_at
                                        ? 'Penilaian sedang berlangsung.'
                                        : 'Siap untuk mulai dinilai.',
                                    \App\Models\Evaluation::STATUS_FINAL => 'Penilaian telah difinalisasi.',
                                    default => '',
                                };
                                $statusClass = match ($evaluation->status) {
                                    \App\Models\Evaluation::STATUS_DRAFT => 'bg-slate-100 text-slate-700',
                                    \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'bg-amber-100 text-amber-900',
                                    \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => 'bg-indigo-100 text-indigo-800',
                                    \App\Models\Evaluation::STATUS_FINAL => 'bg-emerald-100 text-emerald-800',
                                    default => 'bg-slate-100 text-slate-700',
                                };
                                $isFinal = $evaluation->status === \App\Models\Evaluation::STATUS_FINAL;
                                $canAssess = $evaluation->status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED;
                            @endphp

                            <article class="px-5 py-5 transition-colors hover:bg-slate-50/50 sm:px-6 lg:py-6">
                                <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(340px,0.9fr)] lg:items-center lg:gap-8">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h5 class="text-base font-semibold text-slate-900">
                                                {{ $evaluation->cycle?->name ?? 'Lembar Kerja Evaluasi' }}
                                            </h5>
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-sm text-slate-600">
                                            Tahun {{ $evaluation->cycle?->year ?? '—' }}
                                            @if ($statusDetail !== '')
                                                <span class="mx-1 text-slate-300">·</span>{{ $statusDetail }}
                                            @endif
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
                                                    <span class="font-semibold text-slate-600">
                                                        {{ in_array($evaluation->status, [\App\Models\Evaluation::STATUS_DRAFT, \App\Models\Evaluation::STATUS_REVISION_REQUIRED], true) ? 'Progres pengisian Unit' : 'Progres penilaian TPP' }}
                                                    </span>
                                                    <span class="font-semibold tabular-nums text-slate-700">
                                                        {{ $progress['completed'] }} / {{ $progress['total'] }} butir <span class="px-1 text-slate-300">·</span> {{ number_format($progress['percent'], 1) }}%
                                                    </span>
                                                </div>
                                                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                                    <div class="h-full rounded-full {{ $isFinal ? 'bg-emerald-600' : 'bg-indigo-600' }} transition-[width] duration-500" style="width: {{ min(100, max(0, $progress['percent'])) }}%"></div>
                                                </div>
                                            </div>
                                        @else
                                            <p class="text-xs text-amber-700">Progres belum tersedia karena rubrik periode ini belum memiliki butir penilaian.</p>
                                        @endif

                                        <div class="mt-4 flex flex-wrap items-center gap-2 lg:justify-end">
                                            @if ($canAssess || $isFinal)
                                                <a
                                                    href="{{ route('evaluations.tpp', $evaluation) }}"
                                                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-offset-2 {{ $isFinal ? 'border border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 focus:ring-emerald-300' : 'bg-indigo-700 text-white hover:bg-indigo-800 focus:ring-indigo-300' }}"
                                                >
                                                    {{ $isFinal ? 'Preview hasil final' : 'Lihat lembar penilaian' }}
                                                </a>
                                            @else
                                                <span class="inline-flex items-center rounded-lg bg-slate-50 px-4 py-2 text-sm font-medium text-slate-500">
                                                    {{ $evaluation->status === \App\Models\Evaluation::STATUS_REVISION_REQUIRED ? 'Menunggu Unit mengirim ulang' : 'Menunggu Unit mengirim isian' }}
                                                </span>
                                            @endif
                                            @if ($isFinal)
                                                <a
                                                    href="{{ route('evaluations.export', $evaluation) }}"
                                                    aria-label="Unduh hasil {{ $group['unit']?->name ?? 'Unit Kerja' }} dalam Excel"
                                                    class="inline-flex items-center justify-center gap-2 rounded-lg border border-emerald-200 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-300 focus:ring-offset-2"
                                                >
                                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M10 2.75a.75.75 0 0 1 .75.75v7.69l2.22-2.22a.75.75 0 1 1 1.06 1.06l-3.5 3.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.22 2.22V3.5a.75.75 0 0 1 .75-.75ZM3.5 13.25a.75.75 0 0 1 .75.75v1.5c0 .14.11.25.25.25h11c.14 0 .25-.11.25-.25V14a.75.75 0 0 1 1.5 0v1.5a1.75 1.75 0 0 1-1.75 1.75h-11a1.75 1.75 0 0 1-1.75-1.75V14a.75.75 0 0 1 .75-.75Z" clip-rule="evenodd" />
                                                    </svg>
                                                    Unduh Excel
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="px-5 py-10 text-center text-sm text-slate-500">
                    Belum ada unit kerja yang ditugaskan kepada Anda.
                </p>
            @endforelse
        </section>
    </div>
</x-app-layout>
