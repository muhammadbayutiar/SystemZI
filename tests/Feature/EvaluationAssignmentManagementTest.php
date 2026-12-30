<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use App\Models\EvaluationResponse;
use App\Models\EvaluationResponseChange;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\AssignmentChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvaluationAssignmentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_must_confirm_reassignment_of_work_in_progress_and_allows_a_clean_restart(): void
    {
        $scenario = $this->createAssignmentScenario(Evaluation::STATUS_UNIT_SUBMITTED);
        $response = EvaluationResponse::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'unit_answer' => 'Jawaban lama',
        ]);
        EvaluationResponseChange::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'evaluation_response_id' => $response->id,
            'actor_user_id' => $scenario['unitAdmin']->id,
            'field' => 'unit_answer',
            'old_value' => null,
            'new_value' => 'Jawaban lama',
        ]);

        $this->actingAs($scenario['admin'])
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Sudah ada pengerjaan')
            ->assertSee('Ubah penugasan');

        $this->from(route('admin.index'))
            ->patch(route('admin.assignments.update', $scenario['assignment']), [
                'evaluation_cycle_id' => $scenario['targetCycle']->id,
                'organization_unit_id' => $scenario['targetUnit']->id,
                'evaluator_user_id' => $scenario['newTpp']->id,
            ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('confirm_reset');

        $this->assertDatabaseHas('evaluation_responses', ['id' => $response->id]);
        $this->assertDatabaseHas('evaluation_assignments', [
            'id' => $scenario['assignment']->id,
            'evaluator_user_id' => $scenario['oldTpp']->id,
        ]);

        $this->patch(route('admin.assignments.update', $scenario['assignment']), [
            'evaluation_cycle_id' => $scenario['targetCycle']->id,
            'organization_unit_id' => $scenario['targetUnit']->id,
            'evaluator_user_id' => $scenario['newTpp']->id,
            'confirm_reset' => 1,
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseMissing('evaluations', ['id' => $scenario['evaluation']->id]);
        $updatedAssignment = $scenario['assignment']->fresh();
        $this->assertSame($scenario['targetCycle']->id, $updatedAssignment->evaluation_cycle_id);
        $this->assertSame($scenario['targetUnit']->id, $updatedAssignment->organization_unit_id);
        $this->assertDatabaseHas('evaluation_assignments', [
            'id' => $scenario['assignment']->id,
            'evaluator_user_id' => $scenario['newTpp']->id,
        ]);
        $targetEvaluation = Evaluation::query()
            ->where('evaluation_cycle_id', $scenario['targetCycle']->id)
            ->where('organization_unit_id', $scenario['targetUnit']->id)
            ->firstOrFail();
        $this->assertSame(Evaluation::STATUS_DRAFT, $targetEvaluation->status);
        $this->assertSame($scenario['newTpp']->id, $targetEvaluation->evaluator_user_id);
        $this->assertDatabaseMissing('evaluation_responses', ['id' => $response->id]);
        $this->assertDatabaseMissing('evaluation_response_changes', ['evaluation_id' => $scenario['evaluation']->id]);

        foreach ([$scenario['unitAdmin'], $scenario['targetUnitAdmin'], $scenario['oldTpp'], $scenario['newTpp']] as $recipient) {
            $this->assertDatabaseHas('notifications', [
                'notifiable_id' => $recipient->id,
                'notifiable_type' => User::class,
                'type' => AssignmentChangedNotification::class,
            ]);
        }

        $unitNotification = $scenario['unitAdmin']->notifications()->firstOrFail();
        $this->actingAs($scenario['unitAdmin'])
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Isian pada lembar kerja terdampak telah direset');
        $this->patch(route('notifications.read', $unitNotification->id))->assertRedirect();
        $this->assertNotNull($unitNotification->fresh()->read_at);
    }

    public function test_admin_can_confirm_deleting_an_in_progress_assignment_and_its_worksheet(): void
    {
        $scenario = $this->createAssignmentScenario(Evaluation::STATUS_UNIT_SUBMITTED);
        $response = EvaluationResponse::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'unit_answer' => 'Jawaban yang akan dihapus',
        ]);

        $this->actingAs($scenario['admin'])
            ->from(route('admin.index'))
            ->delete(route('admin.assignments.destroy', $scenario['assignment']))
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('confirm_reset');

        $this->delete(route('admin.assignments.destroy', $scenario['assignment']), [
            'confirm_reset' => 1,
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseMissing('evaluation_assignments', ['id' => $scenario['assignment']->id]);
        $this->assertDatabaseMissing('evaluations', ['id' => $scenario['evaluation']->id]);
        $this->assertDatabaseMissing('evaluation_responses', ['id' => $response->id]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $scenario['unitAdmin']->id,
            'notifiable_type' => User::class,
            'type' => AssignmentChangedNotification::class,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $scenario['oldTpp']->id,
            'notifiable_type' => User::class,
            'type' => AssignmentChangedNotification::class,
        ]);
    }

    public function test_finalized_assignments_cannot_be_updated_but_can_be_deleted_from_all_roles(): void
    {
        $scenario = $this->createAssignmentScenario(Evaluation::STATUS_FINAL);
        $response = EvaluationResponse::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'unit_answer' => 'Jawaban final unit',
            'tpp_answer' => 'Jawaban final TPP',
        ]);
        $change = EvaluationResponseChange::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'evaluation_response_id' => $response->id,
            'actor_user_id' => $scenario['admin']->id,
            'field' => 'tpp_answer',
            'old_value' => null,
            'new_value' => 'Jawaban final TPP',
        ]);

        $this->actingAs($scenario['admin'])
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Lembar kerja final')
            ->assertSee('dapat dihapus oleh admin')
            ->assertDontSee('Ubah penugasan')
            ->assertSee(route('admin.assignments.destroy', $scenario['assignment']));

        $this->patch(route('admin.assignments.update', $scenario['assignment']), [
            'evaluation_cycle_id' => $scenario['cycle']->id,
            'organization_unit_id' => $scenario['unit']->id,
            'evaluator_user_id' => $scenario['newTpp']->id,
        ])->assertStatus(409);

        $this->assertDatabaseHas('evaluation_assignments', [
            'id' => $scenario['assignment']->id,
            'evaluator_user_id' => $scenario['oldTpp']->id,
        ]);

        $this->from(route('admin.index'))
            ->delete(route('admin.assignments.destroy', $scenario['assignment']))
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('confirm_reset');

        $this->delete(route('admin.assignments.destroy', $scenario['assignment']), [
            'confirm_reset' => 1,
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseMissing('evaluation_assignments', ['id' => $scenario['assignment']->id]);
        $this->assertDatabaseMissing('evaluations', ['id' => $scenario['evaluation']->id]);
        $this->assertDatabaseMissing('evaluation_responses', ['id' => $response->id]);
        $this->assertDatabaseMissing('evaluation_response_changes', ['id' => $change->id]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $scenario['unitAdmin']->id,
            'notifiable_type' => User::class,
            'type' => AssignmentChangedNotification::class,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $scenario['oldTpp']->id,
            'notifiable_type' => User::class,
            'type' => AssignmentChangedNotification::class,
        ]);

        $this->actingAs($scenario['unitAdmin'])
            ->get(route('unit.worksheets.index'))
            ->assertOk()
            ->assertSee('0 lembar');

        $this->actingAs($scenario['oldTpp'])
            ->get(route('tpp.evaluations.index'))
            ->assertOk()
            ->assertSee('Belum ada unit kerja yang ditugaskan kepada Anda.');

        $this->actingAs($scenario['admin'])
            ->get(route('admin.index'))
            ->assertOk()
            ->assertDontSee(route('admin.assignments.destroy', $scenario['assignment']));
    }

    public function test_existing_assignment_cannot_be_overwritten_through_the_create_form(): void
    {
        $scenario = $this->createAssignmentScenario();

        $this->actingAs($scenario['admin'])
            ->from(route('admin.index'))
            ->post(route('admin.assignments.store'), [
                'evaluation_cycle_id' => $scenario['cycle']->id,
                'organization_unit_id' => $scenario['unit']->id,
                'evaluator_user_id' => $scenario['newTpp']->id,
            ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('organization_unit_id');

        $this->assertDatabaseHas('evaluation_assignments', [
            'id' => $scenario['assignment']->id,
            'evaluator_user_id' => $scenario['oldTpp']->id,
        ]);
    }

    public function test_admin_can_update_deadlines_without_resetting_work_and_tpp_deadline_requires_unit_submission(): void
    {
        $scenario = $this->createAssignmentScenario();
        $response = EvaluationResponse::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'unit_answer' => 'Isian yang harus tetap tersimpan',
        ]);

        $this->actingAs($scenario['admin'])
            ->patch(route('admin.assignments.update', $scenario['assignment']), [
                'evaluation_cycle_id' => $scenario['cycle']->id,
                'organization_unit_id' => $scenario['unit']->id,
                'evaluator_user_id' => $scenario['oldTpp']->id,
                'unit_deadline_at' => '2027-01-03T10:00',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('evaluation_assignments', [
            'id' => $scenario['assignment']->id,
            'unit_deadline_at' => '2027-01-03 03:00:00',
            'tpp_deadline_at' => null,
        ]);
        $this->assertDatabaseHas('evaluation_responses', ['id' => $response->id]);

        $this->from(route('admin.index'))
            ->patch(route('admin.assignments.update', $scenario['assignment']), [
                'evaluation_cycle_id' => $scenario['cycle']->id,
                'organization_unit_id' => $scenario['unit']->id,
                'evaluator_user_id' => $scenario['oldTpp']->id,
                'unit_deadline_at' => '2027-01-03T10:00',
                'tpp_deadline_at' => '2027-01-04T10:00',
            ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('tpp_deadline_at');

        $scenario['evaluation']->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $this->patch(route('admin.assignments.update', $scenario['assignment']), [
            'evaluation_cycle_id' => $scenario['cycle']->id,
            'organization_unit_id' => $scenario['unit']->id,
            'evaluator_user_id' => $scenario['oldTpp']->id,
            'unit_deadline_at' => '2027-01-03T10:00',
            'tpp_deadline_at' => '2027-01-04T10:00',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseHas('evaluation_assignments', [
            'id' => $scenario['assignment']->id,
            'unit_deadline_at' => '2027-01-03 03:00:00',
            'tpp_deadline_at' => '2027-01-04 03:00:00',
        ]);
        $this->assertDatabaseHas('evaluation_responses', ['id' => $response->id]);

        $this->actingAs($scenario['admin'])
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Batas pengerjaan Unit (WIB)')
            ->assertSee('Batas pengerjaan TPP (WIB)')
            ->assertSee('data-datetime-picker', false)
            ->assertSee('data-datetime-picker-panel', false)
            ->assertSee('data-cancel-assignment-edit', false)
            ->assertSee('Batal')
            ->assertDontSee('type="datetime-local"', false);
    }

    public function test_admin_can_filter_assignments_by_year_and_finalization_status(): void
    {
        $scenario = $this->createAssignmentScenario();
        Evaluation::query()->create([
            'evaluation_cycle_id' => $scenario['targetCycle']->id,
            'organization_unit_id' => $scenario['targetUnit']->id,
            'evaluator_user_id' => $scenario['newTpp']->id,
            'status' => Evaluation::STATUS_FINAL,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $scenario['targetCycle']->id,
            'organization_unit_id' => $scenario['targetUnit']->id,
            'evaluator_user_id' => $scenario['newTpp']->id,
        ]);

        $this->actingAs($scenario['admin'])
            ->get(route('admin.index', ['year' => 2026, 'status' => 'process']))
            ->assertOk()
            ->assertSee('Menampilkan 1 penugasan sesuai filter.')
            ->assertSee('Proses');

        $this->get(route('admin.index', ['year' => 2027, 'status' => 'final']))
            ->assertOk()
            ->assertSee('Menampilkan 1 penugasan sesuai filter.')
            ->assertSee('Sudah finalisasi');

        $this->get(route('admin.index', ['year' => 2026, 'status' => 'final']))
            ->assertOk()
            ->assertSee('Menampilkan 0 penugasan sesuai filter.')
            ->assertSee('Tidak ada penugasan yang cocok');
    }

    private function createAssignmentScenario(string $status = Evaluation::STATUS_DRAFT): array
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-ASSIGNMENT',
            'name' => 'Unit Penugasan',
        ]);
        $unitAdmin = User::factory()->create([
            'role' => User::ROLE_UNIT_ADMIN,
            'organization_unit_id' => $unit->id,
        ]);
        $targetUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-ASSIGNMENT-TARGET',
            'name' => 'Unit Tujuan',
        ]);
        $targetUnitAdmin = User::factory()->create([
            'role' => User::ROLE_UNIT_ADMIN,
            'organization_unit_id' => $targetUnit->id,
        ]);
        $oldTpp = User::factory()->create(['role' => User::ROLE_TPP]);
        $newTpp = User::factory()->create(['role' => User::ROLE_TPP]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'Periode Penugasan',
            'status' => 'active',
        ]);
        $targetCycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'Periode Tujuan',
            'status' => 'active',
        ]);
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $oldTpp->id,
            'status' => $status,
        ]);
        $assignment = EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $oldTpp->id,
        ]);
        $criterion = EvaluationCriterion::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'sheet_name' => 'Sheet1',
            'source_row' => 1,
            'label' => 'Kriteria Penugasan',
        ]);

        return compact(
            'admin',
            'unit',
            'unitAdmin',
            'targetUnit',
            'targetUnitAdmin',
            'oldTpp',
            'newTpp',
            'cycle',
            'targetCycle',
            'evaluation',
            'assignment',
            'criterion',
        );
    }
}
