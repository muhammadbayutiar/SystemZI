<header class="fixed inset-x-0 top-0 z-40 h-16 border-b border-slate-200 bg-white">
    <div class="flex h-full items-center justify-between gap-4 px-4 sm:px-6">
        <div class="flex min-w-0 items-center gap-3">
            <button
                type="button"
                @click="sidebarOpen = ! sidebarOpen"
                class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-asin-green md:hidden"
                aria-label="Buka navigasi"
                :aria-expanded="sidebarOpen.toString()"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>

            <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center bg-white p-0.5">
                    <x-application-logo class="h-full w-full" />
                </span>
                <span class="hidden min-w-0 sm:block">
                    <span class="block truncate text-sm font-bold tracking-tight text-slate-900">Zona Integritas</span>
                    <span class="block text-[11px] font-medium text-slate-500">Sistem Evaluasi</span>
                </span>
            </a>
        </div>

        <div class="flex items-center gap-2 sm:gap-3">
            @include('components.notifications')
            <span class="hidden text-right sm:block">
                <span class="block max-w-48 truncate text-sm font-semibold text-slate-800">{{ Auth::user()->name }}</span>
                <span class="block text-xs text-slate-500">{{ Auth::user()->email }}</span>
            </span>
            <x-dropdown align="right" width="48">
                <x-slot name="trigger">
                    <button class="flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-2.5 text-sm font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-asin-green/30">
                        @if (Auth::user()->has_profile_photo)
                            <img src="{{ route('profile.photo') }}" alt="" class="h-7 w-7 rounded-full object-cover">
                        @else
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-asin-green text-xs font-bold text-white">
                                {{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}
                            </span>
                        @endif
                        <svg class="h-4 w-4 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.09 1.03l-4.25 4.5a.75.75 0 01-1.09 0l-4.25-4.5a.75.75 0 01.02-1.05z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </x-slot>

                <x-slot name="content">
                    <div class="border-b border-slate-100 px-4 py-3 sm:hidden">
                        <p class="truncate text-sm font-semibold text-slate-800">{{ Auth::user()->name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ Auth::user()->email }}</p>
                    </div>
                    <x-dropdown-link :href="route('profile.edit')">
                        {{ __('Profile') }}
                    </x-dropdown-link>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-dropdown-link :href="route('logout')" class="text-rose-600 hover:bg-rose-50 hover:text-rose-700 focus:bg-rose-50 focus:text-rose-700"
                                onclick="event.preventDefault(); this.closest('form').submit();">
                            {{ __('Log Out') }}
                        </x-dropdown-link>
                    </form>
                </x-slot>
            </x-dropdown>
        </div>
    </div>
</header>

<div
    x-show="sidebarOpen"
    x-transition.opacity
    class="fixed inset-0 z-40 bg-slate-950/40 md:hidden"
    @click="sidebarOpen = false"
    aria-hidden="true"
    style="display: none;"
></div>

<aside
    class="fixed bottom-0 left-0 top-16 z-50 flex w-[260px] flex-col border-r border-slate-200 bg-white transition-all duration-300 ease-in-out md:z-30"
    :class="[
        sidebarCollapsed ? 'md:w-20' : 'md:w-[260px]',
        sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'
    ]"
    aria-label="Navigasi utama"
>
    <div class="flex-1 overflow-y-auto px-3 py-5">
        <p x-show="!sidebarCollapsed || sidebarOpen" class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Menu utama</p>
        <nav class="space-y-1">
            <a href="{{ route('dashboard') }}" @click="sidebarOpen = false" title="Dashboard"
                class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('dashboard', 'unit.worksheets.dashboard', 'tpp.evaluations.dashboard') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('dashboard', 'unit.worksheets.dashboard', 'tpp.evaluations.dashboard') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M3.75 10.5 12 3.75l8.25 6.75v9a.75.75 0 01-.75.75h-5.25v-6h-4.5v6H4.5a.75.75 0 01-.75-.75v-9z" />
                </svg>
                <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Dashboard</span>
            </a>

            @if (Auth::user()->hasRole(\App\Models\User::ROLE_TPP))
                <a href="{{ route('tpp.results.index') }}" @click="sidebarOpen = false" title="Hasil Penilaian"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('tpp.results.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('tpp.results.*') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M4 19.25h16M6.5 16V9.5m5 6.5V4.75m5 11.25v-4.5" />
                    </svg>
                    <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Hasil Penilaian</span>
                </a>
                <a href="{{ route('tpp.evaluations.index') }}" @click="sidebarOpen = false" title="Penilaian Unit Kerja"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('tpp.evaluations.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('tpp.evaluations.*') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M7 3.75h7l4 4v12.5H7a2 2 0 01-2-2v-12.5a2 2 0 012-2zM14 4v4h4M8.5 12h7m-7 3.5h7" />
                    </svg>
                    <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Penilaian Unit Kerja</span>
                </a>
            @endif

            @if (Auth::user()->hasRole(\App\Models\User::ROLE_UNIT_ADMIN))
                <a href="{{ route('unit.worksheets.index') }}" @click="sidebarOpen = false" title="Lembar Kerja"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('unit.worksheets.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('unit.worksheets.*') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M5 5.75A1.75 1.75 0 016.75 4H20v14H6.75A1.75 1.75 0 005 19.75v-14zM5 17.5c0-.97.78-1.75 1.75-1.75H20" />
                    </svg>
                    <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Lembar Kerja</span>
                </a>
            @endif

            @if (Auth::user()->hasRole(\App\Models\User::ROLE_ADMIN))
                <div x-show="!sidebarCollapsed || sidebarOpen" class="mb-2 mt-6 px-3 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Administrasi</div>
                <a href="{{ route('admin.index') }}" @click="sidebarOpen = false" title="Master Data"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.index') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.index') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M4 5.75A1.75 1.75 0 015.75 4H18a2 2 0 012 2v12a2 2 0 01-2 2H5.75A1.75 1.75 0 014 18.25v-12.5zM8 8h8m-8 4h8m-8 4h4" />
                    </svg>
                    <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Master Data</span>
                </a>
                <a href="{{ route('admin.structure.index') }}" @click="sidebarOpen = false" title="Control Unit dan Kedeputian"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.structure.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.structure.*') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 4v4m0 0H6m6 0h6M6 8v3m12-3v3M6 11h12M6 11v3m12-3v3M6 14h12M6 14v4m12-4v4M4 18h4m8 0h4" />
                    </svg>
                    <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Unit &amp; Kedeputian</span>
                </a>
                <a href="{{ route('admin.accounts.index') }}" @click="sidebarOpen = false" title="Control Akun"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('admin.accounts.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                    <svg class="h-5 w-5 shrink-0 {{ request()->routeIs('admin.accounts.*') ? 'text-asin-green' : 'text-slate-400 group-hover:text-slate-600' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M16 19v-1.5a4 4 0 00-4-4H8a4 4 0 00-4 4V19m12-11a3 3 0 11-6 0 3 3 0 016 0zm2.5 2a3 3 0 010 5.8M20 19v-1.5a4 4 0 00-2.5-3.7" />
                    </svg>
                    <span x-show="!sidebarCollapsed || sidebarOpen" class="truncate">Control Akun</span>
                </a>
            @endif
        </nav>
    </div>

    <div class="border-t border-slate-200 p-3">
        <button
            type="button"
            @click="sidebarCollapsed = ! sidebarCollapsed; localStorage.setItem('sidebar-collapsed', sidebarCollapsed)"
            class="hidden w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 md:flex"
            :class="sidebarCollapsed ? 'justify-center' : ''"
            :aria-label="sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'"
        >
            <svg class="h-5 w-5 shrink-0 transition-transform" :class="sidebarCollapsed ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m14.5 5-7 7 7 7" />
            </svg>
            <span x-show="!sidebarCollapsed">Ciutkan menu</span>
        </button>
        <a href="{{ route('profile.edit') }}" @click="sidebarOpen = false" title="Pengaturan profil"
            class="mt-1 flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
            :class="sidebarCollapsed ? 'md:justify-center' : ''">
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 15.25a3.25 3.25 0 100-6.5 3.25 3.25 0 000 6.5zM19.4 15a1.7 1.7 0 00.34 1.88l.06.06-1.6 2.77-.08-.02a1.7 1.7 0 00-1.77.42l-.06.06h-3.2l-.04-.08a1.7 1.7 0 00-1.5-1.05h-.08l-2.77-1.6.02-.08a1.7 1.7 0 00-.42-1.77l-.06-.06v-3.2l.08-.04a1.7 1.7 0 001.05-1.5v-.08l1.6-2.77.08.02a1.7 1.7 0 001.77-.42l.06-.06h3.2l.04.08a1.7 1.7 0 001.5 1.05h.08l2.77 1.6-.02.08a1.7 1.7 0 00.42 1.77l.06.06V15z" />
            </svg>
            <span x-show="!sidebarCollapsed || sidebarOpen">Pengaturan profil</span>
        </a>
    </div>
</aside>
