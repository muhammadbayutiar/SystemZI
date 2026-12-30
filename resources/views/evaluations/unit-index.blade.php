<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold text-slate-800">Lembar Kerja</h2>
            <p class="mt-1 text-sm text-slate-500">Daftar pengisian, penilaian, dan tindak lanjut Unit Kerja.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">Permintaan revisi belum dapat dikirim:</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section id="unit-worksheets" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b border-slate-100 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h3 class="font-semibold text-slate-800">Daftar Lembar Kerja</h3>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <p class="text-sm text-slate-500">Progres pengisian dan status penilaian setiap periode.</p>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ $evaluations->count() }} lembar</span>
                    </div>
                </div>
                <form method="GET" action="{{ route('unit.worksheets.index') }}#unit-worksheets" class="grid gap-3 sm:grid-cols-2 lg:min-w-[560px] lg:grid-cols-[minmax(145px,1fr)_minmax(160px,1fr)_auto]">
                    <label class="text-xs font-semibold text-slate-600">
                        Tahun periode
                        <select name="year" class="mt-1 block h-10 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                            <option value="">Semua tahun</option>
                            @foreach ($years as $year)
                                <option value="{{ $year }}" @selected((string) $filters['year'] === (string) $year)>{{ $year }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-semibold text-slate-600">
                        Status
                        <select name="status" class="mt-1 block h-10 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                            <option value="">Semua status</option>
                            <option value="process" @selected($filters['status'] === 'process')>Dalam proses</option>
                            <option value="final" @selected($filters['status'] === 'final')>Sudah finalisasi</option>
                        </select>
                    </label>
                    <div class="flex items-end gap-2">
                        <button class="inline-flex h-10 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-indigo-700 px-4 text-sm font-semibold text-white transition hover:bg-indigo-800 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M3 4.75A.75.75 0 0 1 3.75 4h12.5a.75.75 0 0 1 .57 1.24L12 10.77v4.48a.75.75 0 0 1-1.08.67l-2-1A.75.75 0 0 1 8.5 14.25v-3.48L3.18 5.24A.75.75 0 0 1 3 4.75Z" clip-rule="evenodd" />
                            </svg>
                            Filter
                        </button>
                        @if ($filters['year'] !== '' || $filters['status'] !== '')
                            <a href="{{ route('unit.worksheets.index') }}#unit-worksheets" class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-50" aria-label="Hapus filter" title="Hapus filter">Reset</a>
                        @endif
                    </div>
                </form>
            </div>

            <div class="divide-y divide-slate-200">
                @forelse ($evaluations as $evaluation)
                    @php
                        $isFinal = $evaluation->status === \App\Models\Evaluation::STATUS_FINAL;
                        $progress = $worksheetProgresses[$evaluation->id] ?? [
                            'completed' => 0,
                            'total' => 0,
                            'is_complete' => false,
                            'percent' => 0,
                        ];
                        $statusLabel = match ($evaluation->status) {
                            \App\Models\Evaluation::STATUS_DRAFT => $progress['is_complete'] ? 'Siap dikirim ke TPP' : 'Dalam pengerjaan',
                            \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'Perlu perbaikan dari TPP',
                            \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => 'Sudah dikirim ke TPP',
                            \App\Models\Evaluation::STATUS_FINAL => 'Sudah dinilai TPP',
                            default => $evaluation->status,
                        };
                        $statusDetail = match ($evaluation->status) {
                            \App\Models\Evaluation::STATUS_DRAFT => $progress['is_complete']
                                ? 'Isian lengkap dan siap dikirim kepada TPP.'
                                : 'Isian Unit Kerja belum dikirim.',
                            \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'TPP meminta perbaikan sebelum menilai kembali.',
                            \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => $evaluation->tpp_started_at
                                ? 'Sedang dinilai TPP.'
                                : 'Menunggu penilaian TPP.',
                            \App\Models\Evaluation::STATUS_FINAL => 'Penilaian TPP telah difinalisasi.',
                            default => '',
                        };
                        $statusClass = match ($evaluation->status) {
                            \App\Models\Evaluation::STATUS_DRAFT => 'bg-slate-100 text-slate-700',
                            \App\Models\Evaluation::STATUS_REVISION_REQUIRED => 'bg-amber-100 text-amber-900',
                            \App\Models\Evaluation::STATUS_UNIT_SUBMITTED => 'bg-indigo-100 text-indigo-800',
                            \App\Models\Evaluation::STATUS_FINAL => 'bg-emerald-100 text-emerald-800',
                            default => 'bg-slate-100 text-slate-700',
                        };
                        $finalScore = $evaluation->tpp_summary['final_score'] ?? null;
                        $unitDeadlineAt = $evaluation->dashboard_unit_deadline_at;
                        $unitWasAutoSubmitted = $unitDeadlineAt !== null
                            && $evaluation->unit_submitted_at !== null
                            && $evaluation->unit_submitted_at->gte($unitDeadlineAt);
                    @endphp

                    <article class="px-5 py-5 transition-colors hover:bg-slate-50/50 sm:px-6 lg:py-6">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-base font-semibold text-slate-900">
                                        {{ $evaluation->cycle?->name ?? 'Lembar Kerja Evaluasi' }}
                                    </h4>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">
                                        {{ $statusLabel }}
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-slate-600">
                                    Tahun {{ $evaluation->cycle?->year ?? '—' }}
                                    <span class="mx-1 text-slate-300">·</span>
                                    Penilai TPP: {{ $evaluation->evaluator?->name ?? 'Belum ditugaskan' }}
                                    @if ($statusDetail !== '')
                                        <span class="mx-1 text-slate-300">·</span>{{ $statusDetail }}
                                    @endif
                                </p>

                                @if ($evaluation->status === \App\Models\Evaluation::STATUS_REVISION_REQUIRED && $evaluation->revision_note)
                                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                        <strong>Catatan TPP:</strong> {{ $evaluation->revision_note }}
                                    </p>
                                @endif
                                @if ($unitDeadlineAt !== null)
                                    <p class="mt-3 rounded-lg border {{ $unitWasAutoSubmitted ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-sky-200 bg-sky-50 text-sky-900' }} px-3 py-2 text-xs leading-5">
                                        @if ($unitWasAutoSubmitted)
                                            Tenggat Unit berakhir pada {{ $unitDeadlineAt->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB. Sistem otomatis mengunci dan mengirim jawaban yang tersimpan ke TPP, meski isian belum lengkap.
                                        @elseif (in_array($evaluation->status, [\App\Models\Evaluation::STATUS_DRAFT, \App\Models\Evaluation::STATUS_REVISION_REQUIRED], true))
                                            <strong>Batas pengisian Unit: {{ $unitDeadlineAt->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB.</strong>
                                        @else
                                            Batas pengisian Unit: {{ $unitDeadlineAt->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB. Isian Unit sudah dikirim ke TPP.
                                        @endif
                                    </p>
                                @endif
                            </div>

                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <a href="{{ route('evaluations.unit', $evaluation) }}" class="rounded-lg border border-indigo-200 bg-white px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
                                    {{ $isFinal ? 'Lihat hasil dan catatan TPP' : ($evaluation->status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED ? 'Lihat penilaian TPP' : 'Lanjutkan pengisian') }}
                                </a>
                                <a href="{{ route('unit.worksheets.dashboard', $evaluation) }}" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">
                                    Lihat detail
                                </a>
                                @if ($isFinal)
                                    <a href="{{ route('evaluations.export', $evaluation) }}" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-white px-3 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50" aria-label="Unduh hasil {{ $evaluation->cycle?->name }} dalam Excel">
                                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M10 2.75a.75.75 0 0 1 .75.75v7.69l2.22-2.22a.75.75 0 1 1 1.06 1.06l-3.5 3.5a.75.75 0 0 1-1.06 0l-3.5-3.5a.75.75 0 1 1 1.06-1.06l2.22 2.22V3.5a.75.75 0 0 1 .75-.75ZM3.5 13.25a.75.75 0 0 1 .75.75v1.5c0 .14.11.25.25.25h11c.14 0 .25-.11.25-.25V14a.75.75 0 0 1 1.5 0v1.5A1.75 1.75 0 0 1 15.5 17.25h-11A1.75 1.75 0 0 1 2.75 15.5V14a.75.75 0 0 1 .75-.75Z" clip-rule="evenodd" />
                                        </svg>
                                        Unduh Excel
                                    </a>
                                @endif

                                @if (! $isFinal && in_array($evaluation->status, [
                                    \App\Models\Evaluation::STATUS_DRAFT,
                                    \App\Models\Evaluation::STATUS_REVISION_REQUIRED,
                                ], true) && $progress['is_complete'])
                                    <form method="POST" action="{{ route('evaluations.unit.submit', $evaluation) }}" onsubmit="return confirm('Kirim lembar kerja yang sudah tersimpan kepada TPP? Setelah dikirim, TPP akan mulai melakukan penilaian.')">
                                        @csrf
                                        <button type="submit" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                                            {{ $evaluation->status === \App\Models\Evaluation::STATUS_REVISION_REQUIRED ? 'Kirim ulang ke TPP' : 'Kirim ke TPP' }}
                                        </button>
                                    </form>
                                @endif

                            </div>
                        </div>

                        @if ($progress['total'] > 0)
                            <div class="mt-5 w-full border-t border-slate-100 pt-4">
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <span class="font-semibold text-slate-600">Progres isian Unit</span>
                                    <span class="font-semibold tabular-nums text-slate-700">{{ $progress['completed'] }} / {{ $progress['total'] }} butir <span class="px-1 text-slate-300">·</span> {{ number_format($progress['percent'], 1) }}%</span>
                                </div>
                                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full {{ $progress['is_complete'] ? 'bg-emerald-600' : 'bg-indigo-600' }} transition-[width] duration-500" style="width: {{ min(100, max(0, $progress['percent'])) }}%"></div>
                                </div>
                            </div>
                        @else
                            <p class="mt-4 border-t border-slate-100 pt-3 text-xs text-amber-700">Progres belum tersedia karena rubrik periode ini belum memiliki butir isian.</p>
                        @endif
                        @if ($isFinal)
                            <p class="mt-3 text-sm font-semibold text-slate-700">
                                Nilai akhir TPP:
                                {{ $finalScore !== null ? number_format((float) $finalScore, 2) : 'Belum tersedia' }}
                            </p>
                        @endif
                    </article>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">
                        @if ($filters['year'] !== '' || $filters['status'] !== '')
                            Tidak ada lembar kerja yang sesuai dengan filter. <a href="{{ route('unit.worksheets.index') }}#unit-worksheets" class="font-semibold text-indigo-700 hover:text-indigo-900">Tampilkan semua lembar</a>
                        @else
                            Belum ada lembar kerja untuk Unit Kerja Anda. Hubungi admin sistem untuk pengaturan periode penilaian.
                        @endif
                    </p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
