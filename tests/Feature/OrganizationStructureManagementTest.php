<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCycle;
use App\Models\EvaluatorGroup;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationStructureManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_delete_units_and_kedeputian_separately(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.structure.index'))
            ->assertOk()
            ->assertSee('Control Unit dan Kedeputian')
            ->assertSee('Unit Kerja')
            ->assertSee('Kedeputian / Kelompok TPP')
            ->assertSee('Control Unit dan Kedeputian');

        $this->post(route('admin.structure.units.store'), [
            'code' => 'UNIT-BARU',
            'name' => 'Unit Baru',
            'is_active' => 1,
        ])->assertRedirect(route('admin.structure.index'));

        $unit = OrganizationUnit::query()->where('code', 'UNIT-BARU')->firstOrFail();
        $this->patch(route('admin.structure.units.update', $unit), [
            'code' => 'UNIT-EDIT',
            'name' => 'Unit Diperbarui',
            'is_active' => 0,
        ])->assertRedirect(route('admin.structure.index'));

        $unit->refresh();
        $this->assertSame('UNIT-EDIT', $unit->code);
        $this->assertSame('Unit Diperbarui', $unit->name);
        $this->assertFalse($unit->is_active);

        $this->delete(route('admin.structure.units.destroy', $unit))
            ->assertRedirect(route('admin.structure.index'));
        $this->assertDatabaseMissing('organization_units', ['id' => $unit->id]);

        $this->post(route('admin.structure.groups.store'), [
            'code' => 'DEP-BARU',
            'name' => 'Kedeputian Baru',
            'is_active' => 1,
        ])->assertRedirect(route('admin.structure.index'));

        $group = EvaluatorGroup::query()->where('code', 'DEP-BARU')->firstOrFail();
        $this->get(route('admin.structure.index'))
            ->assertOk()
            ->assertSee('Tambah kedeputian')
            ->assertSee('Ubah data kedeputian')
            ->assertSee('Simpan perubahan');

        $this->patch(route('admin.structure.groups.update', $group), [
            'code' => 'DEP-EDIT',
            'name' => 'Kedeputian Diperbarui',
            'is_active' => 0,
        ])->assertRedirect(route('admin.structure.index'));

        $group->refresh();
        $this->assertSame('DEP-EDIT', $group->code);
        $this->assertSame('Kedeputian Diperbarui', $group->name);
        $this->assertFalse($group->is_active);

        $this->delete(route('admin.structure.groups.destroy', $group))
            ->assertRedirect(route('admin.structure.index'));
        $this->assertDatabaseMissing('evaluator_groups', ['id' => $group->id]);
    }

    public function test_cannot_delete_units_or_kedeputian_with_related_evaluation_or_tpp_accounts(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-TERPAKAI',
            'name' => 'Unit Terpakai',
        ]);
        $group = EvaluatorGroup::query()->create([
            'code' => 'DEP-TERPAKAI',
            'name' => 'Kedeputian Terpakai',
        ]);
        $replacementGroup = EvaluatorGroup::query()->create([
            'code' => 'DEP-PENGGANTI',
            'name' => 'Kedeputian Pengganti',
        ]);
        $tpp = User::factory()->create([
            'role' => User::ROLE_TPP,
            'evaluator_group_id' => $group->id,
        ]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'LKE ZI',
            'status' => 'active',
        ]);
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $tpp->id,
        ]);
        $assignment = EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $tpp->id,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.structure.index'))
            ->delete(route('admin.structure.units.destroy', $unit))
            ->assertRedirect(route('admin.structure.index'))
            ->assertSessionHasErrors('unit');

        $this->from(route('admin.structure.index'))
            ->delete(route('admin.structure.groups.destroy', $group))
            ->assertRedirect(route('admin.structure.index'))
            ->assertSessionHasErrors('group');

        $this->patch(route('admin.accounts.update', $tpp), [
            'name' => $tpp->name,
            'email' => $tpp->email,
            'evaluator_group_id' => $replacementGroup->id,
        ])->assertRedirect(route('admin.accounts.index'));

        $tpp->refresh();
        $this->assertSame($replacementGroup->id, $tpp->evaluator_group_id);
        $this->delete(route('admin.structure.groups.destroy', $group))
            ->assertRedirect(route('admin.structure.index'));

        $this->assertDatabaseHas('evaluations', ['id' => $evaluation->id]);
        $this->assertDatabaseHas('evaluation_assignments', ['id' => $assignment->id]);
        $this->assertDatabaseHas('organization_units', ['id' => $unit->id]);
        $this->assertDatabaseMissing('evaluator_groups', ['id' => $group->id]);
    }

    public function test_non_admin_cannot_manage_organization_structure(): void
    {
        $unitAdmin = User::factory()->create(['role' => User::ROLE_UNIT_ADMIN]);

        $this->actingAs($unitAdmin)
            ->get(route('admin.structure.index'))
            ->assertForbidden();
    }
}
