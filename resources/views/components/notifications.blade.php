@auth
    @php
        $unreadNotifications = auth()->user()->unreadNotifications()->latest()->limit(5)->get();
        $unreadNotificationCount = auth()->user()->unreadNotifications()->count();
    @endphp

    <div class="relative" x-data="{ notificationsOpen: false }" @click.outside="notificationsOpen = false" @keydown.escape.window="notificationsOpen = false">
        <button
            type="button"
            @click="notificationsOpen = ! notificationsOpen"
            :aria-expanded="notificationsOpen.toString()"
            aria-controls="notification-menu"
            aria-label="Notifikasi"
            class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-transparent text-slate-500 transition hover:border-slate-200 hover:bg-slate-50 hover:text-slate-800 focus:outline-none focus:ring-2 focus:ring-asin-green/30"
        >
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M18 9a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
            </svg>
            @if ($unreadNotificationCount > 0)
                <span class="absolute right-1 top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full border-2 border-white bg-rose-500 px-1 text-[9px] font-bold leading-none text-white">
                    {{ $unreadNotificationCount > 9 ? '9+' : $unreadNotificationCount }}
                </span>
            @endif
        </button>

        <div
            id="notification-menu"
            x-show="notificationsOpen"
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="translate-y-1 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="translate-y-0 opacity-100"
            x-transition:leave-end="translate-y-1 opacity-0"
            class="absolute right-0 z-[60] mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_12px_32px_rgba(0,0,0,0.14)] sm:w-96"
            style="display: none;"
        >
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Notifikasi</h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $unreadNotificationCount > 0 ? $unreadNotificationCount.' belum dibaca' : 'Semua sudah dibaca' }}
                    </p>
                </div>
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-50 text-asin-green">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M18 9a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                    </svg>
                </span>
            </div>

            @if ($unreadNotifications->isNotEmpty())
                <div class="max-h-[min(26rem,calc(100vh-7rem))] overflow-y-auto">
                    @foreach ($unreadNotifications as $notification)
                        <div class="border-b border-slate-100 px-4 py-3.5 last:border-b-0 hover:bg-slate-50/70">
                            <div class="flex items-start gap-3">
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-asin-green"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-left text-sm leading-5 text-slate-700">
                                        {{ $notification->data['message'] ?? 'Ada perubahan pada penugasan penilaian Anda.' }}
                                    </p>
                                    <p class="mt-1.5 text-[11px] font-medium text-slate-400">{{ $notification->created_at->diffForHumans() }}</p>
                                    <form class="mt-2" method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="text-xs font-semibold text-asin-blue transition hover:text-asin-green focus:outline-none focus:underline">
                                            Tandai dibaca
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($unreadNotificationCount > $unreadNotifications->count())
                    <p class="border-t border-slate-100 bg-slate-50 px-4 py-2.5 text-center text-xs font-medium text-slate-500">
                        Menampilkan {{ $unreadNotifications->count() }} notifikasi terbaru
                    </p>
                @endif
            @else
                <div class="px-5 py-9 text-center">
                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M18 9a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                        </svg>
                    </span>
                    <p class="mt-3 text-sm font-semibold text-slate-700">Tidak ada notifikasi baru</p>
                    <p class="mt-1 text-xs text-slate-500">Notifikasi terbaru akan muncul di sini.</p>
                </div>
            @endif
        </div>
    </div>
@endauth
