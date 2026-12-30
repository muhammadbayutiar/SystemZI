<section>
    <header>
        <h2 class="text-lg font-semibold text-slate-900">Foto profil</h2>
        <p class="mt-1 text-sm text-slate-500">Unggah foto JPG, PNG, atau WebP dengan ukuran maksimal 5 MB.</p>
    </header>

    <div class="mt-6 flex flex-col gap-5 sm:flex-row sm:items-center">
        <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-asin-green text-2xl font-bold text-white">
            @if ($user->has_profile_photo)
                <img src="{{ route('profile.photo') }}" alt="Foto profil {{ $user->name }}" class="h-full w-full object-cover">
            @else
                {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
            @endif
        </div>

        <div class="min-w-0 flex-1">
            <form method="POST" action="{{ route('profile.photo.update') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div>
                    <label for="photo" class="block text-sm font-semibold text-slate-700">Pilih foto</label>
                    <input
                        id="photo"
                        name="photo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        required
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-700 file:mr-4 file:rounded-l-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200"
                    >
                    <x-input-error class="mt-2" :messages="$errors->get('photo')" />
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <x-primary-button>Unggah foto</x-primary-button>
                    @if (session('status') === 'profile-photo-updated')
                        <p class="text-sm font-medium text-emerald-700">Foto profil berhasil diperbarui.</p>
                    @elseif (session('status') === 'profile-photo-deleted')
                        <p class="text-sm font-medium text-emerald-700">Foto profil berhasil dihapus.</p>
                    @endif
                </div>
            </form>

            @if ($user->has_profile_photo)
                <form method="POST" action="{{ route('profile.photo.delete') }}" class="mt-3">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm font-semibold text-rose-700 hover:text-rose-900">
                        Hapus foto profil
                    </button>
                </form>
            @endif
        </div>
    </div>
</section>
