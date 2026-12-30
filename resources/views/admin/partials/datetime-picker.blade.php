<div class="relative block text-xs font-semibold text-slate-600" data-datetime-picker>
    <label for="{{ $id }}-trigger">{{ $label }}</label>
    <input type="hidden" name="{{ $name }}" value="{{ $value ?? '' }}" data-datetime-value>
    <button
        id="{{ $id }}-trigger"
        type="button"
        data-datetime-picker-trigger
        aria-haspopup="dialog"
        aria-controls="{{ $id }}-panel"
        aria-expanded="false"
        class="mt-1.5 flex w-full items-center justify-between gap-3 rounded-md border border-slate-300 bg-white px-3 py-2.5 text-left text-sm font-normal text-slate-700 shadow-sm transition hover:border-indigo-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100"
    >
        <span data-datetime-display>Pilih tanggal dan waktu</span>
        <svg class="h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 2v4m8-4v4M3.5 9.5h17M5 4.5h14a1.5 1.5 0 0 1 1.5 1.5v13A1.5 1.5 0 0 1 19 20.5H5A1.5 1.5 0 0 1 3.5 19V6A1.5 1.5 0 0 1 5 4.5Z" />
        </svg>
    </button>

    <div
        id="{{ $id }}-panel"
        role="dialog"
        aria-label="Pilih tanggal dan waktu"
        data-datetime-picker-panel
        class="absolute left-0 top-0 z-[35] hidden w-72 max-w-[calc(100vw-1rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 text-slate-700 shadow-xl"
    >
        <div class="flex items-center justify-between">
            <button type="button" data-datetime-prev class="rounded-md p-1.5 text-slate-600 hover:bg-slate-100" aria-label="Bulan sebelumnya">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m12.5 4.5-5 5 5 5" />
                </svg>
            </button>
            <p class="text-sm font-semibold text-slate-800" data-datetime-month></p>
            <button type="button" data-datetime-next class="rounded-md p-1.5 text-slate-600 hover:bg-slate-100" aria-label="Bulan berikutnya">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m7.5 4.5 5 5-5 5" />
                </svg>
            </button>
        </div>
        <div class="mt-1 grid grid-cols-7 gap-0.5 text-center text-[10px] font-semibold text-slate-500" aria-hidden="true">
            <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
        </div>
        <div class="mt-1 grid grid-cols-7 gap-0.5 text-center" data-datetime-days></div>

        <div class="mt-3 border-t border-slate-100 pt-3">
            <p class="mb-2 text-xs font-semibold text-slate-700">Waktu (WIB)</p>
            <div class="grid grid-cols-2 gap-3">
                <label class="text-xs font-medium text-slate-600">
                    Jam
                    <select data-datetime-hour class="mt-1 block w-full rounded-md border-slate-300 bg-white text-sm">
                        <option value="">Pilih jam</option>
                        @for ($hour = 0; $hour < 24; $hour++)
                            <option value="{{ sprintf('%02d', $hour) }}" @selected(($value ?? '') === '' && $hour === 23)>{{ sprintf('%02d', $hour) }}</option>
                        @endfor
                    </select>
                </label>
                <label class="text-xs font-medium text-slate-600">
                    Menit
                    <select data-datetime-minute class="mt-1 block w-full rounded-md border-slate-300 bg-white text-sm">
                        <option value="">Pilih menit</option>
                        @for ($minute = 0; $minute < 60; $minute++)
                            <option value="{{ sprintf('%02d', $minute) }}" @selected(($value ?? '') === '' && $minute === 59)>{{ sprintf('%02d', $minute) }}</option>
                        @endfor
                    </select>
                </label>
            </div>
            <p class="mt-2 text-[11px] leading-4 text-slate-500">Jika hanya memilih tanggal, batas otomatis pukul 23:59 WIB (akhir hari).</p>
        </div>

        <div class="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <button type="button" data-datetime-clear class="rounded-md px-2 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus batas</button>
            <button type="button" data-datetime-close class="rounded-md bg-indigo-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-800">Selesai</button>
        </div>
    </div>
</div>
