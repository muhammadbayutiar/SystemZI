<article class="rounded-lg border border-slate-200 bg-white p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-asin-green text-lg font-bold text-white ring-1 ring-slate-200">
                @if ($account->has_profile_photo)
                    <img src="{{ route('admin.accounts.photo', $account) }}" alt="Foto profil {{ $account->name }}" class="h-full w-full object-cover">
                @else
                    <span aria-label="Inisial {{ $account->name }}">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                @endif
            </div>
            <div class="min-w-0">
                <h4 class="font-semibold text-slate-800">{{ $account->name }}</h4>
                <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div><dt class="inline text-slate-500">Username / email: </dt><dd class="inline font-medium text-slate-700">{{ $account->email }}</dd></div>
                <div><dt class="inline text-slate-500">{{ $associationLabel }}: </dt><dd class="inline font-medium text-slate-700">{{ $associationName }}</dd></div>
                <div><dt class="inline text-slate-500">Password: </dt><dd class="inline text-slate-600">Tidak dapat dilihat (hash aman)</dd></div>
                @if ($account->role === \App\Models\User::ROLE_TPP)
                    <div><dt class="inline text-slate-500">Penugasan aktif/tercatat: </dt><dd class="inline font-medium text-slate-700">{{ $assignmentCount }}</dd></div>
                @endif
                </dl>
            </div>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-slate-600">
            @if ($account->role === \App\Models\User::ROLE_ADMIN)
                Admin Sistem
            @elseif ($account->role === \App\Models\User::ROLE_UNIT_ADMIN)
                Admin Unit Kerja
            @else
                Admin TPP
            @endif
        </span>
    </div>

    <div class="mt-4 grid gap-3 border-t border-slate-100 pt-4 lg:grid-cols-2">
        <details class="rounded-lg border border-slate-200 p-3">
            <summary class="cursor-pointer text-sm font-semibold text-slate-700">Ubah data akun</summary>
            <form method="POST" action="{{ route('admin.accounts.update', $account) }}" class="mt-3 space-y-2">
                @csrf
                @method('PATCH')
                <input name="name" required maxlength="255" value="{{ $account->name }}" aria-label="Nama pengguna" class="w-full rounded-md border-slate-300 text-sm">
                <input name="email" required type="email" maxlength="255" value="{{ $account->email }}" aria-label="Email atau username" class="w-full rounded-md border-slate-300 text-sm">
                @if ($account->role === \App\Models\User::ROLE_UNIT_ADMIN)
                    <select name="organization_unit_id" required aria-label="Unit kerja" class="w-full rounded-md border-slate-300 text-sm">
                        <option value="">Pilih unit kerja</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}" @selected($account->organization_unit_id === $unit->id)>{{ $unit->name }}</option>
                        @endforeach
                    </select>
                @elseif ($account->role === \App\Models\User::ROLE_TPP)
                    <select name="evaluator_group_id" required aria-label="Kelompok penilai" class="w-full rounded-md border-slate-300 text-sm">
                        <option value="">Pilih kedeputian / kelompok TPP</option>
                        @foreach ($groups as $group)
                            <option value="{{ $group->id }}" @selected($account->evaluator_group_id === $group->id)>{{ $group->name }}</option>
                        @endforeach
                    </select>
                @endif
                <button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-700">Simpan data akun</button>
            </form>
        </details>

        <details class="rounded-lg border border-slate-200 p-3">
            <summary class="cursor-pointer text-sm font-semibold text-slate-700">Reset password</summary>
            <form method="POST" action="{{ route('admin.accounts.password', $account) }}" class="mt-3 space-y-2">
                @csrf
                @method('PUT')
                <input name="password" required type="password" minlength="12" autocomplete="new-password" placeholder="Password baru (min. 12 karakter)" class="w-full rounded-md border-slate-300 text-sm">
                <input name="password_confirmation" required type="password" minlength="12" autocomplete="new-password" placeholder="Ulangi password baru" class="w-full rounded-md border-slate-300 text-sm">
                <button class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Tetapkan password baru</button>
            </form>
        </details>
    </div>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        @if ($canDelete)
            <form method="POST" action="{{ route('admin.accounts.destroy', $account) }}" onsubmit="return confirm('Hapus akun ini? Tindakan ini tidak dapat dibatalkan.')">
                @csrf
                @method('DELETE')
                <button class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus akun</button>
            </form>
        @else
            <p class="text-sm text-amber-800">{{ $deleteBlockedMessage ?? 'Akun tidak dapat dihapus selama masih memiliki penugasan. Alihkan penugasan terlebih dahulu.' }}</p>
        @endif
    </div>
</article>
