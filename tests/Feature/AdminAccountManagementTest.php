<?php

namespace Tests\Feature;

use App\Models\EvaluationAssignment;
use App\Models\EvaluationCycle;
use App\Models\EvaluatorGroup;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_separate_unit_and_tpp_account_lists(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unitAdmin = User::factory()->create([
            'name' => 'Admin Unit Contoh',
            'email' => 'unit-control@example.test',
            'role' => User::ROLE_UNIT_ADMIN,
        ]);
        $tpp = User::factory()->create([
            'name' => 'Penilai Contoh',
            'email' => 'tpp-control@example.test',
            'role' => User::ROLE_TPP,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.accounts.index'));

        $response->assertOk()
            ->assertSee('Akun Admin Unit Kerja')
            ->assertSee('Akun Admin TPP (Penilai)')
            ->assertSee($unitAdmin->email)
            ->assertSee($tpp->email)
            ->assertSee('Password akun disimpan dalam bentuk hash');
    }

    public function test_account_control_shows_profile_photos_and_initials_for_accounts_without_photos(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $withPhoto = User::factory()->create([
            'name' => 'Akun Berfoto',
            'role' => User::ROLE_UNIT_ADMIN,
        ]);
        $withPhoto->profilePhotoRecord()->create([
            'contents' => base64_encode('fake image contents'),
            'mime_type' => 'image/jpeg',
        ]);
        $withoutPhoto = User::factory()->create([
            'name' => 'Akun Tanpa Foto',
            'role' => User::ROLE_TPP,
            'profile_photo_path' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.accounts.index'))
            ->assertOk()
            ->assertSee(route('admin.accounts.photo', $withPhoto), false)
            ->assertSee('aria-label="Inisial Akun Tanpa Foto"', false);

        $this->get(route('admin.accounts.photo', $withPhoto))
            ->assertOk()
            ->assertHeader('content-type', 'image/jpeg')
            ->assertContent('fake image contents');
    }

    public function test_non_admin_cannot_view_another_accounts_profile_photo(): void
    {
        $unitAdmin = User::factory()->create(['role' => User::ROLE_UNIT_ADMIN]);
        $account = User::factory()->create(['role' => User::ROLE_TPP]);

        $this->actingAs($unitAdmin)
            ->get(route('admin.accounts.photo', $account))
            ->assertForbidden();
    }

    public function test_admin_can_create_update_reset_and_delete_an_unassigned_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-A',
            'name' => 'Unit A',
        ]);
        $otherUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-A2',
            'name' => 'Unit A2',
        ]);
        $group = EvaluatorGroup::query()->create([
            'code' => 'TPP-A',
            'name' => 'Kelompok TPP A',
        ]);
        $otherGroup = EvaluatorGroup::query()->create([
            'code' => 'TPP-A2',
            'name' => 'Kelompok TPP A2',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.accounts.index'))
            ->post(route('admin.users.store'), [
                'name' => 'Admin Baru',
                'email' => 'new-unit@example.test',
                'role' => User::ROLE_UNIT_ADMIN,
                'organization_unit_id' => $unit->id,
                'password' => 'InitialPassword-123',
                'password_confirmation' => 'InitialPassword-123',
            ])
            ->assertRedirect(route('admin.accounts.index'));

        $this->from(route('admin.accounts.index'))
            ->post(route('admin.users.store'), [
                'name' => 'Penilai Baru',
                'email' => 'new-tpp@example.test',
                'role' => User::ROLE_TPP,
                'evaluator_group_id' => $group->id,
                'password' => 'InitialPassword-456',
                'password_confirmation' => 'InitialPassword-456',
            ])
            ->assertRedirect(route('admin.accounts.index'));

        $account = User::query()->where('email', 'new-unit@example.test')->firstOrFail();
        $tppAccount = User::query()->where('email', 'new-tpp@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('InitialPassword-123', $account->password));
        $this->assertSame($group->id, $tppAccount->evaluator_group_id);
        $this->assertNull($tppAccount->organization_unit_id);

        $this->patch(route('admin.accounts.update', $account), [
            'name' => 'Admin Unit Diperbarui',
            'email' => 'updated-unit@example.test',
            'organization_unit_id' => $otherUnit->id,
        ])->assertRedirect(route('admin.accounts.index'));

        $this->patch(route('admin.accounts.update', $tppAccount), [
            'name' => $tppAccount->name,
            'email' => $tppAccount->email,
            'evaluator_group_id' => $otherGroup->id,
        ])->assertRedirect(route('admin.accounts.index'));

        $this->put(route('admin.accounts.password', $account), [
            'password' => 'ReplacementPassword-456',
            'password_confirmation' => 'ReplacementPassword-456',
        ])->assertRedirect(route('admin.accounts.index'));

        $account->refresh();
        $this->assertSame('Admin Unit Diperbarui', $account->name);
        $this->assertSame('updated-unit@example.test', $account->email);
        $this->assertSame($otherUnit->id, $account->organization_unit_id);
        $this->assertTrue(Hash::check('ReplacementPassword-456', $account->password));
        $this->assertSame($otherGroup->id, $tppAccount->fresh()->evaluator_group_id);

        $this->delete(route('admin.accounts.destroy', $account))
            ->assertRedirect(route('admin.accounts.index'));
        $this->assertDatabaseMissing('users', ['id' => $account->id]);
    }

    public function test_admin_can_create_update_and_delete_another_admin_system_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->from(route('admin.accounts.index'))
            ->post(route('admin.users.store'), [
                'name' => 'Admin Sistem Baru',
                'email' => 'admin-new@example.test',
                'role' => User::ROLE_ADMIN,
                'password' => 'InitialAdminPassword-123',
                'password_confirmation' => 'InitialAdminPassword-123',
            ])
            ->assertRedirect(route('admin.accounts.index'));

        $newAdmin = User::query()->where('email', 'admin-new@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $newAdmin->role);
        $this->assertNull($newAdmin->organization_unit_id);
        $this->assertNull($newAdmin->evaluator_group_id);

        $this->get(route('admin.accounts.index'))
            ->assertOk()
            ->assertSee('Akun Admin Sistem')
            ->assertSee('admin-new@example.test')
            ->assertSee('Buat akun Admin Sistem');

        $this->patch(route('admin.accounts.update', $newAdmin), [
            'name' => 'Admin Sistem Diperbarui',
            'email' => 'admin-updated@example.test',
        ])->assertRedirect(route('admin.accounts.index'));

        $this->put(route('admin.accounts.password', $newAdmin), [
            'password' => 'ReplacementAdminPassword-456',
            'password_confirmation' => 'ReplacementAdminPassword-456',
        ])->assertRedirect(route('admin.accounts.index'));

        $newAdmin->refresh();
        $this->assertSame('Admin Sistem Diperbarui', $newAdmin->name);
        $this->assertSame('admin-updated@example.test', $newAdmin->email);
        $this->assertTrue(Hash::check('ReplacementAdminPassword-456', $newAdmin->password));

        $this->delete(route('admin.accounts.destroy', $newAdmin))
            ->assertRedirect(route('admin.accounts.index'));
        $this->assertDatabaseMissing('users', ['id' => $newAdmin->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_cannot_delete_its_own_system_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->from(route('admin.accounts.index'))
            ->delete(route('admin.accounts.destroy', $admin))
            ->assertRedirect(route('admin.accounts.index'))
            ->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_tpp_account_with_assignments_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $tpp = User::factory()->create(['role' => User::ROLE_TPP]);
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-B',
            'name' => 'Unit B',
        ]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'LKE ZI',
            'status' => 'active',
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $tpp->id,
        ]);

        $this->actingAs($admin)
            ->from(route('admin.accounts.index'))
            ->delete(route('admin.accounts.destroy', $tpp))
            ->assertRedirect(route('admin.accounts.index'))
            ->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', ['id' => $tpp->id]);
    }

    public function test_non_admin_cannot_access_account_management(): void
    {
        $unitAdmin = User::factory()->create(['role' => User::ROLE_UNIT_ADMIN]);

        $this->actingAs($unitAdmin)
            ->get(route('admin.accounts.index'))
            ->assertForbidden();
    }
}
