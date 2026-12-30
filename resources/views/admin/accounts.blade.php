<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('dashboard') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Dashboard</a>
            <h2 class="mt-2 text-xl font-semibold text-slate-800">Control Akun</h2>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <p class="font-semibold">Periksa kembali tindakan akun:</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <aside class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-950">
            Password akun disimpan dalam bentuk hash sehingga password lama tidak dapat ditampilkan. Gunakan fitur <strong>Reset password</strong> untuk menetapkan password baru.
        </aside>

        <section class="space-y-4 rounded-xl border border-slate-300 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="text-lg font-semibold text-slate-800">Akun Admin Sistem</h3>
                    <p class="text-sm text-slate-500">Kelola akun yang memiliki akses penuh ke seluruh pengaturan sistem.</p>
                </div>
                <span class="text-sm font-medium text-slate-500">{{ $adminAccounts->count() }} akun</span>
            </div>

            <form method="POST" action="{{ route('admin.users.store') }}" class="grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-2 lg:grid-cols-3">
                @csrf
                <input type="hidden" name="role" value="{{ \App\Models\User::ROLE_ADMIN }}">
                <input name="name" required maxlength="255" placeholder="Nama Admin Sistem" class="rounded-md border-slate-300 text-sm">
                <input name="email" required type="email" maxlength="255" placeholder="Email / username" class="rounded-md border-slate-300 text-sm">
                <input name="password" required type="password" minlength="12" autocomplete="new-password" placeholder="Password awal (min. 12 karakter)" class="rounded-md border-slate-300 text-sm">
                <input name="password_confirmation" required type="password" minlength="12" autocomplete="new-password" placeholder="Ulangi password awal" class="rounded-md border-slate-300 text-sm">
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 md:col-span-2">Buat akun Admin Sistem</button>
            </form>

            <div class="space-y-3">
                @forelse ($adminAccounts as $account)
                    @include('admin.partials.account-card', [
                        'account' => $account,
                        'associationLabel' => 'Hak akses',
                        'associationName' => 'Admin Sistem',
                        'assignmentCount' => 0,
                        'canDelete' => $account->id !== auth()->id() && $adminAccountCount > 1,
                        'deleteBlockedMessage' => $account->id === auth()->id()
                            ? 'Akun Admin Sistem yang sedang digunakan tidak dapat dihapus.'
                            : 'Akun Admin Sistem terakhir tidak dapat dihapus.',
                        'units' => $units,
                        'groups' => $groups,
                    ])
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Belum ada akun Admin Sistem.</p>
                @endforelse
            </div>
        </section>

        <section class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="text-lg font-semibold text-slate-800">Akun Admin Unit Kerja</h3>
                    <p class="text-sm text-slate-500">Akun yang mengelola pengisian lembar kerja unit masing-masing.</p>
                </div>
                <span class="text-sm font-medium text-slate-500">{{ $unitAccounts->count() }} akun</span>
            </div>

            <form method="POST" action="{{ route('admin.users.store') }}" class="grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-2 lg:grid-cols-3">
                @csrf
                <input type="hidden" name="role" value="{{ \App\Models\User::ROLE_UNIT_ADMIN }}">
                <input name="name" required placeholder="Nama pengguna" class="rounded-md border-slate-300 text-sm">
                <input name="email" required type="email" placeholder="Email / username" class="rounded-md border-slate-300 text-sm">
                <select name="organization_unit_id" required class="rounded-md border-slate-300 text-sm">
                    <option value="">Pilih unit kerja</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                    @endforeach
                </select>
                <input name="password" required type="password" minlength="12" autocomplete="new-password" placeholder="Password awal (min. 12 karakter)" class="rounded-md border-slate-300 text-sm">
                <input name="password_confirmation" required type="password" minlength="12" autocomplete="new-password" placeholder="Ulangi password awal" class="rounded-md border-slate-300 text-sm">
                <button class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Buat akun unit kerja</button>
            </form>

            <div class="space-y-3">
                @forelse ($unitAccounts as $account)
                    @include('admin.partials.account-card', [
                        'account' => $account,
                        'associationLabel' => 'Unit kerja',
                        'associationName' => $account->organizationUnit?->name ?? 'Belum ditetapkan',
                        'assignmentCount' => 0,
                        'canDelete' => true,
                        'units' => $units,
                        'groups' => $groups,
                    ])
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Belum ada akun admin unit kerja.</p>
                @endforelse
            </div>
        </section>

        <section class="space-y-4 rounded-xl border border-violet-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="text-lg font-semibold text-slate-800">Akun Admin TPP (Penilai)</h3>
                    <p class="text-sm text-slate-500">Akun penilai yang dapat ditugaskan ke satu atau beberapa unit kerja.</p>
                </div>
                <span class="text-sm font-medium text-slate-500">{{ $tppAccounts->count() }} akun</span>
            </div>

            <form method="POST" action="{{ route('admin.users.store') }}" class="grid gap-3 rounded-lg bg-slate-50 p-4 md:grid-cols-2 lg:grid-cols-3">
                @csrf
                <input type="hidden" name="role" value="{{ \App\Models\User::ROLE_TPP }}">
                <input name="name" required placeholder="Nama pengguna" class="rounded-md border-slate-300 text-sm">
                <input name="email" required type="email" placeholder="Email / username" class="rounded-md border-slate-300 text-sm">
                <select name="evaluator_group_id" required class="rounded-md border-slate-300 text-sm">
                    <option value="">Pilih kelompok TPP</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}">{{ $group->name }}</option>
                    @endforeach
                </select>
                <input name="password" required type="password" minlength="12" autocomplete="new-password" placeholder="Password awal (min. 12 karakter)" class="rounded-md border-slate-300 text-sm">
                <input name="password_confirmation" required type="password" minlength="12" autocomplete="new-password" placeholder="Ulangi password awal" class="rounded-md border-slate-300 text-sm">
                <button class="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white hover:bg-violet-800">Buat akun TPP</button>
            </form>

            <div class="space-y-3">
                @forelse ($tppAccounts as $account)
                    @php($assignmentCount = max($account->assigned_evaluations_count, $account->evaluation_assignments_count))
                    @include('admin.partials.account-card', [
                        'account' => $account,
                        'associationLabel' => 'Kelompok penilai',
                        'associationName' => $account->evaluatorGroup?->name ?? 'Belum ditetapkan',
                        'assignmentCount' => $assignmentCount,
                        'canDelete' => $account->assigned_evaluations_count === 0 && $account->evaluation_assignments_count === 0,
                        'units' => $units,
                        'groups' => $groups,
                    ])
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">Belum ada akun admin TPP.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-app-layout>
