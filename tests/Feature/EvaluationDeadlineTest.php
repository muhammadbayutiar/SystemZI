<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use App\Models\EvaluationResponse;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\EvaluationDeadlineNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EvaluationDeadlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_unit_deadline_submits_saved_partial_responses_to_tpp(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-29 05:00:00');
        $scenario = $this->createScenario();
        $scenario['assignment']->update(['unit_deadline_at' => now()->subMinute()]);
        $response = EvaluationResponse::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'unit_answer' => 'Jawaban yang sudah tersimpan',
        ]);

        $this->artisan('evaluations:expire-deadlines')
            ->expectsOutput('Processed 1 expired evaluation deadline(s).')
            ->assertExitCode(0);
        $this->artisan('evaluations:expire-deadlines')
            ->expectsOutput('Processed 0 expired evaluation deadline(s).')
            ->assertExitCode(0);

        $this->assertSame(Evaluation::STATUS_UNIT_SUBMITTED, $scenario['evaluation']->fresh()->status);
        $this->assertNotNull($scenario['evaluation']->fresh()->unit_submitted_at);
        $this->assertSame('Jawaban yang sudah tersimpan', $response->fresh()->unit_answer);
        Notification::assertSentTo($scenario['tpp'], EvaluationDeadlineNotification::class);
    }

    public function test_unit_worksheet_list_explains_deadline_and_automatic_submission(): void
    {
        Carbon::setTestNow('2026-12-29 05:00:00');
        $scenario = $this->createScenario();
        $scenario['assignment']->update(['unit_deadline_at' => now()->addHour()]);

        $this->actingAs($scenario['unitAdmin'])
            ->get(route('unit.worksheets.index'))
            ->assertOk()
            ->assertSee('Batas pengisian Unit:')
            ->assertDontSee('Jika belum dikirim sampai batas tersebut');

        $scenario['assignment']->update(['unit_deadline_at' => now()->subMinute()]);
        $this->actingAs($scenario['unitAdmin'])
            ->get(route('unit.worksheets.index'))
            ->assertOk()
            ->assertSee('Tenggat Unit berakhir')
            ->assertSee('otomatis mengunci dan mengirim jawaban yang tersimpan ke TPP');

        $this->assertSame(Evaluation::STATUS_UNIT_SUBMITTED, $scenario['evaluation']->fresh()->status);
    }

    public function test_expired_tpp_deadline_finalizes_saved_partial_responses(): void
    {
        Notification::fake();
        Carbon::setTestNow('2026-12-29 05:00:00');
        $scenario = $this->createScenario(Evaluation::STATUS_UNIT_SUBMITTED);
        $scenario['assignment']->update(['tpp_deadline_at' => now()->subMinute()]);
        $response = EvaluationResponse::query()->create([
            'evaluation_id' => $scenario['evaluation']->id,
            'evaluation_criterion_id' => $scenario['criterion']->id,
            'unit_answer' => 'Jawaban Unit',
            'tpp_answer' => 'Penilaian TPP yang sudah tersimpan',
        ]);

        $this->artisan('evaluations:expire-deadlines')
            ->expectsOutput('Processed 1 expired evaluation deadline(s).')
            ->assertExitCode(0);

        $finalEvaluation = $scenario['evaluation']->fresh();
        $this->assertSame(Evaluation::STATUS_FINAL, $finalEvaluation->status);
        $this->assertNotNull($finalEvaluation->tpp_submitted_at);
        $this->assertNotNull($finalEvaluation->finalized_at);
        $this->assertSame('Penilaian TPP yang sudah tersimpan', $response->fresh()->tpp_answer);
        Notification::assertSentTo($scenario['tpp'], EvaluationDeadlineNotification::class);
        Notification::assertSentTo($scenario['unitAdmin'], EvaluationDeadlineNotification::class);
    }

    private function createScenario(string $status = Evaluation::STATUS_DRAFT): array
    {
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-DEADLINE',
            'name' => 'Unit Deadline',
        ]);
        $unitAdmin = User::factory()->create([
            'role' => User::ROLE_UNIT_ADMIN,
            'organization_unit_id' => $unit->id,
        ]);
        $tpp = User::factory()->create(['role' => User::ROLE_TPP]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'Periode Deadline',
            'status' => 'active',
        ]);
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $tpp->id,
            'status' => $status,
        ]);
        $assignment = EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
            'evaluator_user_id' => $tpp->id,
        ]);
        $criterion = EvaluationCriterion::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'sheet_name' => 'Jawaban',
            'source_row' => 1,
            'label' => 'Kriteria deadline',
            'answer_type' => 'text',
            'display_order' => 1,
        ]);

        return compact('unit', 'unitAdmin', 'tpp', 'cycle', 'evaluation', 'assignment', 'criterion');
    }
}
