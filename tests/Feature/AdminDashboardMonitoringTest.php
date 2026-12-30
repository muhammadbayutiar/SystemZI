<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use App\Models\EvaluationResponse;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_shows_assigned_and_in_progress_works_across_all_periods(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $oldTpp = User::factory()->create([
            'name' => 'TPP Periode Lama',
            'role' => User::ROLE_TPP,
        ]);
        $newTpp = User::factory()->create([
            'name' => 'TPP Periode Baru',
            'role' => User::ROLE_TPP,
        ]);
        $finalUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-FINAL',
            'name' => 'Unit Final',
        ]);
        $workingUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-WORKING',
            'name' => 'Unit Sedang Dikerjakan',
        ]);
        $emptyUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-EMPTY',
            'name' => 'Unit Belum Ditugaskan',
        ]);
        OrganizationUnit::query()->create([
            'code' => 'UNIT-INACTIVE',
            'name' => 'Unit Nonaktif',
            'is_active' => false,
        ]);
        $oldCycle = EvaluationCycle::query()->create([
            'year' => 2025,
            'name' => 'Periode Arsip',
            'status' => 'active',
        ]);
        $currentCycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'LKE-ZI',
            'status' => 'active',
        ]);
        EvaluationCycle::query()->create([
            'year' => 2024,
            'name' => 'Periode Ditutup',
            'status' => 'closed',
        ]);

        $finalEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $oldCycle->id,
            'organization_unit_id' => $finalUnit->id,
            'evaluator_user_id' => $oldTpp->id,
            'status' => Evaluation::STATUS_FINAL,
        ]);
        $finalCriterion = $this->createCriterion($oldCycle, 1);
        EvaluationResponse::query()->create([
            'evaluation_id' => $finalEvaluation->id,
            'evaluation_criterion_id' => $finalCriterion->id,
            'unit_answer' => 'Selesai',
            'tpp_answer' => 'Dinilai',
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $oldCycle->id,
            'organization_unit_id' => $finalUnit->id,
            'evaluator_user_id' => $oldTpp->id,
        ]);

        $workingEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $currentCycle->id,
            'organization_unit_id' => $workingUnit->id,
            'evaluator_user_id' => $newTpp->id,
        ]);
        $firstWorkingCriterion = $this->createCriterion($currentCycle, 1);
        $this->createCriterion($currentCycle, 2);
        EvaluationResponse::query()->create([
            'evaluation_id' => $workingEvaluation->id,
            'evaluation_criterion_id' => $firstWorkingCriterion->id,
            'unit_answer' => 'Sudah diisi sebagian',
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $currentCycle->id,
            'organization_unit_id' => $workingUnit->id,
            'evaluator_user_id' => $newTpp->id,
        ]);

        Evaluation::query()->create([
            'evaluation_cycle_id' => $currentCycle->id,
            'organization_unit_id' => $emptyUnit->id,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pemantauan semua periode penilaian')
            ->assertSee('Periode Arsip · 2025')
            ->assertSee('LKE-ZI · 2026')
            ->assertSee('Unit Final')
            ->assertSee('Unit Sedang Dikerjakan')
            ->assertSee('TPP Periode Lama')
            ->assertSee('TPP Periode Baru')
            ->assertSee('Finalisasi selesai')
            ->assertSee('Sedang dikerjakan unit')
            ->assertSee('1/2 butir')
            ->assertSee('1/2 lembar')
            ->assertSee('Ringkasan administrasi')
            ->assertSee('Unit kerja aktif')
            ->assertSee('Akun TPP')
            ->assertSee('Ditugaskan')
            ->assertSee('Belum ditugaskan')
            ->assertSee('title="Kelola penugasan"', false)
            ->assertSee('title="Unduh Excel"', false)
            ->assertSee('aria-label="Kelola penugasan Unit Sedang Dikerjakan"', false)
            ->assertSee('Periode penilaian')
            ->assertSee('2 aktif · 1 lainnya')
            ->assertSee('otomatis setiap 30 detik')
            ->assertDontSee('Unit Belum Ditugaskan');
    }

    public function test_admin_can_filter_dashboard_monitoring_by_period_year(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $tpp = User::factory()->create(['role' => User::ROLE_TPP]);

        foreach ([2025, 2026] as $year) {
            $unit = OrganizationUnit::query()->create([
                'code' => 'UNIT-'.$year,
                'name' => 'Unit Tahun '.$year,
            ]);
            $cycle = EvaluationCycle::query()->create([
                'year' => $year,
                'name' => 'LKE-ZI',
                'status' => 'active',
            ]);

            Evaluation::query()->create([
                'evaluation_cycle_id' => $cycle->id,
                'organization_unit_id' => $unit->id,
                'evaluator_user_id' => $tpp->id,
            ]);
            EvaluationAssignment::query()->create([
                'evaluation_cycle_id' => $cycle->id,
                'organization_unit_id' => $unit->id,
                'evaluator_user_id' => $tpp->id,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('dashboard', ['year' => 2025]))
            ->assertOk()
            ->assertSee('Pemantauan periode 2025')
            ->assertSee('Unit Tahun 2025')
            ->assertDontSee('Unit Tahun 2026')
            ->assertSee('option value="2025" selected', false);
    }

    private function createCriterion(EvaluationCycle $cycle, int $sourceRow): EvaluationCriterion
    {
        return EvaluationCriterion::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'sheet_name' => 'Jawaban',
            'source_row' => $sourceRow,
            'label' => 'Kriteria '.$sourceRow,
            'answer_type' => 'text',
            'display_order' => $sourceRow,
        ]);
    }
}
