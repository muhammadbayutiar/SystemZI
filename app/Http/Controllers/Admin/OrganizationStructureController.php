<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvaluationAssignment;
use App\Models\EvaluatorGroup;
use App\Models\OrganizationUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrganizationStructureController extends Controller
{
    public function index(): View
    {
        return view('admin.organization-structure', [
            'units' => OrganizationUnit::query()
                ->withCount(['users', 'evaluations', 'assignments'])
                ->orderBy('name')
                ->get(),
            'groups' => EvaluatorGroup::query()
                ->withCount('users')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:organization_units,code'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        OrganizationUnit::query()->create($validated);

        return redirect()->route('admin.structure.index')->with('status', 'Unit kerja berhasil ditambahkan.');
    }

    public function updateUnit(Request $request, OrganizationUnit $unit): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('organization_units', 'code')->ignore($unit->id)],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        $unit->update($validated);

        return redirect()->route('admin.structure.index')->with('status', 'Data unit kerja berhasil diperbarui.');
    }

    public function destroyUnit(OrganizationUnit $unit): RedirectResponse
    {
        if (
            $unit->users()->exists()
            || $unit->evaluations()->exists()
            || EvaluationAssignment::query()->where('organization_unit_id', $unit->id)->exists()
        ) {
            throw ValidationException::withMessages([
                'unit' => 'Unit kerja masih memiliki akun, penilaian, atau penugasan. Nonaktifkan unit jika tidak digunakan lagi.',
            ]);
        }

        $unit->delete();

        return redirect()->route('admin.structure.index')->with('status', 'Unit kerja berhasil dihapus.');
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:evaluator_groups,code'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        EvaluatorGroup::query()->create($validated);

        return redirect()->route('admin.structure.index')->with('status', 'Kedeputian berhasil ditambahkan.');
    }

    public function updateGroup(Request $request, EvaluatorGroup $group): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('evaluator_groups', 'code')->ignore($group->id)],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        $group->update($validated);

        return redirect()->route('admin.structure.index')->with('status', 'Data kedeputian berhasil diperbarui.');
    }

    public function destroyGroup(EvaluatorGroup $group): RedirectResponse
    {
        if ($group->users()->exists()) {
            throw ValidationException::withMessages([
                'group' => 'Kedeputian masih digunakan oleh akun TPP. Pindahkan akun tersebut sebelum menghapus kedeputian.',
            ]);
        }

        $group->delete();

        return redirect()->route('admin.structure.index')->with('status', 'Kedeputian berhasil dihapus.');
    }
}
