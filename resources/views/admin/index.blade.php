<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('dashboard') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Dashboard</a>
            <h2 class="mt-2 text-xl font-semibold text-slate-800">Master Data dan Pengaturan Penilaian</h2>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">Periksa kembali data yang dimasukkan:</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h3 class="font-semibold text-slate-800">Periode yang sudah dibuat ({{ $cycles->count() }})</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Tahun</th>
                            <th class="px-5 py-3">Nama periode</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="whitespace-nowrap px-5 py-3">Lembar kerja</th>
                            <th class="px-5 py-3">Format Excel</th>
                            <th class="px-5 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($cycles as $cycle)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 font-medium text-slate-700">{{ $cycle->year }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $cycle->name }}</td>
                                <td class="px-5 py-3 capitalize text-slate-600">{{ str_replace('_', ' ', $cycle->status) }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $cycle->evaluations_count }}</td>
                                <td class="px-5 py-3">
                                    @if ($reusableCycles->contains('id', $cycle->id))
                                        <span class="font-medium text-emerald-700">Tersedia untuk digunakan ulang</span>
                                    @else
                                        <span class="text-amber-700">Template tidak tersedia</span>
                                    @endif
                                </td>
                                <td class="min-w-64 px-5 py-3">
                                    <details>
                                        <summary class="cursor-pointer font-medium text-indigo-700">Ubah periode</summary>
                                        <form method="POST" action="{{ route('admin.cycles.update', $cycle) }}" class="mt-3 space-y-2">
                                            @csrf
                                            @method('PATCH')
                                            <input name="year" required type="number" min="2020" max="2100" value="{{ $cycle->year }}" aria-label="Tahun periode"
                                                class="w-full rounded-md border-slate-300 text-sm">
                                            <input name="name" required maxlength="120" value="{{ $cycle->name }}" aria-label="Nama periode"
                                                class="w-full rounded-md border-slate-300 text-sm">
                                            <button class="rounded-lg bg-indigo-700 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-800">Simpan perubahan</button>
                                        </form>
                                    </details>
                                    <form method="POST" action="{{ route('admin.cycles.destroy', $cycle) }}" class="mt-2"
                                        onsubmit="return confirm('Hapus periode ini? Periode yang sudah memiliki isian atau riwayat evaluasi tidak dapat dihapus.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus periode</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-5 text-center text-slate-500">Belum ada periode penilaian.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3">
            @foreach ($cycles as $cycle)
                <details class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-800">
                        Bobot rubrik — {{ $cycle->name }} {{ $cycle->year }}
                        <span class="ml-2 text-sm font-normal text-slate-500">({{ $cycle->criteria->count() }} baris berbobot)</span>
                    </summary>
                    <form method="POST" action="{{ route('admin.cycles.weights', $cycle) }}" class="border-t border-slate-100">
                        @csrf
                        @method('PUT')
                        <div class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                            @foreach ($cycle->criteria as $criterion)
                                <label class="flex items-center justify-between gap-4 px-5 py-2.5 text-sm">
                                    <span class="truncate text-slate-700">Baris {{ $criterion->source_row }} · {{ $criterion->label }}</span>
                                    <input type="number" step="0.000001" min="0" max="100" required
                                        name="weights[{{ $criterion->id }}]" value="{{ $criterion->weight }}"
                                        class="w-32 rounded-md border-slate-300 text-right text-sm">
                                </label>
                            @endforeach
                        </div>
                        <div class="flex justify-end border-t border-slate-100 bg-slate-50 px-5 py-3">
                            <button class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Simpan bobot</button>
                        </div>
                    </form>
                </details>
            @endforeach
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('admin.cycles.store') }}" enctype="multipart/form-data" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                <div>
                    <h3 class="font-semibold text-slate-800">Buat periode dengan format Excel baru</h3>
                    <p class="mt-1 text-sm text-slate-500">Unggah workbook hanya jika periode ini memakai format penilaian yang berbeda.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <input name="year" required type="number" min="2020" max="2100" placeholder="Tahun" class="rounded-md border-slate-300 text-sm">
                    <input name="name" required placeholder="Nama periode, mis. LKE ZI" class="rounded-md border-slate-300 text-sm">
                    <input name="template" required type="file" accept=".xlsx" class="text-sm sm:col-span-2">
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white sm:col-span-2">Unggah Excel & buat periode</button>
                </div>
            </form>

            <form method="POST" action="{{ route('admin.cycles.from-existing') }}" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-sm">
                @csrf
                <div>
                    <h3 class="font-semibold text-slate-800">Buat periode dengan format Excel sebelumnya</h3>
                    <p class="mt-1 text-sm text-slate-500">Salinan template akan digunakan sehingga sheet, baris, kolom, rubrik, bobot, dan rumus Excel tetap sama dengan periode sumber.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <input name="year" required type="number" min="2020" max="2100" placeholder="Tahun periode baru" class="rounded-md border-slate-300 text-sm">
                    <input name="name" required placeholder="Nama periode baru" class="rounded-md border-slate-300 text-sm">
                    <select name="source_cycle_id" required class="rounded-md border-slate-300 text-sm sm:col-span-2" @disabled($reusableCycles->isEmpty())>
                        <option value="">Pilih periode sebagai sumber format</option>
                        @foreach ($reusableCycles as $sourceCycle)
                            <option value="{{ $sourceCycle->id }}">{{ $sourceCycle->name }} · {{ $sourceCycle->year }}</option>
                        @endforeach
                    </select>
                    @if ($reusableCycles->isEmpty())
                        <p class="text-sm text-amber-700 sm:col-span-2">Belum ada template periode yang tersedia. Unggah file Excel terlebih dahulu untuk dijadikan sumber format.</p>
                    @endif
                    <button class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 sm:col-span-2" @disabled($reusableCycles->isEmpty())>Gunakan format periode terpilih</button>
                </div>
            </form>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('admin.assignments.store') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                <div>
                    <h3 class="font-semibold text-slate-800">Penugasan unit ke TPP</h3>
                    <p class="mt-1 text-sm text-slate-500">Satu unit dipetakan ke satu penilai per periode; satu TPP dapat menangani banyak unit.</p>
                </div>
                <select name="evaluation_cycle_id" required class="block w-full rounded-md border-slate-300 text-sm">
                    <option value="">Pilih periode</option>
                    @foreach ($cycles as $cycle)<option value="{{ $cycle->id }}">{{ $cycle->name }} {{ $cycle->year }}</option>@endforeach
                </select>
                <select name="organization_unit_id" required class="block w-full rounded-md border-slate-300 text-sm">
                    <option value="">Pilih unit kerja</option>
                    @foreach ($units as $unit)<option value="{{ $unit->id }}">{{ $unit->name }}</option>@endforeach
                </select>
                <select name="evaluator_user_id" required class="block w-full rounded-md border-slate-300 text-sm">
                    <option value="">Pilih penilai TPP</option>
                    @foreach ($evaluators as $evaluator)<option value="{{ $evaluator->id }}">{{ $evaluator->name }}{{ $evaluator->evaluatorGroup ? ' · '.$evaluator->evaluatorGroup->name : '' }}</option>@endforeach
                </select>
                @include('admin.partials.datetime-picker', [
                    'id' => 'new-unit-deadline',
                    'name' => 'unit_deadline_at',
                    'label' => 'Batas pengerjaan Unit (WIB, opsional)',
                    'value' => '',
                ])
                <button class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Simpan penugasan</button>
            </form>
        </section>

        <section id="assignments">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-col gap-4 border-b border-slate-100 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h3 class="font-semibold text-slate-800">Penugasan periode</h3>
                        <p class="mt-1 text-xs text-slate-500">Menampilkan {{ $assignments->count() }} penugasan sesuai filter.</p>
                    </div>
                    <form method="GET" action="{{ route('admin.index') }}#assignments" class="grid gap-3 sm:grid-cols-2 lg:min-w-[600px] lg:grid-cols-[minmax(160px,1fr)_minmax(170px,1fr)_auto]">
                        <label class="text-xs font-semibold text-slate-600">
                            Tahun periode
                            <select name="year" class="mt-1 block h-10 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                                <option value="">Semua tahun</option>
                                @foreach ($assignmentYears as $year)
                                    <option value="{{ $year }}" @selected((string) $assignmentFilters['year'] === (string) $year)>{{ $year }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-xs font-semibold text-slate-600">
                            Status penilaian
                            <select name="status" class="mt-1 block h-10 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                                <option value="">Semua status</option>
                                <option value="process" @selected($assignmentFilters['status'] === 'process')>Proses</option>
                                <option value="final" @selected($assignmentFilters['status'] === 'final')>Sudah finalisasi</option>
                            </select>
                        </label>
                        <div class="flex items-end gap-2">
                            <button class="inline-flex h-10 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-indigo-700 px-5 text-sm font-semibold text-white transition hover:bg-indigo-800 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M3 4.75A.75.75 0 0 1 3.75 4h12.5a.75.75 0 0 1 .57 1.24L12 10.77v4.48a.75.75 0 0 1-1.08.67l-2-1A.75.75 0 0 1 8.5 14.25v-3.48L3.18 5.24A.75.75 0 0 1 3 4.75Z" clip-rule="evenodd" />
                                </svg>
                                Filter
                            </button>
                            @if ($assignmentFilters['year'] !== '' || $assignmentFilters['status'] !== '')
                                <a href="{{ route('admin.index') }}#assignments" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-50" aria-label="Hapus filter" title="Hapus filter">
                                    Reset
                                </a>
                            @endif
                        </div>
                    </form>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($assignments as $assignment)
                        <li class="grid gap-4 px-5 py-4 text-sm transition-colors hover:bg-slate-50/70 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="font-semibold leading-5 text-slate-800">{{ $assignment->unit->name }}</p>
                                    <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{{ $assignment->cycle->year }}</span>
                                    @if ($assignment->evaluation_is_final)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                            Sudah finalisasi
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                            Proses
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-slate-500">{{ $assignment->cycle->name }} <span class="px-1 text-slate-300">·</span> Penilai TPP: {{ $assignment->evaluator->name }}</p>
                                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                                    @if ($assignment->unit_deadline_at)
                                        <span>Batas Unit: {{ $assignment->unit_deadline_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</span>
                                    @endif
                                    @if ($assignment->tpp_deadline_at)
                                        <span>Batas TPP: {{ $assignment->tpp_deadline_at->timezone('Asia/Jakarta')->format('d-m-Y H:i') }} WIB</span>
                                    @endif
                                </div>
                                @if ($assignment->evaluation_is_final)
                                    <p class="mt-2 text-xs font-medium text-emerald-700">Lembar kerja final — penugasan hanya dapat dihapus oleh admin.</p>
                                @elseif ($assignment->evaluation_has_progress)
                                    <p class="mt-2 text-xs font-medium text-amber-700">Sudah ada pengerjaan. Mengubah penugasan akan menghapus isian dan memulai ulang.</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                                @if (! $assignment->evaluation_is_final)
                                    <details>
                                        <summary class="cursor-pointer list-none rounded-lg px-2 py-2 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-50 hover:text-indigo-800">Ubah penugasan</summary>
                                        <form method="POST" action="{{ route('admin.assignments.update', $assignment) }}" class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3"
                                            @if ($assignment->evaluation_has_progress)
                                                data-original-cycle="{{ $assignment->evaluation_cycle_id }}"
                                                data-original-unit="{{ $assignment->organization_unit_id }}"
                                                data-original-evaluator="{{ $assignment->evaluator_user_id }}"
                                                onsubmit="const assignmentChanged = this.dataset.originalCycle !== this.elements.evaluation_cycle_id.value || this.dataset.originalUnit !== this.elements.organization_unit_id.value || this.dataset.originalEvaluator !== this.elements.evaluator_user_id.value; if (!assignmentChanged) return true; if (!confirm(@js('Jika lembar kerja terdampak sudah dikerjakan, seluruh isian unit dan TPP akan dihapus dan pengerjaan dimulai dari awal. Lanjutkan?'))) return false; this.elements.confirm_reset.value = '1'; return true;"
                                            @endif>
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="confirm_reset" value="0">
                                            <select name="evaluation_cycle_id" required class="rounded-md border-slate-300 text-sm">
                                                @foreach ($cycles as $cycle)
                                                    <option value="{{ $cycle->id }}" @selected($cycle->id === $assignment->evaluation_cycle_id)>{{ $cycle->name }} {{ $cycle->year }}</option>
                                                @endforeach
                                            </select>
                                            <select name="organization_unit_id" required class="rounded-md border-slate-300 text-sm">
                                                @foreach ($units as $unit)
                                                    <option value="{{ $unit->id }}" @selected($unit->id === $assignment->organization_unit_id)>{{ $unit->name }}</option>
                                                @endforeach
                                            </select>
                                            <select name="evaluator_user_id" required class="rounded-md border-slate-300 text-sm">
                                                @foreach ($evaluators as $evaluator)
                                                    <option value="{{ $evaluator->id }}" @selected($evaluator->id === $assignment->evaluator_user_id)>
                                                        {{ $evaluator->name }}{{ $evaluator->evaluatorGroup ? ' · '.$evaluator->evaluatorGroup->name : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @include('admin.partials.datetime-picker', [
                                                'id' => 'unit-deadline-'.$assignment->id,
                                                'name' => 'unit_deadline_at',
                                                'label' => 'Batas pengerjaan Unit (WIB)',
                                                'value' => $assignment->unit_deadline_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') ?? '',
                                            ])
                                            @if ($assignment->evaluation_status === \App\Models\Evaluation::STATUS_UNIT_SUBMITTED)
                                                @include('admin.partials.datetime-picker', [
                                                    'id' => 'tpp-deadline-'.$assignment->id,
                                                    'name' => 'tpp_deadline_at',
                                                    'label' => 'Batas pengerjaan TPP (WIB)',
                                                    'value' => $assignment->tpp_deadline_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') ?? '',
                                                ])
                                            @else
                                                <p class="self-center text-xs leading-5 text-slate-500">Batas TPP dapat diatur setelah penilaian mandiri diterima.</p>
                                            @endif
                                            <div class="flex flex-wrap items-center justify-end gap-2 sm:col-span-2 xl:col-span-3">
                                                <button type="button" data-cancel-assignment-edit class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-800">
                                                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M4.22 4.22a.75.75 0 0 1 1.06 0L10 8.94l4.72-4.72a.75.75 0 1 1 1.06 1.06L11.06 10l4.72 4.72a.75.75 0 1 1-1.06 1.06L10 11.06l-4.72 4.72a.75.75 0 1 1-1.06-1.06L8.94 10 4.22 5.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                                    </svg>
                                                    Batal
                                                </button>
                                                <button type="submit" class="inline-flex h-9 items-center rounded-lg bg-indigo-700 px-4 text-xs font-semibold text-white transition hover:bg-indigo-800">Simpan perubahan</button>
                                            </div>
                                        </form>
                                    </details>
                                @endif
                                <form method="POST" action="{{ route('admin.assignments.destroy', $assignment) }}"
                                    onsubmit="if (!confirm(@js($assignment->evaluation_has_progress ? 'Penghapusan ini akan menghapus seluruh isian unit dan TPP. Lembar kerja tidak dapat dipulihkan. Lanjutkan?' : 'Hapus penugasan dan lembar kerja terkait?'))) return false; this.elements.confirm_reset.value = '{{ $assignment->evaluation_has_progress ? '1' : '0' }}'; return true;">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="confirm_reset" value="0">
                                    <button class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                </form>
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center">
                            <span class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-400" aria-hidden="true">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                    <path d="M4 3.75A1.75 1.75 0 0 1 5.75 2h8.5A1.75 1.75 0 0 1 16 3.75v12.5A1.75 1.75 0 0 1 14.25 18h-8.5A1.75 1.75 0 0 1 4 16.25V3.75Zm2 .25v2h8V4H6Zm0 4v1.5h8V8H6Zm0 3.5V13h5v-1.5H6Z" />
                                </svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-700">Tidak ada penugasan yang cocok</p>
                            <p class="mt-1 text-xs text-slate-500">Coba ubah tahun atau status filter yang dipilih.</p>
                            <a href="{{ route('admin.index') }}#assignments" class="mt-3 inline-flex rounded-lg px-3 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">Tampilkan semua penugasan</a>
                        </li>
                    @endforelse
                </ul>
            </div>
        </section>
    </div>
</x-app-layout>
