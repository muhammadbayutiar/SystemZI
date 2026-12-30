<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function photo(Request $request): Response
    {
        $user = $request->user();
        $photo = $user->profilePhotoRecord()->first();
        if ($photo !== null) {
            return response($photo->decodedContents())
                ->header('Content-Type', $photo->mime_type)
                ->header('Cache-Control', 'private, no-store');
        }

        $path = $user->profile_photo_path;
        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);
        return response()->file(Storage::disk('local')->path($path));
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $oldPath = $user->profile_photo_path;
        $photo = $validated['photo'];
        DB::transaction(function () use ($user, $photo): void {
            $user->profilePhotoRecord()->updateOrCreate([], [
                'contents' => base64_encode($photo->get()),
                'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
            ]);
            $user->forceFill(['profile_photo_path' => null])->save();
        });

        if ($oldPath !== null && Storage::disk('local')->exists($oldPath) && ! Storage::disk('local')->delete($oldPath)) {
            report(new \RuntimeException('Foto profil lama gagal dihapus setelah foto baru disimpan.'));
        }

        return Redirect::route('profile.edit')->with('status', 'profile-photo-updated');
    }

    public function deletePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $path = $user->profile_photo_path;
        if ($path !== null && Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
            throw ValidationException::withMessages([
                'photo' => 'Foto profil gagal dihapus. Silakan coba kembali.',
            ]);
        }

        DB::transaction(function () use ($user): void {
            $user->profilePhotoRecord()->delete();
            $user->forceFill(['profile_photo_path' => null])->save();
        });

        return Redirect::route('profile.edit')->with('status', 'profile-photo-deleted');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
