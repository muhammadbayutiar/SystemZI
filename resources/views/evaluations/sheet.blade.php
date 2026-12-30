<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('dashboard') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Dashboard</a>
            <h2 class="mt-2 text-xl font-semibold text-slate-800">
                {{ $mode === 'unit' ? 'Lembar Kerja Unit Kerja' : 'Lembar Kerja Penilaian TPP' }}
            </h2>
            <p class="mt-1 text-sm text-slate-500">{{ $evaluation->worksheet_title }} · {{ $evaluation->cycle->year }}</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($evaluation->revision_note)
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <strong>Informasi revisi:</strong> {{ $evaluation->revision_note }}
            </div>
        @endif
        @if ($deadlineAt)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                <p class="font-semibold">
                    Batas pengerjaan {{ $mode === 'unit' ? 'Unit Kerja' : 'TPP' }}:
                    {{ $deadlineAt->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB
                </p>
                <p class="mt-1 leading-5">
                    Pada batas waktu, sistem otomatis mengirim isian Unit ke TPP atau memfinalisasi penilaian TPP.
                    Sistem menggunakan jawaban terakhir yang sudah disimpan.
                </p>
            </div>
        @elseif (! $readOnly)
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                Admin belum menetapkan batas waktu pengerjaan. Isian tidak akan dikirim atau difinalisasi otomatis sampai batas waktu diatur.
            </div>
        @endif
        @if ($readOnly && $evaluation->status === \App\Models\Evaluation::STATUS_FINAL)
            <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                Penilaian TPP telah difinalisasi. Lembar kerja ini hanya dapat dilihat dan tidak dapat diubah.
            </div>
        @elseif ($readOnly && $evaluation->status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED)
            <div class="rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                Lembar kerja telah dikirim dan dikunci untuk perubahan selama penilaian TPP. Jika diperlukan perbaikan, TPP akan mengembalikannya kepada Unit.
            </div>
        @endif
        @if ($mode === 'tpp' && $unitChangeHistory->isNotEmpty())
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Terdapat {{ $unitChangeHistory->flatten()->count() }} perubahan Unit. Buka riwayat pada butir terkait untuk melihat nilai sebelumnya dan pembaruannya.
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">Periksa kembali lembar kerja:</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rounded-xl border border-indigo-100 bg-indigo-50 px-5 py-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-indigo-950">Progres pengisian</h3>
                    <p class="mt-1 text-sm text-indigo-800">
                        @if ($readOnly)
                            Lembar yang sudah dikirim/final ditampilkan hanya baca.
                        @else
                            Pilih indeks atau bagian mana saja untuk mulai mengisi atau mengubah jawaban. Status tiap bagian ditampilkan di bawah.
                        @endif
                    </p>
                </div>
                <span class="rounded-full bg-white px-3 py-1 text-sm font-semibold text-indigo-900">{{ $completed }} / {{ $total }} butir terisi</span>
            </div>
            @if ($isComplete)
                <p class="mt-3 text-sm font-medium text-emerald-800">
                    @if ($readOnly && $evaluation->status === \App\Models\Evaluation::STATUS_FINAL)
                        Seluruh jawaban telah lengkap dan penilaian sudah final.
                    @elseif ($readOnly)
                        Isian lengkap dan terkunci selama penilaian TPP.
                    @elseif ($mode === 'unit')
                        Isian lengkap. Simpan pengerjaan tetap sebagai draf; pengiriman ke TPP dilakukan terpisah dari menu Lembar Kerja.
                    @else
                        Isian lengkap. Simpan pengerjaan tetap sebagai draf; finalisasi dilakukan terpisah dari dashboard.
                    @endif
                </p>
            @elseif ($total === 0)
                <p class="mt-3 text-sm text-amber-800">Rubrik belum memiliki baris isian. Admin perlu mengimpor template Excel periode ini.</p>
            @endif
        </div>

        @if ($stepCount > 0)
            <details class="group rounded-xl border border-slate-200 bg-white shadow-sm">
                <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3 hover:bg-slate-50">
                    <span>
                        <span class="block font-semibold text-slate-800">Pilih indeks / bagian</span>
                        @if ($stepIndex !== null)
                            @php
                                $currentStepLabel = implode(' · ', $steps[$stepIndex]['breadcrumb']) ?: $steps[$stepIndex]['title'];
                            @endphp
                            <span class="mt-1 block text-sm text-slate-500">Aktif: Indeks {{ $stepIndex + 1 }} · {{ $currentStepLabel }}</span>
                        @endif
                    </span>
                    <span class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo-800">
                        <span class="group-open:hidden">Tampilkan</span>
                        <span class="hidden group-open:inline">Sembunyikan</span>
                    </span>
                </summary>
                <div class="border-t border-slate-100 p-4">
                    <p class="mb-3 text-sm text-slate-500">Anda dapat membuka bagian mana saja tanpa harus mengisi bagian sebelumnya.</p>
                    <nav class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3" aria-label="Pilih indeks atau bagian lembar kerja">
                        @foreach ($steps as $index => $step)
                            @php
                                $isCurrentStep = $index === $stepIndex;
                                $stepLabel = implode(' · ', $step['breadcrumb']) ?: $step['title'];
                                $stepStatus = $step['complete']
                                    ? 'Lengkap'
                                    : ($step['completed'] > 0 ? 'Sebagian terisi' : 'Belum diisi');
                                $stepClasses = $isCurrentStep
                                    ? 'border-indigo-700 bg-indigo-700 text-white'
                                    : ($step['complete']
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-900 hover:bg-emerald-100'
                                        : ($step['completed'] > 0
                                            ? 'border-amber-200 bg-amber-50 text-amber-900 hover:bg-amber-100'
                                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'));
                            @endphp
                            <a
                                href="{{ route($mode === 'unit' ? 'evaluations.unit' : 'evaluations.tpp', ['evaluation' => $evaluation, 'section' => $step['id']]) }}"
                                @if ($isCurrentStep) aria-current="page" @endif
                                class="rounded-lg border px-3 py-2.5 text-sm transition {{ $stepClasses }}"
                            >
                                <span class="block font-semibold">Indeks {{ $index + 1 }} · {{ $stepLabel }}</span>
                                <span class="mt-1 block text-xs {{ $isCurrentStep ? 'text-indigo-100' : 'opacity-75' }}">
                                    {{ $stepStatus }} · {{ $step['completed'] }} / {{ $step['total'] }} butir
                                </span>
                            </a>
                        @endforeach
                    </nav>
                </div>
            </details>
        @endif

        @if ($activeStep)
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 bg-slate-50 px-5 py-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700" data-live-answer-progress data-live-progress-prefix="Indeks {{ $stepIndex + 1 }} dari {{ $stepCount }} · " data-live-progress-suffix=" / {{ $activeStep['total'] }} jawaban pada indeks ini">
                        Indeks {{ $stepIndex + 1 }} dari {{ $stepCount }} · {{ $activeStep['completed'] }} / {{ $activeStep['total'] }} jawaban pada indeks ini
                    </p>
                    @if (! $readOnly)
                        <p class="mt-1 text-xs text-slate-500" data-live-score-status aria-live="polite">
                            Nilai dan persentase dihitung dari isian aktif.
                        </p>
                        <p class="mt-1 text-xs text-slate-500" data-autosave-status aria-live="polite">
                            Perubahan tersimpan otomatis setelah Anda berhenti mengubah jawaban.
                        </p>
                    @endif
                    @if ($activeStep['guidance'] !== [])
                        <nav class="mt-3 space-y-2" aria-label="Hierarki rubrik dan nilai">
                            @foreach ($activeStep['guidance'] as $criterion)
                                @include('evaluations.partials.rubric-level-summary', [
                                    'criterion' => $criterion,
                                    'metrics' => $calculatedScores[$mode][$criterion->id] ?? [],
                                    'assessmentLabel' => $mode === 'unit' ? 'Unit' : 'TPP',
                                ])
                            @endforeach
                        </nav>
                    @endif
                    @foreach ($activeStep['guidance'] as $criterion)
                        @include('evaluations.partials.rubric-guidance', ['criterion' => $criterion])
                    @endforeach
                </div>

                <form method="POST" action="{{ $mode === 'unit' ? route('evaluations.unit.save', $evaluation) : route('evaluations.tpp.save', $evaluation) }}" @if (! $readOnly) data-live-score-preview-url="{{ route($mode === 'unit' ? 'evaluations.unit.preview-scores' : 'evaluations.tpp.preview-scores', $evaluation) }}" data-live-score-mode="{{ $mode }}" data-autosave-url="{{ route($mode === 'unit' ? 'evaluations.unit.autosave' : 'evaluations.tpp.autosave', $evaluation) }}" data-autosave-redirect-url="{{ route('dashboard') }}" @endif>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="{{ $activeStep['id'] }}">
                    <div class="space-y-3 p-4 sm:p-5">
                        @foreach ($activeStep['nodes'] as $node)
                            @include('evaluations.partials.criterion-node', [
                                'node' => $node,
                                'mode' => $mode,
                                'depth' => 0,
                                'readOnly' => $readOnly,
                                'calculatedScores' => $calculatedScores,
                                'tppCalculatedAnswers' => $tppCalculatedAnswers,
                                'unitChangeHistory' => $unitChangeHistory,
                            ])
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50 px-5 py-4">
                        <div>
                            @if ($previousStepId)
                                <a href="{{ route($mode === 'unit' ? 'evaluations.unit' : 'evaluations.tpp', ['evaluation' => $evaluation, 'section' => $previousStepId]) }}" class="inline-flex rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">← Indeks sebelumnya</a>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            @if ($readOnly)
                                @if ($nextStepId)
                                    <a href="{{ route($mode === 'unit' ? 'evaluations.unit' : 'evaluations.tpp', ['evaluation' => $evaluation, 'section' => $nextStepId]) }}" class="rounded-lg bg-indigo-700 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Indeks berikutnya →</a>
                                @else
                                    <span class="text-sm font-medium text-slate-500">
                                        Mode hanya baca · {{ $evaluation->status === \App\Models\Evaluation::STATUS_FINAL ? 'Final' : 'Sudah dikirim ke TPP' }}
                                    </span>
                                @endif
                            @else
                                <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">
                                    {{ $isComplete
                                        ? ($mode === 'unit' ? 'Simpan pengerjaan (belum dikirim)' : 'Simpan pengerjaan (belum final)')
                                        : 'Simpan draf' }}
                                </button>
                                @if ($mode === 'tpp')
                                    @if ($nextStepId)
                                        <button type="submit" name="next_step" value="1" class="rounded-lg bg-indigo-700 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Simpan & lanjut →</button>
                                    @endif
                                @elseif ($nextStepId)
                                    <button type="submit" name="next_step" value="1" class="rounded-lg bg-indigo-700 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Simpan & lanjut →</button>
                                @endif
                                @if ($isComplete && $nextStepId === null)
                                    <a href="{{ $mode === 'unit' ? route('unit.worksheets.index') : route('dashboard') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">
                                        {{ $mode === 'unit' ? 'Kirim dari menu Lembar Kerja' : 'Finalisasi dari dashboard' }}
                                    </a>
                                @endif
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        @elseif ($total === 0)
            <div class="rounded-xl border border-slate-200 bg-white p-8 text-sm text-slate-500">Belum ada indeks isian pada rubrik periode ini.</div>
        @endif
    </div>
</x-app-layout>
