<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use App\Models\EvaluationResponse;
use App\Models\OrganizationUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Services\WorkbookTemplateStorage;
use Tests\TestCase;

class EvaluationCycleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_a_period_and_cannot_duplicate_its_year_and_name(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'Periode Lama',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Ubah periode')
            ->assertSee('Hapus periode');

        $this->patch(route('admin.cycles.update', $cycle), [
            'year' => 2027,
            'name' => 'Periode Baru',
        ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $cycle->refresh();
        $this->assertSame(2027, $cycle->year);
        $this->assertSame('Periode Baru', $cycle->name);

        EvaluationCycle::query()->create([
            'year' => 2028,
            'name' => 'Periode Terpakai',
            'status' => 'active',
        ]);

        $this->from(route('admin.index'))
            ->patch(route('admin.cycles.update', $cycle), [
                'year' => 2028,
                'name' => 'Periode Terpakai',
            ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('name');
    }

    public function test_uploaded_period_template_is_stored_in_the_database_and_used_by_the_workbook_services(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $upload = $this->makeTemplateUpload();
        $expectedContents = $upload->get();

        $this->actingAs($admin)
            ->from(route('admin.index'))
            ->post(route('admin.cycles.store'), [
                'year' => 2026,
                'name' => 'Periode Excel Database',
                'template' => $upload,
            ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionHas('status');

        $cycle = EvaluationCycle::query()->where('name', 'Periode Excel Database')->firstOrFail();
        $this->assertNull($cycle->template_path);
        $this->assertSame($expectedContents, app(WorkbookTemplateStorage::class)->contents($cycle));
        $this->assertDatabaseHas('evaluation_cycle_templates', ['evaluation_cycle_id' => $cycle->id]);
        $this->assertDatabaseHas('evaluation_criteria', [
            'evaluation_cycle_id' => $cycle->id,
            'label' => 'A.',
        ]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_can_delete_a_period_without_evaluation_progress_and_its_template(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-TEST',
            'name' => 'Unit Test',
        ]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'Periode Kosong',
            'status' => 'active',
        ]);
        $templatePath = 'templates/cycle-'.$cycle->id.'.xlsx';
        $cycle->update(['template_path' => $templatePath]);
        Storage::disk('local')->put($templatePath, 'template');
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
        ]);
        $criterion = EvaluationCriterion::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'sheet_name' => 'Sheet1',
            'source_row' => 1,
            'label' => 'Kriteria Kosong',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.cycles.destroy', $cycle))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('evaluation_cycles', ['id' => $cycle->id]);
        $this->assertDatabaseMissing('evaluations', ['id' => $evaluation->id]);
        $this->assertDatabaseMissing('evaluation_criteria', ['id' => $criterion->id]);
        $this->assertFalse(Storage::disk('local')->exists($templatePath));
    }

    public function test_admin_cannot_delete_a_period_with_saved_evaluation_responses(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('templates/cycle-progress.xlsx', 'template');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-PROGRESS',
            'name' => 'Unit Progress',
        ]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'Periode Berjalan',
            'status' => 'active',
            'template_path' => 'templates/cycle-progress.xlsx',
        ]);
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $unit->id,
        ]);
        $criterion = EvaluationCriterion::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'sheet_name' => 'Sheet1',
            'source_row' => 1,
            'label' => 'Kriteria',
        ]);
        EvaluationResponse::query()->create([
            'evaluation_id' => $evaluation->id,
            'evaluation_criterion_id' => $criterion->id,
            'unit_answer' => 'Sudah diisi',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.index'))
            ->delete(route('admin.cycles.destroy', $cycle))
            ->assertRedirect(route('admin.index'))
            ->assertSessionHasErrors('cycle');

        $this->assertDatabaseHas('evaluation_cycles', ['id' => $cycle->id]);
        $this->assertDatabaseHas('evaluations', ['id' => $evaluation->id]);
        $this->assertTrue(Storage::disk('local')->exists('templates/cycle-progress.xlsx'));
    }

    private function makeTemplateUpload(): UploadedFile
    {
        $workbook = new Spreadsheet();
        $workbook->getActiveSheet()->setTitle('Utama');
        $answers = $workbook->createSheet();
        $answers->setTitle('Jawaban');
        $answers->setCellValue('B2', 'A.');

        $path = tempnam(sys_get_temp_dir(), 'cycle-template-test-');
        if ($path === false) {
            $this->fail('Could not create temporary workbook for test.');
        }

        try {
            (new Xlsx($workbook))->save($path);
            $contents = file_get_contents($path);
            $this->assertIsString($contents);

            return UploadedFile::fake()->createWithContent('template.xlsx', $contents);
        } finally {
            $workbook->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
