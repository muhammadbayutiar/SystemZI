<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvaluationAssignment;
use App\Models\EvaluatorGroup;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\View\View;

class AccountManagementController extends Controller
{
    public function photo(User $user): Response
    {
        $this->ensureManagedAccount($user);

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

    public function index(): View
    {
        $adminAccounts = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->withExists('profilePhotoRecord')
            ->orderBy('name')
            ->get();

        return view('admin.accounts', [
            'adminAccounts' => $adminAccounts,
            'adminAccountCount' => $adminAccounts->count(),
            'unitAccounts' => User::query()
                ->where('role', User::ROLE_UNIT_ADMIN)
                ->with('organizationUnit')
                ->withExists('profilePhotoRecord')
                ->orderBy('name')
                ->get(),
            'tppAccounts' => User::query()
                ->where('role', User::ROLE_TPP)
                ->with('evaluatorGroup')
                ->withCount(['assignedEvaluations', 'evaluationAssignments'])
                ->withExists('profilePhotoRecord')
                ->orderBy('name')
                ->get(),
            'units' => OrganizationUnit::query()->orderBy('name')->get(),
            'groups' => EvaluatorGroup::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureManagedAccount($user);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ];
        if ($user->role === User::ROLE_UNIT_ADMIN) {
            $rules['organization_unit_id'] = ['required', 'exists:organization_units,id'];
        } elseif ($user->role === User::ROLE_TPP) {
            $rules['evaluator_group_id'] = ['required', 'exists:evaluator_groups,id'];
        }

        $validated = $request->validate($rules);

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);
        if ($user->role === User::ROLE_UNIT_ADMIN) {
            $user->organization_unit_id = $validated['organization_unit_id'];
        } elseif ($user->role === User::ROLE_TPP) {
            $user->evaluator_group_id = $validated['evaluator_group_id'];
        }
        $user->save();

        return redirect()->route('admin.accounts.index')->with('status', 'Data akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $this->ensureManagedAccount($user);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => str()->random(60),
        ])->save();

        return redirect()->route('admin.accounts.index')->with(
            'status',
            'Password akun berhasil direset. Berikan password baru secara aman kepada pengguna.',
        );
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureManagedAccount($user);

        if ($user->role === User::ROLE_ADMIN) {
            if ((int) $request->user()->id === (int) $user->id) {
                throw ValidationException::withMessages([
                    'account' => 'Anda tidak dapat menghapus akun Admin Sistem yang sedang digunakan.',
                ]);
            }

            if (User::query()->where('role', User::ROLE_ADMIN)->count() <= 1) {
                throw ValidationException::withMessages([
                    'account' => 'Akun Admin Sistem terakhir tidak dapat dihapus.',
                ]);
            }
        }

        if (
            $user->role === User::ROLE_TPP
            && (
                $user->assignedEvaluations()->exists()
                || EvaluationAssignment::query()->where('evaluator_user_id', $user->id)->exists()
            )
        ) {
            throw ValidationException::withMessages([
                'account' => 'Akun TPP masih memiliki penugasan. Alihkan penugasan ke TPP lain sebelum menghapus akun ini.',
            ]);
        }

        $user->delete();

        return redirect()->route('admin.accounts.index')->with('status', 'Akun berhasil dihapus.');
    }

    private function ensureManagedAccount(User $user): void
    {
        abort_unless(in_array($user->role, [
            User::ROLE_ADMIN,
            User::ROLE_UNIT_ADMIN,
            User::ROLE_TPP,
        ], true), 404);
    }
}
