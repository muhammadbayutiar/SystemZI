<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('dashboard') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Dashboard</a>
            <h2 class="mt-2 text-xl font-semibold text-slate-800">Control Unit dan Kedeputian</h2>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">Periksa kembali data atau keterkaitan data:</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="text-lg font-semibold text-slate-800">Unit Kerja</h3>
                    <p class="text-sm text-slate-500">Kelola unit yang mengisi lembar kerja penilaian.</p>
                </div>
                <span class="text-sm font-medium text-slate-500">{{ $units->count() }} unit</span>
            </div>

            <form method="POST" action="{{ route('admin.structure.units.store') }}" class="grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-2 lg:grid-cols-4">
                @csrf
                <input name="code" required maxlength="40" placeholder="Kode unit (mis. PUSDAT)" class="rounded-md border-slate-300 text-sm">
                <input name="name" required maxlength="255" placeholder="Nama unit kerja" class="rounded-md border-slate-300 text-sm lg:col-span-2">
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-indigo-600">
                    Aktif
                </label>
                <button class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 md:col-span-2 lg:col-span-4">Tambah unit kerja</button>
            </form>

            <div class="space-y-3">
                @forelse ($units as $unit)
                    @php($unitInUse = $unit->users_count > 0 || $unit->evaluations_count > 0 || $unit->assignments_count > 0)
                    <article class="rounded-lg border border-slate-200 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h4 class="font-semibold text-slate-800">{{ $unit->name }}</h4>
                                <p class="mt-1 text-sm text-slate-500">
                                    Kode: <span class="font-medium text-slate-700">{{ $unit->code }}</span>
                                    <span class="mx-1">·</span>
                                    Admin terkait: {{ $unit->users_count }}
                                    <span class="mx-1">·</span>
                                    Penilaian: {{ $unit->evaluations_count }}
                                    <span class="mx-1">·</span>
                                    Penugasan: {{ $unit->assignments_count }}
                                </p>
                            </div>
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $unit->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ $unit->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <details class="mt-4 border-t border-slate-100 pt-3">
                            <summary class="cursor-pointer text-sm font-semibold text-slate-700">Ubah data unit</summary>
                            <form method="POST" action="{{ route('admin.structure.units.update', $unit) }}" class="mt-3 grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                                @csrf
                                @method('PATCH')
                                <input name="code" required maxlength="40" value="{{ $unit->code }}" aria-label="Kode unit" class="rounded-md border-slate-300 text-sm">
                                <input name="name" required maxlength="255" value="{{ $unit->name }}" aria-label="Nama unit kerja" class="rounded-md border-slate-300 text-sm lg:col-span-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" @checked($unit->is_active) class="rounded border-slate-300 text-indigo-600">
                                    Aktif
                                </label>
                                <button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700 md:col-span-2 lg:col-span-4">Simpan perubahan</button>
                            </form>
                        </details>

                        <div class="mt-3 border-t border-slate-100 pt-3">
                            @if ($unitInUse)
                                <p class="text-sm text-amber-800">Unit ini masih terhubung dengan akun atau data penilaian, sehingga tidak dapat dihapus. Nonaktifkan jika sudah tidak digunakan.</p>
                            @else
                                <form method="POST" action="{{ route('admin.structure.units.destroy', $unit) }}" onsubmit="return confirm('Hapus unit kerja ini? Tindakan ini tidak dapat dibatalkan.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus unit kerja</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Belum ada unit kerja.</p>
                @endforelse
            </div>
        </section>

        <section class="space-y-4 rounded-xl border border-violet-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="text-lg font-semibold text-slate-800">Kedeputian / Kelompok TPP</h3>
                    <p class="text-sm text-slate-500">Kelompok organisasi penilai yang menjadi induk akun Admin TPP.</p>
                </div>
                <span class="text-sm font-medium text-slate-500">{{ $groups->count() }} kedeputian</span>
            </div>

            <form method="POST" action="{{ route('admin.structure.groups.store') }}" class="grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-2 lg:grid-cols-4">
                @csrf
                <input name="code" required maxlength="40" placeholder="Kode kedeputian" class="rounded-md border-slate-300 text-sm">
                <input name="name" required maxlength="255" placeholder="Nama kedeputian / kelompok TPP" class="rounded-md border-slate-300 text-sm lg:col-span-2">
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-violet-600">
                    Aktif
                </label>
                <button class="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-800 md:col-span-2 lg:col-span-4">Tambah kedeputian</button>
            </form>

            <div class="space-y-3">
                @forelse ($groups as $group)
                    <article class="rounded-lg border border-slate-200 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h4 class="font-semibold text-slate-800">{{ $group->name }}</h4>
                                <p class="mt-1 text-sm text-slate-500">
                                    Kode: <span class="font-medium text-slate-700">{{ $group->code }}</span>
                                    <span class="mx-1">·</span>
                                    Akun TPP terkait: {{ $group->users_count }}
                                </p>
                            </div>
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $group->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                {{ $group->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>

                        <details class="mt-4 border-t border-slate-100 pt-3">
                            <summary class="cursor-pointer text-sm font-semibold text-slate-700">Ubah data kedeputian</summary>
                            <form method="POST" action="{{ route('admin.structure.groups.update', $group) }}" class="mt-3 grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                                @csrf
                                @method('PATCH')
                                <input name="code" required maxlength="40" value="{{ $group->code }}" aria-label="Kode kedeputian" class="rounded-md border-slate-300 text-sm">
                                <input name="name" required maxlength="255" value="{{ $group->name }}" aria-label="Nama kedeputian" class="rounded-md border-slate-300 text-sm lg:col-span-2">
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" @checked($group->is_active) class="rounded border-slate-300 text-violet-600">
                                    Aktif
                                </label>
                                <button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700 md:col-span-2 lg:col-span-4">Simpan perubahan</button>
                            </form>
                        </details>

                        <div class="mt-3 border-t border-slate-100 pt-3">
                            @if ($group->users_count > 0)
                                <p class="text-sm text-amber-800">Kedeputian ini masih digunakan oleh akun TPP. Pindahkan akun tersebut sebelum menghapus kedeputian.</p>
                            @else
                                <form method="POST" action="{{ route('admin.structure.groups.destroy', $group) }}" onsubmit="return confirm('Hapus kedeputian ini? Tindakan ini tidak dapat dibatalkan.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus kedeputian</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Belum ada kedeputian.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
