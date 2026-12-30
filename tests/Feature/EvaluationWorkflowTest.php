<?php

namespace Tests\Feature;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use App\Models\EvaluationResponse;
use App\Models\EvaluatorGroup;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\EvaluationSummaryService;
use App\Services\EvaluationWorkbookExporter;
use App\Services\EvaluationWorksheetProgress;
use App\Services\WorkbookFormulaScorer;
use App\Services\WorkbookTemplateImporter;
use App\Services\WorkbookTemplateStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class EvaluationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private string $templateRelativePath = 'templates/workflow-test.xlsx';

    private OrganizationUnit $unit;

    private User $unitAdmin;

    private User $tpp;

    private Evaluation $evaluation;

    private EvaluationCriterion $criterion;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->makeDirectory('templates');
        $this->createTemplate();

        $this->unit = OrganizationUnit::query()->create([
            'code' => 'UNIT-1',
            'name' => 'Unit Kerja Contoh',
        ]);
        $group = EvaluatorGroup::query()->create([
            'code' => 'TPP-1',
            'name' => 'Deputi Contoh',
        ]);
        $this->unitAdmin = User::query()->create([
            'name' => 'Admin Unit',
            'email' => 'unit@example.test',
            'password' => 'Password-Unit-123',
            'role' => User::ROLE_UNIT_ADMIN,
            'organization_unit_id' => $this->unit->id,
        ]);
        $this->tpp = User::query()->create([
            'name' => 'Penilai TPP',
            'email' => 'tpp@example.test',
            'password' => 'Password-TPP-123',
            'role' => User::ROLE_TPP,
            'evaluator_group_id' => $group->id,
        ]);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2026,
            'name' => 'LKE ZI',
            'status' => 'active',
            'template_path' => $this->templateRelativePath,
        ]);
        app(WorkbookTemplateImporter::class)->import(
            $cycle,
            Storage::disk('local')->path($this->templateRelativePath),
        );
        $this->criterion = EvaluationCriterion::query()->firstOrFail();
        $this->evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->delete($this->templateRelativePath);
        Storage::disk('local')->delete('templates/hierarchical-workflow-test.xlsx');
        Storage::disk('local')->delete('templates/heading-index-test.xlsx');
        Storage::disk('local')->delete('templates/repeated-heading-test.xlsx');
        Storage::disk('local')->delete('templates/tpp-auto-answer-test.xlsx');
        Storage::disk('local')->delete('templates/percentage-text-score-test.xlsx');
        Storage::disk('local')->delete('templates/formula-hierarchy-test.xlsx');
        parent::tearDown();
    }

    public function test_unit_can_submit_and_tpp_can_finalize_and_export_formula_template(): void
    {
        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'B',
                        'explanation' => 'Penjelasan Unit',
                        'evidence' => 'https://example.test/evidence',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('evaluation_responses', [
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'B',
            'unit_score' => 4,
        ]);

        $this->assertDatabaseHas('evaluations', [
            'id' => $this->evaluation->id,
            'status' => Evaluation::STATUS_DRAFT,
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $this->evaluation))
            ->assertOk()
            ->assertSee('Simpan pengerjaan (belum dikirim)')
            ->assertSee('Kirim dari menu Lembar Kerja');
        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.index'))
            ->assertOk()
            ->assertSee('Kirim ke TPP');

        $this->actingAs($this->unitAdmin)
            ->post(route('evaluations.unit.submit', $this->evaluation))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->tpp)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Progres penilaian TPP')
            ->assertSee('Lanjutkan pengerjaan')
            ->assertDontSee('Finalisasi penilaian');

        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertOk()
            ->assertSee('Penjelasan Unit')
            ->assertSee('Simpan draf')
            ->assertDontSee('Simpan & finalkan');

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'A',
                        'note' => 'Reviu sesuai',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('evaluations', [
            'id' => $this->evaluation->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);

        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertOk()
            ->assertSee('Simpan pengerjaan (belum final)');

        $this->actingAs($this->tpp)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Finalisasi penilaian');

        $this->actingAs($this->tpp)
            ->post(route('evaluations.tpp.submit', $this->evaluation))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->tpp)
            ->get(route('tpp.evaluations.dashboard', $this->evaluation))
            ->assertOk()
            ->assertSee('Penilaian Mandiri Unit Kerja')
            ->assertSee('Penilaian TPP');

        $this->assertDatabaseHas('evaluations', [
            'id' => $this->evaluation->id,
            'status' => Evaluation::STATUS_FINAL,
        ]);

        $summary = app(EvaluationSummaryService::class)->summarize($this->evaluation->fresh(), 'unit');
        $this->assertEquals(4.0, $summary['total_score']);
        $this->assertEquals(0.5, $summary['areas'][0]['percent']);
        $this->assertEquals(8.0, $summary['final_score']);

        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.dashboard', $this->evaluation))
            ->assertOk()
            ->assertSee($this->evaluation->worksheet_title)
            ->assertSee('Penilaian Mandiri Unit Kerja')
            ->assertSee('Penilaian TPP')
            ->assertSeeInOrder([
                'Penilaian Mandiri Unit Kerja',
                'NILAI EVALUASI REFORMASI BIROKRASI',
                '8.00',
                'Penilaian TPP',
                'NILAI EVALUASI REFORMASI BIROKRASI',
                '16.00',
            ]);

        $path = app(EvaluationWorkbookExporter::class)->export(
            $this->evaluation->fresh()->load(['cycle', 'unit']),
        );
        $template = IOFactory::load(Storage::disk('local')->path($this->templateRelativePath));
        $export = IOFactory::load($path);
        $answerSheet = $export->getSheetByName('Jawaban');
        $templateSummary = $template->getSheetByName('Utama');
        $exportSummary = $export->getSheetByName('Utama');

        $this->assertSame(
            array_map(fn ($sheet) => $sheet->getTitle(), $template->getAllSheets()),
            array_map(fn ($sheet) => $sheet->getTitle(), $export->getAllSheets()),
        );
        $this->assertSame('Utama', $export->getActiveSheet()->getTitle());
        $this->assertSame('LEMBAR KERJA EVALUASI ZONA INTEGRITAS UNIT KERJA CONTOH', $this->evaluation->worksheet_title);
        $this->assertSame($this->evaluation->worksheet_title, $exportSummary->getCell('B1')->getValue());
        $this->assertSame('LEMBAR KERJA EVALUASI ZONA INTEGRITAS', $templateSummary->getCell('B1')->getValue());
        $this->assertSame($templateSummary->getHighestRow(), $exportSummary->getHighestRow());
        $this->assertSame($templateSummary->getHighestColumn(), $exportSummary->getHighestColumn());
        $this->assertSame($templateSummary->getCell('I6')->getValue(), $exportSummary->getCell('I6')->getValue());
        $this->assertSame('B', $answerSheet->getCell('K2')->getValue());
        $this->assertSame('A', $answerSheet->getCell('P2')->getValue());
        $this->assertSame('=IF(K2="A",H2,IF(K2="B",H2/2,0))', $answerSheet->getCell('L2')->getValue());
        $this->assertSame('Penjelasan Unit', $answerSheet->getCell('N2')->getValue());
        $this->assertSame('https://example.test/evidence', $answerSheet->getCell('O2')->getValue());
        $this->assertSame('Reviu sesuai', $answerSheet->getCell('S2')->getValue());
        $template->disconnectWorksheets();
        $export->disconnectWorksheets();

        $admin = User::query()->create([
            'name' => 'Admin Sistem',
            'email' => 'admin@example.test',
            'password' => 'Password-Admin-123',
            'role' => User::ROLE_ADMIN,
        ]);
        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.dashboard', $this->evaluation))
            ->assertOk()
            ->assertSee('Detail hasil penilaian')
            ->assertSee('Progres pengisian unit kerja')
            ->assertSee('1 / 1 butir · 100.0%')
            ->assertSee('A. PENGUNGKIT')
            ->assertSee('TOTAL HASIL')
            ->assertSee('NILAI EVALUASI REFORMASI BIROKRASI');
        $this->actingAs($this->tpp)
            ->get(route('tpp.evaluations.dashboard', $this->evaluation))
            ->assertOk()
            ->assertSee('Penilaian Mandiri Unit Kerja')
            ->assertSee('Penilaian TPP')
            ->assertSee('Area Perubahan')
            ->assertSee('Pemenuhan')
            ->assertSee('Reform')
            ->assertSee('TOTAL PENGUNGKIT')
            ->assertSee('TOTAL HASIL')
            ->assertSee('NILAI EVALUASI REFORMASI BIROKRASI')
            ->assertSee('Unduh Excel');
        $this->actingAs($this->tpp)
            ->get(route('evaluations.export', $this->evaluation))
            ->assertOk()
            ->assertDownload('LKE-ZI-UNIT-1-2026.xlsx');
        Storage::disk('local')->assertMissing('exports/LKE-ZI-UNIT-1-2026.xlsx');

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Master Data dan Pengaturan Penilaian')
            ->assertDontSee('Buat akun admin unit / TPP');
        $this->actingAs($admin)
            ->put(route('admin.cycles.weights', $this->evaluation->evaluation_cycle_id), [
                'weights' => [$this->criterion->id => 9],
            ])
            ->assertStatus(409);
    }

    public function test_unit_and_tpp_worksheets_explain_their_deadline_behavior(): void
    {
        $assignment = EvaluationAssignment::query()
            ->where('evaluation_cycle_id', $this->evaluation->evaluation_cycle_id)
            ->where('organization_unit_id', $this->evaluation->organization_unit_id)
            ->firstOrFail();
        $assignment->update(['unit_deadline_at' => now()->addDay()]);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $this->evaluation))
            ->assertOk()
            ->assertSee('Batas pengerjaan Unit Kerja')
            ->assertSee('jawaban terakhir yang sudah disimpan')
            ->assertSee('WIB');

        $this->evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $assignment->update(['tpp_deadline_at' => now()->addDay()]);

        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertOk()
            ->assertSee('Batas pengerjaan TPP')
            ->assertSee('jawaban terakhir yang sudah disimpan')
            ->assertSee('WIB');
    }

    public function test_worksheet_autosave_persists_partial_unit_and_tpp_answers(): void
    {
        $this->actingAs($this->unitAdmin)
            ->postJson(route('evaluations.unit.autosave', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => ['answer' => 'B'],
                ],
            ])
            ->assertOk()
            ->assertJson(['saved' => true]);
        $this->assertDatabaseHas('evaluation_responses', [
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'B',
        ]);

        $this->evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $this->actingAs($this->tpp)
            ->postJson(route('evaluations.tpp.autosave', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => ['answer' => 'A'],
                ],
            ])
            ->assertOk()
            ->assertJson(['saved' => true]);
        $this->assertDatabaseHas('evaluation_responses', [
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'tpp_answer' => 'A',
        ]);
    }

    public function test_admin_can_create_a_period_from_an_existing_excel_format_without_changing_the_template(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin Sistem',
            'email' => 'admin@example.test',
            'password' => 'Password-Admin-123',
            'role' => User::ROLE_ADMIN,
        ]);
        $sourceCycle = $this->evaluation->cycle;
        $this->criterion->update(['weight' => 22.5]);

        $this->actingAs($admin)
            ->from(route('admin.index'))
            ->post(route('admin.cycles.from-existing'), [
                'year' => 2027,
                'name' => 'LKE ZI Reuse',
                'source_cycle_id' => $sourceCycle->id,
            ])
            ->assertRedirect(route('admin.index'))
            ->assertSessionHas('status');

        $newCycle = EvaluationCycle::query()
            ->where('year', 2027)
            ->where('name', 'LKE ZI Reuse')
            ->firstOrFail();
        $sourceContent = app(WorkbookTemplateStorage::class)->contents($sourceCycle);
        $newContent = app(WorkbookTemplateStorage::class)->contents($newCycle);
        $this->assertSame(hash('sha256', $sourceContent), hash('sha256', $newContent));
        $this->assertNull($newCycle->template_path);
        $this->assertDatabaseHas('evaluation_cycle_templates', ['evaluation_cycle_id' => $newCycle->id]);
        $this->assertEquals(
            $sourceCycle->criteria()->orderBy('source_row')->get([
                'source_row',
                'weight',
                'unit_answer_is_formula',
                'tpp_answer_is_formula',
                'is_scored',
            ])->toArray(),
            $newCycle->criteria()->orderBy('source_row')->get([
                'source_row',
                'weight',
                'unit_answer_is_formula',
                'tpp_answer_is_formula',
                'is_scored',
            ])->toArray(),
        );
        $this->assertDatabaseHas('evaluations', [
            'evaluation_cycle_id' => $newCycle->id,
            'organization_unit_id' => $this->unit->id,
        ]);

        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Periode yang sudah dibuat')
            ->assertSee('LKE ZI Reuse')
            ->assertSee('Tersedia untuk digunakan ulang');
    }

    public function test_unit_submission_stays_locked_while_tpp_reviews_and_saves(): void
    {
        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'A',
                        'explanation' => 'Penjelasan awal',
                        'evidence' => 'Bukti awal',
                    ],
                ],
            ])
            ->assertRedirect();
        $this->actingAs($this->unitAdmin)
            ->post(route('evaluations.unit.submit', $this->evaluation))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'B',
                        'note' => 'Mohon lengkapi penjelasan dan bukti dukung.',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $this->evaluation))
            ->assertOk()
            ->assertSee('Hasil penilaian TPP')
            ->assertSee('Jawaban TPP:')
            ->assertSee('Lembar kerja telah dikirim dan dikunci')
            ->assertDontSee('Simpan draf');
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertOk()
            ->assertDontSee('Catatan permintaan perbaikan')
            ->assertDontSee('Kembalikan ke unit');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'B',
                        'explanation' => 'Penjelasan sudah diperbarui',
                        'evidence' => 'Bukti dukung terbaru',
                    ],
                ],
            ])
            ->assertForbidden();

        $this->actingAs($this->tpp)
            ->post('/evaluations/'.$this->evaluation->id.'/tpp/return')
            ->assertNotFound();

        $this->assertDatabaseHas('evaluations', [
            'id' => $this->evaluation->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
            'revision_note' => null,
        ]);
    }

    public function test_finalized_evaluation_cannot_be_revised_by_unit_or_tpp(): void
    {
        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'A',
                        'explanation' => 'Penjelasan Unit',
                        'evidence' => 'Bukti Unit',
                    ],
                ],
            ])
            ->assertRedirect();
        $this->actingAs($this->unitAdmin)
            ->post(route('evaluations.unit.submit', $this->evaluation))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => [
                        'answer' => 'B',
                        'note' => 'Catatan hasil TPP',
                    ],
                ],
            ])
            ->assertRedirect();
        $this->actingAs($this->tpp)
            ->post(route('evaluations.tpp.submit', $this->evaluation))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $this->evaluation))
            ->assertOk()
            ->assertSee('Penilaian TPP telah difinalisasi')
            ->assertSee('Catatan hasil TPP')
            ->assertDontSee('Simpan draf');

        $this->actingAs($this->unitAdmin)
            ->post('/evaluations/'.$this->evaluation->id.'/unit/request-reopen')
            ->assertNotFound();

        $this->actingAs($this->tpp)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Buka kembali untuk revisi')
            ->assertDontSee('Permintaan revisi Unit');

        $this->actingAs($this->tpp)
            ->post('/evaluations/'.$this->evaluation->id.'/tpp/reopen')
            ->assertNotFound();

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => ['answer' => 'B'],
                ],
            ])
            ->assertForbidden();

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => ['answer' => 'A', 'note' => 'Revisi setelah final'],
                ],
            ])
            ->assertForbidden();

        $this->actingAs($this->tpp)
            ->post('/evaluations/'.$this->evaluation->id.'/tpp/return')
            ->assertNotFound();

        $this->assertDatabaseHas('evaluations', [
            'id' => $this->evaluation->id,
            'status' => Evaluation::STATUS_FINAL,
        ]);
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertOk()
            ->assertSee('Penilaian TPP telah difinalisasi')
            ->assertSee('Mode hanya baca · Final')
            ->assertSee('name="responses['.$this->criterion->id.'][answer]"', false)
            ->assertSee('type="radio"', false)
            ->assertSee('disabled', false)
            ->assertSee('name="responses['.$this->criterion->id.'][note]" rows="4" disabled', false)
            ->assertDontSee('Simpan draf');
        $this->actingAs($this->tpp)
            ->get(route('evaluations.export', $this->evaluation))
            ->assertOk()
            ->assertDownload('LKE-ZI-UNIT-1-2026.xlsx');
    }

    public function test_tpp_assessment_menu_lists_only_assigned_units_and_links_to_assessment_or_final_preview(): void
    {
        $this->evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $secondUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-2',
            'name' => 'Unit Kerja Kedua',
        ]);
        $finalCycle = EvaluationCycle::query()->create([
            'year' => 2025,
            'name' => 'LKE ZI Final TPP',
            'status' => 'draft',
        ]);
        $finalEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $finalCycle->id,
            'organization_unit_id' => $secondUnit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_FINAL,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $finalCycle->id,
            'organization_unit_id' => $secondUnit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $otherTpp = User::query()->create([
            'name' => 'TPP Lain',
            'email' => 'other-tpp@example.test',
            'password' => 'Password-TPP-Other-123',
            'role' => User::ROLE_TPP,
        ]);
        $unassignedUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-3',
            'name' => 'Unit Tidak Ditugaskan',
        ]);
        Evaluation::query()->create([
            'evaluation_cycle_id' => $this->evaluation->evaluation_cycle_id,
            'organization_unit_id' => $unassignedUnit->id,
            'evaluator_user_id' => $otherTpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);

        $this->actingAs($this->tpp)
            ->get(route('tpp.evaluations.index'))
            ->assertOk()
            ->assertSee('Penilaian Unit Kerja')
            ->assertSee('Unit Kerja Contoh')
            ->assertSee('Lihat lembar penilaian')
            ->assertSee('Unit Kerja Kedua')
            ->assertSee('Preview hasil final')
            ->assertSee('Unduh Excel')
            ->assertDontSee('Unit Tidak Ditugaskan')
            ->assertSee(route('evaluations.tpp', $this->evaluation), false)
            ->assertSee(route('evaluations.tpp', $finalEvaluation), false)
            ->assertSee(route('evaluations.export', $finalEvaluation), false);

        $this->actingAs($this->unitAdmin)
            ->get(route('tpp.evaluations.index'))
            ->assertForbidden();
    }

    public function test_tpp_results_menu_lists_assigned_worksheets_and_details_both_assessments(): void
    {
        $this->evaluation->update([
            'status' => Evaluation::STATUS_FINAL,
            'unit_summary' => ['final_score' => 82.5],
            'tpp_summary' => ['final_score' => 91.25],
        ]);
        EvaluationResponse::query()->create([
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'A',
            'unit_explanation' => 'Penjelasan mandiri Unit.',
            'unit_evidence' => 'Bukti Unit.',
            'tpp_answer' => 'B',
            'tpp_note' => 'Catatan hasil TPP.',
        ]);

        $otherTpp = User::query()->create([
            'name' => 'TPP Lain',
            'email' => 'other-results-tpp@example.test',
            'password' => 'Password-TPP-Other-123',
            'role' => User::ROLE_TPP,
        ]);
        $unassignedUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-RESULT-2',
            'name' => 'Unit Tidak Ditugaskan',
        ]);
        Evaluation::query()->create([
            'evaluation_cycle_id' => $this->evaluation->evaluation_cycle_id,
            'organization_unit_id' => $unassignedUnit->id,
            'evaluator_user_id' => $otherTpp->id,
        ]);

        $this->actingAs($this->tpp)
            ->get(route('tpp.results.index'))
            ->assertOk()
            ->assertSee('Hasil Penilaian')
            ->assertSee('LKE ZI')
            ->assertSee('Unit Kerja Contoh')
            ->assertSee('Detail hasil')
            ->assertSee(route('tpp.results.show', $this->evaluation), false)
            ->assertDontSee('Unit Tidak Ditugaskan');

        $this->actingAs($this->tpp)
            ->get(route('tpp.results.show', $this->evaluation))
            ->assertOk()
            ->assertSee('Penilaian Mandiri Unit Kerja')
            ->assertSee('Penilaian TPP')
            ->assertSee('82.50')
            ->assertSee('91.25')
            ->assertSee('Penjelasan mandiri Unit.')
            ->assertSee('Catatan hasil TPP.')
            ->assertSee('disabled', false)
            ->assertDontSee('Simpan draf');

        $this->actingAs($otherTpp)
            ->get(route('tpp.results.show', $this->evaluation))
            ->assertForbidden();

        $this->actingAs($this->unitAdmin)
            ->get(route('tpp.results.index'))
            ->assertForbidden();
    }

    public function test_unit_worksheet_page_lists_each_workflow_state_without_revision_request_action(): void
    {
        $revisionCycle = EvaluationCycle::query()->create([
            'year' => 2025,
            'name' => 'LKE ZI Revisi',
            'status' => 'draft',
        ]);
        Evaluation::query()->create([
            'evaluation_cycle_id' => $revisionCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_REVISION_REQUIRED,
            'revision_note' => 'Lengkapi bukti dukung.',
        ]);

        $submittedCycle = EvaluationCycle::query()->create([
            'year' => 2024,
            'name' => 'LKE ZI Terkirim',
            'status' => 'draft',
        ]);
        Evaluation::query()->create([
            'evaluation_cycle_id' => $submittedCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
            'tpp_started_at' => now(),
        ]);

        $waitingCycle = EvaluationCycle::query()->create([
            'year' => 2022,
            'name' => 'LKE ZI Menunggu',
            'status' => 'draft',
        ]);
        $waitingCriterion = $this->criterion->replicate();
        $waitingCriterion->evaluation_cycle_id = $waitingCycle->id;
        $waitingCriterion->save();
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $waitingCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'unit_deadline_at' => now()->subDay(),
        ]);
        Evaluation::query()->create([
            'evaluation_cycle_id' => $waitingCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
            'unit_submitted_at' => now(),
        ]);

        $finalCycle = EvaluationCycle::query()->create([
            'year' => 2023,
            'name' => 'LKE ZI Final',
            'status' => 'draft',
        ]);
        Evaluation::query()->create([
            'evaluation_cycle_id' => $finalCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_FINAL,
            'tpp_summary' => ['final_score' => 91.25],
            'finalized_at' => now(),
        ]);
        $unassignedCycle = EvaluationCycle::query()->create([
            'year' => 2021,
            'name' => 'LKE ZI Belum Ditugaskan',
            'status' => 'draft',
        ]);
        $unassignedEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $unassignedCycle->id,
            'organization_unit_id' => $this->unit->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Lembar Kerja')
            ->assertSee('Terkirim otomatis · 0% terisi')
            ->assertSee('Batas Unit telah berakhir saat progres masih 0%')
            ->assertSee('lg:flex-row', false)
            ->assertSee('w-full', false);

        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.index'))
            ->assertOk()
            ->assertSee('Daftar Lembar Kerja')
            ->assertSee('Dalam pengerjaan')
            ->assertSee('Perlu perbaikan dari TPP')
            ->assertSee('Sudah dikirim ke TPP')
            ->assertSee('Menunggu penilaian TPP')
            ->assertSee('Sedang dinilai TPP')
            ->assertSee('Sudah dinilai TPP')
            ->assertSee('Progres isian Unit')
            ->assertSee('0 / 1 butir')
            ->assertDontSee('LKE ZI Belum Ditugaskan')
            ->assertDontSee('Perlu dikerjakan atau diperbaiki')
            ->assertDontSee('Sudah dikirim kepada TPP')
            ->assertSee('Lengkapi bukti dukung.')
            ->assertSee('LKE ZI Terkirim')
            ->assertSee('LKE ZI Final')
            ->assertSee('91.25')
            ->assertSee('Lihat hasil dan catatan TPP')
            ->assertDontSee('Ajukan revisi');

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $unassignedEvaluation))
            ->assertNotFound();

        $this->actingAs($this->tpp)
            ->get(route('unit.worksheets.index'))
            ->assertForbidden();
    }

    public function test_unit_cannot_open_another_units_evaluation(): void
    {
        $otherUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-2',
            'name' => 'Unit Kerja Lain',
        ]);
        $otherEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $this->evaluation->evaluation_cycle_id,
            'organization_unit_id' => $otherUnit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $otherEvaluation))
            ->assertForbidden();
    }

    public function test_unit_summary_uses_unit_score_formulas_not_tpp_score_formulas(): void
    {
        $path = Storage::disk('local')->path($this->templateRelativePath);
        $workbook = IOFactory::load($path);
        $answerSheet = $workbook->getSheetByName('Jawaban');
        $answerSheet->setCellValue('J2', 'A/B/C');
        $answerSheet->setCellValue('L2', '=0.5');
        $answerSheet->setCellValue('Q2', '=IF(P2="C",0.5*H2,0)');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        EvaluationResponse::query()->create([
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'C',
        ]);

        app(WorkbookFormulaScorer::class)->refreshScores($this->evaluation, 'unit');

        $summary = $this->evaluation->fresh()->unit_summary;
        $this->assertSame(0.5, $summary['areas'][0]['pemenuhan']);
        $this->assertSame(0.5, $summary['areas'][0]['score']);
        $this->assertDatabaseHas('evaluation_responses', [
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_score' => 0.5,
            'tpp_answer' => null,
        ]);

        $original = IOFactory::load($path);
        $this->assertSame('=Jawaban!Q2', $original->getSheetByName('Utama')->getCell('I6')->getValue());
        $this->assertSame('=IF(P2="C",0.5*H2,0)', $original->getSheetByName('Jawaban')->getCell('Q2')->getValue());
        $original->disconnectWorksheets();
    }

    public function test_admin_dashboard_works_before_a_cycle_exists(): void
    {
        EvaluationCycle::query()->delete();
        $admin = User::query()->create([
            'name' => 'Admin Baru',
            'email' => 'admin-empty@example.test',
            'password' => 'Password-Admin-Empty-123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Pemantauan semua periode penilaian')
            ->assertSee('Ringkasan capaian semua lembar')
            ->assertSee('role="progressbar"', false)
            ->assertSee('Belum ada penugasan atau lembar kerja yang mulai dikerjakan di seluruh periode.');
    }

    public function test_unit_dashboard_shows_workbook_layout_and_live_fill_percentage(): void
    {
        $this->actingAs($this->unitAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan lembar kerja')
            ->assertSee('Jumlah lembar kerja')
            ->assertSee('1 lembar')
            ->assertSee('0 / 1 butir · 0.0%')
            ->assertSee('Progres per periode')
            ->assertSee('role="progressbar"', false)
            ->assertSee('Lanjutkan pengerjaan')
            ->assertSee('Lihat detail');

        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.dashboard', $this->evaluation))
            ->assertOk()
            ->assertSee('1. MANAJEMEN PERUBAHAN')
            ->assertSee('TOTAL PENGUNGKIT')
            ->assertSee('Penilaian Mandiri Unit Kerja')
            ->assertSee('Penilaian TPP')
            ->assertSee('TPP belum mulai menilai.')
            ->assertSee('0 / 1 butir · 0.0%');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => ['answer' => 'A'],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->unitAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('1 / 1 butir · 100.0%');
    }

    public function test_unit_dashboard_keeps_final_and_new_worksheets_visible_across_periods(): void
    {
        $this->evaluation->update([
            'status' => Evaluation::STATUS_FINAL,
            'unit_summary' => ['final_score' => 80],
            'tpp_summary' => ['final_score' => 90],
        ]);
        EvaluationResponse::query()->create([
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'A',
        ]);

        $newCycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Periode Baru',
            'status' => 'active',
            'template_path' => $this->templateRelativePath,
        ]);
        app(WorkbookTemplateImporter::class)->import(
            $newCycle,
            Storage::disk('local')->path($this->templateRelativePath),
        );
        $newEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $newCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $newCycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('2 lembar')
            ->assertSee('LKE ZI')
            ->assertSee('LKE ZI Periode Baru')
            ->assertSee('Final')
            ->assertSee('Dalam pengerjaan')
            ->assertSee('1 / 2')
            ->assertSee('Unduh Excel')
            ->assertSee(route('evaluations.export', $this->evaluation), false);

        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.index', ['year' => 2026, 'status' => 'final']))
            ->assertOk()
            ->assertSee('1 lembar')
            ->assertSee('LKE ZI')
            ->assertSee('Unduh Excel')
            ->assertSee(route('evaluations.export', $this->evaluation), false)
            ->assertDontSee('LKE ZI Periode Baru');

        $this->get(route('unit.worksheets.index', ['year' => 2027, 'status' => 'process']))
            ->assertOk()
            ->assertSee('1 lembar')
            ->assertSee('LKE ZI Periode Baru')
            ->assertDontSee('Unduh Excel');

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.export', $this->evaluation))
            ->assertOk()
            ->assertDownload('LKE-ZI-UNIT-1-2026.xlsx');

        $otherUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-OTHER',
            'name' => 'Unit Kerja Lain',
        ]);
        $otherEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $newCycle->id,
            'organization_unit_id' => $otherUnit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('unit.worksheets.dashboard', $otherEvaluation))
            ->assertForbidden();

        $this->assertDatabaseHas('evaluations', [
            'id' => $newEvaluation->id,
            'status' => Evaluation::STATUS_DRAFT,
        ]);
    }

    public function test_tpp_dashboard_summarizes_assigned_units_and_links_to_assessment_details(): void
    {
        $this->evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $secondUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-2',
            'name' => 'Unit Kerja Kedua',
        ]);
        $secondEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $this->evaluation->evaluation_cycle_id,
            'organization_unit_id' => $secondUnit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $secondEvaluation->evaluation_cycle_id,
            'organization_unit_id' => $secondEvaluation->organization_unit_id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->tpp)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Unit kerja dinilai')
            ->assertSee('2 penugasan')
            ->assertSee('Progres penilaian per unit kerja')
            ->assertSee('role="progressbar"', false)
            ->assertSee('Unit Kerja Contoh')
            ->assertSee('Unit Kerja Kedua')
            ->assertSee('Tahun 2026')
            ->assertSee('Progres penilaian TPP')
            ->assertSee('Lanjutkan pengerjaan')
            ->assertSee('Lihat detail')
            ->assertSee(route('tpp.evaluations.dashboard', $secondEvaluation), false);

        $this->actingAs($this->tpp)
            ->get(route('tpp.evaluations.dashboard', $secondEvaluation))
            ->assertOk()
            ->assertSee('Detail hasil penilaian')
            ->assertSee('Penilaian Mandiri Unit Kerja')
            ->assertSee('Penilaian TPP');
    }

    public function test_assigned_tpp_cannot_return_a_unit_submission_for_revision(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin Bobot',
            'email' => 'weight-admin@example.test',
            'password' => 'Password-Admin-Weights-123',
            'role' => User::ROLE_ADMIN,
        ]);
        $this->actingAs($admin)
            ->put(route('admin.cycles.weights', $this->evaluation->evaluation_cycle_id), [
                'weights' => [$this->criterion->id => 9],
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('evaluation_criteria', [
            'id' => $this->criterion->id,
            'weight' => 9,
        ]);

        $this->actingAs($this->unitAdmin)
            ->post(route('evaluations.unit.submit', $this->evaluation))
            ->assertSessionHasErrors('responses');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $this->evaluation), [
                'responses' => [
                    $this->criterion->id => ['answer' => 'B'],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->unitAdmin)
            ->post(route('evaluations.unit.submit', $this->evaluation))
            ->assertRedirect(route('dashboard'));

        $this->actingAs($this->tpp)
            ->post(route('evaluations.tpp.submit', $this->evaluation))
            ->assertSessionHasErrors('responses');

        EvaluationAssignment::query()
            ->where('evaluation_cycle_id', $this->evaluation->evaluation_cycle_id)
            ->where('organization_unit_id', $this->evaluation->organization_unit_id)
            ->update([
                'unit_deadline_at' => now()->addDay(),
                'tpp_deadline_at' => now()->addDays(2),
            ]);

        $otherTpp = User::query()->create([
            'name' => 'TPP Lain',
            'email' => 'other-tpp@example.test',
            'password' => 'Password-TPP-Other-123',
            'role' => User::ROLE_TPP,
        ]);
        $this->actingAs($otherTpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertForbidden();

        $this->actingAs($this->tpp)
            ->post('/evaluations/'.$this->evaluation->id.'/tpp/return')
            ->assertNotFound();

        $this->assertDatabaseHas('evaluations', [
            'id' => $this->evaluation->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
            'revision_note' => null,
        ]);
        $this->assertDatabaseHas('evaluation_assignments', [
            'evaluation_cycle_id' => $this->evaluation->evaluation_cycle_id,
            'organization_unit_id' => $this->evaluation->organization_unit_id,
            'unit_deadline_at' => now()->addDay(),
            'tpp_deadline_at' => now()->addDays(2),
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $this->evaluation))
            ->assertOk()
            ->assertSee('Lembar kerja telah dikirim dan dikunci');
    }

    public function test_worksheet_renders_excel_hierarchy_and_allows_out_of_order_sections(): void
    {
        $template = 'templates/hierarchical-workflow-test.xlsx';
        $this->createHierarchicalTemplate($template);
        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Bertingkat',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, Storage::disk('local')->path($template));
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_DRAFT,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $criteria = $cycle->criteria()->whereNotNull('answer_type')->get()->keyBy('source_row');
        $this->assertSame('choice', $criteria[6]->answer_type);
        $this->assertSame(['Ya', 'Tidak'], $criteria[6]->answer_options);
        $this->assertSame('Ya/Tidak', $criteria[6]->answer_definition);
        $this->assertSame('Pilih Ya jika sesuai, selain itu Tidak.', $criteria[6]->guideline);
        $this->assertSame(8.0, (float) $criteria[6]->weight);
        $this->assertSame('choice', $criteria[9]->answer_type);
        $this->assertSame(['A', 'B', 'C', 'D'], $criteria[9]->answer_options);
        $this->assertSame('number', $criteria[11]->answer_type);
        $this->assertSame('0.000000', $criteria[11]->answer_min);
        $this->assertSame('4.000000', $criteria[11]->answer_max);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $evaluation))
            ->assertOk()
            ->assertSee('I. PEMENUHAN')
            ->assertSee('1. Manajemen Perubahan')
            ->assertSee('i. Penyusunan Tim Kerja')
            ->assertSee('a. Kriteria A')
            ->assertSee('b. Kriteria B')
            ->assertSee('Panduan pengisian')
            ->assertSee('Pilih Ya jika sesuai, selain itu Tidak.')
            ->assertSee('ii. Rencana pembangunan zona integritas')
            ->assertSee('iii. Penilaian angka')
            ->assertSee('Belum diisi')
            ->assertSee('<details class="group rounded-xl border border-slate-200 bg-white shadow-sm">', false)
            ->assertSee('Tampilkan')
            ->assertSee('responses['.$criteria[6]->id.'][answer]', false)
            ->assertDontSee('name="responses['.$criteria[9]->id.'][answer]"', false)
            ->assertSee('type="radio"', false)
            ->assertSee('class="choice-option', false)
            ->assertSee('value="Ya"', false)
            ->assertSee('value="Tidak"', false)
            ->assertDontSee('<option value="Ya">', false);

        $worksheet = app(EvaluationWorksheetProgress::class)->build($evaluation, 'unit');
        $firstStepId = $worksheet['steps'][0]['id'];
        $secondStepId = $worksheet['steps'][1]['id'];
        $thirdStepId = $worksheet['steps'][2]['id'];

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'section' => $secondStepId,
                'responses' => [
                    $criteria[9]->id => ['answer' => 'A'],
                ],
            ])
            ->assertRedirect();
        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', ['evaluation' => $evaluation, 'section' => $secondStepId]))
            ->assertOk()
            ->assertSee('Lengkap · 1 / 1 butir');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                ],
            ])
            ->assertRedirect();
        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', ['evaluation' => $evaluation, 'section' => $firstStepId]))
            ->assertOk()
            ->assertSee('Sebagian terisi · 1 / 2 butir');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'responses' => [
                    $criteria[7]->id => ['answer' => 'Tidak'],
                ],
                'section' => $firstStepId,
                'next_step' => '1',
            ])
            ->assertRedirect(route('evaluations.unit', [
                'evaluation' => $evaluation,
                'section' => $secondStepId,
            ]));

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', ['evaluation' => $evaluation, 'section' => $secondStepId]))
            ->assertOk()
            ->assertSee('name="responses['.$criteria[9]->id.'][answer]"', false)
            ->assertDontSee('name="responses['.$criteria[11]->id.'][answer]"', false);

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'section' => $secondStepId,
                'responses' => [
                    $criteria[9]->id => ['answer' => 'Z'],
                ],
            ])
            ->assertSessionHasErrors('responses.'.$criteria[9]->id.'.answer');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'section' => $secondStepId,
                'responses' => [
                    $criteria[9]->id => ['answer' => 'A'],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'section' => $thirdStepId,
                'responses' => [
                    $criteria[11]->id => ['answer' => '5'],
                ],
            ])
            ->assertSessionHasErrors('responses.'.$criteria[11]->id.'.answer');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'section' => $thirdStepId,
                'responses' => [
                    $criteria[11]->id => ['answer' => '4'],
                ],
            ])
            ->assertRedirect();
        $this->assertTrue(app(EvaluationWorksheetProgress::class)->build($evaluation->fresh(), 'unit')['is_complete']);

        $evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', [
                'evaluation' => $evaluation,
                'section' => $thirdStepId,
            ]))
            ->assertOk()
            ->assertSee('Isi angka antara nol sampai empat.')
            ->assertSee('responses['.$criteria[11]->id.'][answer]', false)
            ->assertSee('Indeks 1 ·')
            ->assertSee('Belum diisi');

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $evaluation), [
                'section' => $thirdStepId,
                'responses' => [
                    $criteria[11]->id => ['answer' => '3'],
                ],
            ])
            ->assertRedirect();
        $tppProgress = app(EvaluationWorksheetProgress::class)->build($evaluation->fresh(), 'tpp');
        $this->assertTrue($tppProgress['steps'][2]['complete']);
        $this->assertFalse($tppProgress['steps'][0]['complete']);
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', [
                'evaluation' => $evaluation,
                'section' => $thirdStepId,
            ]))
            ->assertOk()
            ->assertSee('Lengkap · 1 / 1 butir');

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $evaluation), [
                'section' => $firstStepId,
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                    $criteria[7]->id => ['answer' => 'Tidak'],
                ],
            ])
            ->assertRedirect();
        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $evaluation), [
                'section' => $secondStepId,
                'responses' => [
                    $criteria[9]->id => ['answer' => 'A'],
                ],
            ])
            ->assertRedirect();
        $this->assertTrue(app(EvaluationWorksheetProgress::class)->build($evaluation->fresh(), 'tpp')['is_complete']);

        $evaluation->update(['status' => Evaluation::STATUS_FINAL]);
        $stepCount = count(app(EvaluationWorksheetProgress::class)->build($evaluation->fresh(), 'unit')['steps']);
        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $evaluation))
            ->assertOk()
            ->assertSee('Indeks 1 dari '.$stepCount)
            ->assertSee('Kriteria A')
            ->assertDontSee('Kriteria D');
    }

    public function test_repeated_adjacent_heading_text_does_not_create_a_false_hierarchy_level(): void
    {
        $template = 'templates/repeated-heading-test.xlsx';
        $this->createHierarchicalTemplate($template);

        $path = Storage::disk('local')->path($template);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->setCellValue('E8', 'ii.');
        $sheet->setCellValue('F8', 'Komitmen Pimpinan');
        $sheet->setCellValue('G8', 'Komitmen Pimpinan');
        $sheet->setCellValue('F9', '-');
        $sheet->setCellValue('G9', 'Pimpinan berkomitmen terhadap reformasi birokrasi');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Judul Berulang',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');

        $this->assertSame('ii. Komitmen Pimpinan', $criteria[8]->label);
        $this->assertSame($criteria[4]->id, $criteria[8]->parent_id);
        $this->assertSame($criteria[8]->id, $criteria[9]->parent_id);

        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_DRAFT,
        ]);
        $progress = app(EvaluationWorksheetProgress::class);

        foreach (['unit', 'tpp'] as $mode) {
            $worksheet = $progress->build($evaluation, $mode);
            $step = collect($worksheet['steps'])->first(fn (array $candidate): bool => in_array(
                $criteria[9]->id,
                array_map(fn (array $node): int => (int) $node['criterion']->id, $candidate['nodes']),
                true,
            ));

            $this->assertNotNull($step);
            $this->assertSame('ii. Komitmen Pimpinan', $step['breadcrumb'][array_key_last($step['breadcrumb'])]);
        }
    }

    public function test_tpp_percentage_answer_is_calculated_from_tpp_detail_rows_without_manual_input(): void
    {
        $template = 'templates/tpp-auto-answer-test.xlsx';
        $path = Storage::disk('local')->path($template);
        copy(Storage::disk('local')->path($this->templateRelativePath), $path);

        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->setCellValue('J2', '%');
        $sheet->setCellValue('K2', '=K4/K3');
        $sheet->setCellValue('P2', 1);
        $sheet->setCellValue('L2', '=K2*H2');
        $sheet->setCellValue('Q2', '=P2*H2');
        $sheet->getStyle('K2')->getNumberFormat()->setFormatCode('0.00%');
        $sheet->getStyle('P2')->getNumberFormat()->setFormatCode('0.00%');

        foreach ([3 => 'Jumlah yang harus melaporkan', 4 => 'Jumlah yang sudah melaporkan'] as $row => $label) {
            $sheet->setCellValue('G'.$row, $label);
            $sheet->setCellValue('J'.$row, 'Jumlah');
        }

        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Persentase Otomatis TPP',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        $this->assertTrue($criteria[2]->unit_answer_is_formula);
        $this->assertTrue($criteria[2]->tpp_answer_is_formula);

        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        foreach ([3 => '40', 4 => '40'] as $row => $answer) {
            EvaluationResponse::query()->create([
                'evaluation_id' => $evaluation->id,
                'evaluation_criterion_id' => $criteria[$row]->id,
                'tpp_answer' => $answer,
            ]);
        }

        $worksheet = app(EvaluationWorksheetProgress::class)->build($evaluation, 'tpp');
        $this->assertSame(2, $worksheet['total']);
        $this->assertNotContains($criteria[2]->id, $worksheet['unlocked_ids']);
        $this->assertContains($criteria[2]->id, $worksheet['calculated_annotation_ids']);

        $scorer = app(WorkbookFormulaScorer::class);
        $answers = $scorer->calculatedAnswers($evaluation, 'tpp');
        $this->assertSame('100.00%', $answers[$criteria[2]->id]);

        $populatedWorkbook = $scorer->populate($evaluation);
        $populatedSheet = $populatedWorkbook->getSheetByName('Jawaban');
        $this->assertSame('=P4/P3', $populatedSheet->getCell('P2')->getValue());
        $populatedWorkbook->disconnectWorksheets();

        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $evaluation))
            ->assertOk()
            ->assertSee('100.00%')
            ->assertDontSee('name="responses['.$criteria[2]->id.'][answer]"', false)
            ->assertSee('responses['.$criteria[2]->id.'][note]', false);
    }

    public function test_worksheets_display_scores_and_percentages_calculated_by_template_formulas(): void
    {
        $path = Storage::disk('local')->path($this->templateRelativePath);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->getStyle('L2:Q2')->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('M2')->getNumberFormat()->setFormatCode('0.00%');
        $sheet->getStyle('R2')->getNumberFormat()->setFormatCode('0.00%');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        EvaluationResponse::query()->create([
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'B',
            'tpp_answer' => 'A',
        ]);

        $values = app(WorkbookFormulaScorer::class)->worksheetValues($this->evaluation);
        $this->assertSame('4.00', $values['scores']['unit'][$this->criterion->id]['score']);
        $this->assertSame('50.00%', $values['scores']['unit'][$this->criterion->id]['percent']);
        $this->assertSame('8.00', $values['scores']['tpp'][$this->criterion->id]['score']);
        $this->assertSame('100.00%', $values['scores']['tpp'][$this->criterion->id]['percent']);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $this->evaluation))
            ->assertOk()
            ->assertSee('Bobot')
            ->assertSee('Nilai Unit')
            ->assertSee('4.00')
            ->assertSee('50.00%')
            ->assertSee('Persentase TPP')
            ->assertSee('100.00%');

        $this->evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $this->evaluation))
            ->assertOk()
            ->assertSee('Nilai TPP')
            ->assertSee('8.00')
            ->assertSee('100.00%')
            ->assertSee('Nilai Unit')
            ->assertSee('4.00')
            ->assertSee('50.00%');

        $this->actingAs($this->tpp)
            ->get(route('tpp.results.show', $this->evaluation))
            ->assertOk()
            ->assertSee('Nilai TPP')
            ->assertSee('8.00')
            ->assertSee('100.00%')
            ->assertSee('Nilai Unit')
            ->assertSee('4.00')
            ->assertSee('50.00%');
    }

    public function test_score_weight_fallback_formats_unit_and_tpp_ratios_as_percentages(): void
    {
        $path = Storage::disk('local')->path($this->templateRelativePath);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->setCellValue('M2', null);
        $sheet->setCellValue('R2', null);
        $sheet->getStyle('L2')->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('M2')->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('Q2')->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('R2')->getNumberFormat()->setFormatCode('0.00');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        EvaluationResponse::query()->create([
            'evaluation_id' => $this->evaluation->id,
            'evaluation_criterion_id' => $this->criterion->id,
            'unit_answer' => 'A',
            'tpp_answer' => 'B',
        ]);

        $scores = app(WorkbookFormulaScorer::class)->worksheetValues($this->evaluation)['scores'];

        $this->assertSame('8.00', $scores['unit'][$this->criterion->id]['score']);
        $this->assertSame('100.00%', $scores['unit'][$this->criterion->id]['percent']);
        $this->assertSame('4.00', $scores['tpp'][$this->criterion->id]['score']);
        $this->assertSame('50.00%', $scores['tpp'][$this->criterion->id]['percent']);
    }

    public function test_unit_and_tpp_worksheets_show_scores_for_each_hierarchy_level(): void
    {
        $template = 'templates/hierarchical-workflow-test.xlsx';
        $this->createHierarchicalTemplate($template);
        $path = Storage::disk('local')->path($template);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');

        foreach ([
            2 => [60, 57.110119, 0.951835, 51.353744, 0.855895],
            3 => [30, 27.395833, 0.913194, 24.544458, 0.818149],
            4 => [4, 3.333333, 0.833333, 2.59625, 0.6490625],
            5 => [0.5, 0.5, 1, 0.5, 1],
        ] as $row => [$weight, $unitScore, $unitPercent, $tppScore, $tppPercent]) {
            $sheet->setCellValue('H'.$row, $weight);
            $sheet->setCellValue('L'.$row, $unitScore);
            $sheet->setCellValue('M'.$row, $unitPercent);
            $sheet->setCellValue('Q'.$row, $tppScore);
            $sheet->setCellValue('R'.$row, $tppPercent);
        }
        foreach ([2, 3, 4, 5] as $row) {
            $sheet->getStyle('L'.$row)->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle('M'.$row)->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle('Q'.$row)->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle('R'.$row)->getNumberFormat()->setFormatCode('0.00%');
        }
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Nilai Hierarki',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        foreach ([2, 3, 4, 5] as $row) {
            $this->assertTrue($criteria[$row]->is_scored);
        }

        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $evaluation))
            ->assertOk()
            ->assertSee('A. PENGUNGKIT')
            ->assertSee('I. PEMENUHAN')
            ->assertSee('1. Manajemen Perubahan')
            ->assertSee('i. Penyusunan Tim Kerja')
            ->assertSee('Bobot')
            ->assertSee('Nilai Unit')
            ->assertSee('57.11')
            ->assertSee('95.18%')
            ->assertSee('3.33')
            ->assertSee('83.33%');

        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $evaluation))
            ->assertOk()
            ->assertSee('A. PENGUNGKIT')
            ->assertSee('I. PEMENUHAN')
            ->assertSee('1. Manajemen Perubahan')
            ->assertSee('i. Penyusunan Tim Kerja')
            ->assertSee('Bobot')
            ->assertSee('Nilai TPP')
            ->assertSee('51.35')
            ->assertSee('85.59%')
            ->assertSee('2.60')
            ->assertSee('64.91%');
    }

    public function test_hierarchy_scores_and_percentages_recalculate_from_saved_unit_and_tpp_answers(): void
    {
        $template = 'templates/hierarchical-workflow-test.xlsx';
        $this->createHierarchicalTemplate($template);
        $path = Storage::disk('local')->path($template);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');

        foreach ([
            2 => 60,
            3 => 30,
            4 => 4,
            5 => 0.5,
        ] as $row => $weight) {
            $sheet->setCellValue('H'.$row, $weight);
            $sheet->setCellValue('L'.$row, '=SUM(L'.($row + 1).')');
            $sheet->setCellValue('Q'.$row, '=SUM(Q'.($row + 1).')');
            $sheet->setCellValue('M'.$row, 1);
            $sheet->setCellValue('R'.$row, 1);
        }
        $sheet->setCellValue('L5', '=AVERAGE(L6:L7)*H5');
        $sheet->setCellValue('Q5', '=AVERAGE(Q6:Q7)*H5');
        foreach ([6, 7] as $row) {
            $sheet->setCellValue('L'.$row, '=IF(K'.$row.'="Ya",1,IF(K'.$row.'="Tidak",0,"Blm Diisi"))');
            $sheet->setCellValue('Q'.$row, '=IF(P'.$row.'="Ya",1,IF(P'.$row.'="Tidak",0,"Blm Diisi"))');
        }
        foreach ([2, 3, 4, 5] as $row) {
            $sheet->getStyle('L'.$row)->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle('M'.$row)->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle('Q'.$row)->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle('R'.$row)->getNumberFormat()->setFormatCode('0.00%');
        }
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Realtime Hierarki',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->postJson(route('evaluations.unit.preview-scores', $evaluation), [
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('scores.'.$criteria[2]->id.'.score', '0.50')
            ->assertJsonPath('scores.'.$criteria[2]->id.'.percent', '0.83%')
            ->assertJsonPath('scores.'.$criteria[5]->id.'.percent', '100.00%');

        $this->assertDatabaseMissing('evaluation_responses', [
            'evaluation_id' => $evaluation->id,
            'evaluation_criterion_id' => $criteria[6]->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                ],
            ])
            ->assertRedirect();

        $unitScores = app(WorkbookFormulaScorer::class)->worksheetValues($evaluation->fresh())['scores']['unit'];
        foreach ([2, 3, 4, 5] as $row) {
            $this->assertSame('0.50', $unitScores[$criteria[$row]->id]['score']);
        }
        $this->assertSame('100.00%', $unitScores[$criteria[5]->id]['percent']);
        $this->assertSame('12.50%', $unitScores[$criteria[4]->id]['percent']);
        $this->assertSame('1.67%', $unitScores[$criteria[3]->id]['percent']);
        $this->assertSame('0.83%', $unitScores[$criteria[2]->id]['percent']);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $evaluation))
            ->assertOk()
            ->assertSee('Nilai Unit')
            ->assertSee('0.50')
            ->assertSee('100.00%')
            ->assertSee('12.50%')
            ->assertSee('1.67%')
            ->assertSee('0.83%');

        $evaluation->update(['status' => Evaluation::STATUS_UNIT_SUBMITTED]);
        EvaluationResponse::query()
            ->where('evaluation_id', $evaluation->id)
            ->where('evaluation_criterion_id', $criteria[6]->id)
            ->update(['tpp_answer' => 'Tidak']);

        $this->actingAs($this->tpp)
            ->postJson(route('evaluations.tpp.preview-scores', $evaluation), [
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('scores.'.$criteria[2]->id.'.score', '0.50')
            ->assertJsonPath('scores.'.$criteria[2]->id.'.percent', '0.83%');

        $this->assertDatabaseHas('evaluation_responses', [
            'evaluation_id' => $evaluation->id,
            'evaluation_criterion_id' => $criteria[6]->id,
            'tpp_answer' => 'Tidak',
        ]);

        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', $evaluation))
            ->assertOk()
            ->assertSee('Nilai TPP')
            ->assertSee('0.00%');

        $tppScores = app(WorkbookFormulaScorer::class)->worksheetValues($evaluation->fresh())['scores']['tpp'];
        foreach ([2, 3, 4, 5] as $row) {
            $this->assertSame('0.00', $tppScores[$criteria[$row]->id]['score']);
            $this->assertSame('0.00%', $tppScores[$criteria[$row]->id]['percent']);
        }
    }

    public function test_live_preview_calculates_parent_scores_when_sibling_indexes_are_empty(): void
    {
        $template = 'templates/hierarchical-partial-preview-test.xlsx';
        $this->createHierarchicalTemplate($template);
        $path = Storage::disk('local')->path($template);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');

        foreach ([2 => 60, 3 => 30, 4 => 5, 5 => 1, 8 => 1, 10 => 1] as $row => $weight) {
            $sheet->setCellValue('H'.$row, $weight);
        }
        $sheet->setCellValue('L2', '=SUM(L3)');
        $sheet->setCellValue('L3', '=SUM(L4)');
        $sheet->setCellValue('L4', '=SUM(L5,L8,L10)');
        $sheet->setCellValue('L5', '=AVERAGE(L6:L7)*H5');
        $sheet->setCellValue('L8', '=AVERAGE(L9)*H8');
        $sheet->setCellValue('L10', '=AVERAGE(L11)*H10');
        foreach ([6, 7, 9, 11] as $row) {
            $sheet->setCellValue('L'.$row, '=IF(K'.$row.'="Ya",1,IF(K'.$row.'="Tidak",0,"Blm Diisi"))');
            $sheet->setCellValue('Q'.$row, '=IF(P'.$row.'="Ya",1,IF(P'.$row.'="Tidak",0,"Blm Diisi"))');
        }
        $sheet->setCellValue('J9', 'Ya/Tidak');
        $sheet->setCellValue('J11', 'Ya/Tidak');
        foreach ([2, 3, 4, 5, 8, 10] as $row) {
            $sheet->setCellValue('M'.$row, '=IFERROR(L'.$row.'/H'.$row.',0)');
            $sheet->setCellValue('Q'.$row, '=SUM(Q'.($row + 1).')');
            $sheet->setCellValue('R'.$row, '=IFERROR(Q'.$row.'/H'.$row.',0)');
            $sheet->getStyle('L'.$row)->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle('M'.$row)->getNumberFormat()->setFormatCode('0.00%');
        }
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Pratinjau Hierarki Parsial',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->postJson(route('evaluations.unit.preview-scores', $evaluation), [
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('scores.'.$criteria[4]->id.'.score', '1.00')
            ->assertJsonPath('scores.'.$criteria[4]->id.'.percent', '20.00%')
            ->assertJsonPath('scores.'.$criteria[3]->id.'.score', '1.00')
            ->assertJsonPath('scores.'.$criteria[2]->id.'.score', '1.00');

        $this->assertDatabaseMissing('evaluation_responses', [
            'evaluation_id' => $evaluation->id,
            'evaluation_criterion_id' => $criteria[6]->id,
        ]);

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $evaluation), [
                'responses' => [
                    $criteria[6]->id => ['answer' => 'Ya'],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', $evaluation))
            ->assertOk()
            ->assertSee('20.00%')
            ->assertSee('Nilai Unit');
    }

    public function test_percentage_formulas_return_numeric_scores_when_they_yield_100_percent_text(): void
    {
        $template = 'templates/percentage-text-score-test.xlsx';
        $path = Storage::disk('local')->path($template);
        copy(Storage::disk('local')->path($this->templateRelativePath), $path);

        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->setCellValue('G2', '- Persentase penyelesaian');
        $sheet->setCellValue('J2', '%');
        $sheet->setCellValue('K2', '=IF(OR(K3="",K4=""),"#DIV/0!",IF(AND(K3=0,K4=0),"100%",IF(K3<K4,"100%",K4/K3)))');
        $sheet->setCellValue('P2', '=IF(OR(P3="",P4=""),"#DIV/0!",IF(AND(P3=0,P4=0),"100%",IF(P3<P4,"100%",P4/P3)))');
        $sheet->setCellValue('L2', '=IF(J2="%",K2,0)');
        $sheet->setCellValue('Q2', '=IF(J2="%",P2,0)');
        $sheet->getStyle('K2')->getNumberFormat()->setFormatCode('0.00%');
        $sheet->getStyle('P2')->getNumberFormat()->setFormatCode('0.00%');

        foreach ([3 => 'Jumlah yang harus ditindaklanjuti', 4 => 'Jumlah yang selesai'] as $row => $label) {
            $sheet->setCellValue('G'.$row, $label);
            $sheet->setCellValue('J'.$row, 'Jumlah');
        }

        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2028,
            'name' => 'LKE ZI Persentase Skor 100%',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);

        foreach ([3, 4] as $row) {
            EvaluationResponse::query()->create([
                'evaluation_id' => $evaluation->id,
                'evaluation_criterion_id' => $criteria[$row]->id,
                'unit_answer' => '0',
                'tpp_answer' => '0',
            ]);
        }

        $scorer = app(WorkbookFormulaScorer::class);
        $scorer->refreshScores($evaluation, 'unit');
        $scorer->refreshScores($evaluation, 'tpp');

        $this->assertDatabaseHas('evaluation_responses', [
            'evaluation_id' => $evaluation->id,
            'evaluation_criterion_id' => $criteria[2]->id,
            'unit_score' => 1,
            'tpp_score' => 1,
        ]);
    }

    public function test_index_with_child_questions_is_only_a_heading_in_unit_and_tpp_sheets(): void
    {
        $template = 'templates/heading-index-test.xlsx';
        $this->createHierarchicalTemplate($template);

        $path = Storage::disk('local')->path($template);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->insertNewRowBefore(10, 3);
        $sheet->setCellValue('J8', '%');
        $sheet->setCellValue('I8', 'Penilaian indeks ini mengacu pada jawaban butir-butir di bawahnya.');
        $sheet->setCellValue('J9', '%');
        $sheet->setCellValue('K9', '=K10/K12');
        $sheet->setCellValue('P9', '=P10/P12');
        $sheet->setCellValue('K14', '=K10/K12');
        foreach ([10 => 'Jumlah pengaduan diterima', 11 => 'Jumlah pengaduan diproses', 12 => 'Jumlah pengaduan selesai'] as $row => $label) {
            $sheet->setCellValue('F'.$row, '-');
            $sheet->setCellValue('G'.$row, $label);
            $sheet->setCellValue('H'.$row, 1);
            $sheet->setCellValue('J'.$row, 'Jumlah');
        }
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2027,
            'name' => 'LKE ZI Isian Bertingkat',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        $this->assertNull($criteria[8]->answer_type);
        $this->assertSame('%', $criteria[8]->answer_definition);
        $this->assertTrue($criteria[9]->unit_answer_is_formula);
        $this->assertTrue($criteria[9]->tpp_answer_is_formula);
        $this->assertTrue($criteria[14]->unit_answer_is_formula);
        $this->assertFalse($criteria[14]->tpp_answer_is_formula);
        $criteria[8]->update(['answer_type' => 'number']);
        $unitEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        $otherUnit = OrganizationUnit::query()->create([
            'code' => 'UNIT-COMPOUND',
            'name' => 'Unit Kerja Compound',
        ]);
        $tppEvaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $otherUnit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
        ]);
        EvaluationAssignment::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $otherUnit->id,
            'evaluator_user_id' => $this->tpp->id,
        ]);
        foreach ([6 => 'Ya', 7 => 'Tidak'] as $row => $answer) {
            foreach ([$unitEvaluation, $tppEvaluation] as $evaluation) {
                EvaluationResponse::query()->create([
                    'evaluation_id' => $evaluation->id,
                    'evaluation_criterion_id' => $criteria[$row]->id,
                    'unit_answer' => $answer,
                    'tpp_answer' => 'A',
                ]);
            }
        }
        EvaluationResponse::query()->create([
            'evaluation_id' => $unitEvaluation->id,
            'evaluation_criterion_id' => $criteria[9]->id,
            'unit_answer' => '99',
            'tpp_answer' => '99',
        ]);
        EvaluationResponse::query()->create([
            'evaluation_id' => $tppEvaluation->id,
            'evaluation_criterion_id' => $criteria[9]->id,
            'unit_answer' => '99',
            'unit_explanation' => 'Catatan Unit pada jawaban otomatis.',
            'unit_evidence' => 'https://example.test/evidence-otomatis',
        ]);

        $progress = app(EvaluationWorksheetProgress::class);
        $unitWorksheet = $progress->build($unitEvaluation->fresh(), 'unit');
        $indexStep = $unitWorksheet['steps'][1];
        $this->assertSame(5, $unitWorksheet['total']);
        $this->assertSame(3, $indexStep['total']);
        $this->assertNotContains($criteria[8]->id, $unitWorksheet['unlocked_ids']);
        $this->assertNotContains($criteria[9]->id, $unitWorksheet['unlocked_ids']);
        $this->assertContains($criteria[10]->id, $unitWorksheet['unlocked_ids']);
        $this->assertContains($criteria[11]->id, $unitWorksheet['unlocked_ids']);
        $this->assertContains($criteria[12]->id, $unitWorksheet['unlocked_ids']);
        $this->assertNotContains($criteria[14]->id, $unitWorksheet['unlocked_ids']);
        $this->assertContains($criteria[14]->id, $unitWorksheet['calculated_annotation_ids']);
        $this->assertCount(2, $unitWorksheet['steps']);

        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', [
                'evaluation' => $unitEvaluation,
                'section' => $indexStep['id'],
            ]))
            ->assertOk()
            ->assertSee('ii. Rencana pembangunan zona integritas')
            ->assertDontSee('responses['.$criteria[8]->id.'][answer]')
            ->assertDontSee('responses['.$criteria[9]->id.'][answer]')
            ->assertSee('responses['.$criteria[9]->id.'][explanation]', false)
            ->assertSee('responses['.$criteria[9]->id.'][evidence]', false)
            ->assertSee('Hasil otomatis Excel')
            ->assertSee('Penilaian indeks ini mengacu pada jawaban butir-butir di bawahnya.')
            ->assertSee('Lengkapi butir manual terkait pada subbagian ini')
            ->assertSee('Kriteria C')
            ->assertSee('Jumlah pengaduan diterima')
            ->assertSee('Jumlah pengaduan diproses')
            ->assertSee('Jumlah pengaduan selesai')
            ->assertDontSee('iii. Penilaian angka')
            ->assertSee('0 / 3 jawaban pada indeks ini');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $unitEvaluation), [
                'section' => $indexStep['id'],
                'responses' => [
                    $criteria[9]->id => [
                        'explanation' => 'Catatan Unit untuk nilai otomatis.',
                        'evidence' => 'https://example.test/evidence-unit-otomatis',
                    ],
                ],
            ])
            ->assertRedirect();
        $unitCalculatedResponse = EvaluationResponse::query()
            ->where('evaluation_id', $unitEvaluation->id)
            ->where('evaluation_criterion_id', $criteria[9]->id)
            ->firstOrFail();
        $this->assertSame('99', $unitCalculatedResponse->unit_answer);
        $this->assertSame('Catatan Unit untuk nilai otomatis.', $unitCalculatedResponse->unit_explanation);
        $this->assertSame('https://example.test/evidence-unit-otomatis', $unitCalculatedResponse->unit_evidence);

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $unitEvaluation), [
                'section' => $indexStep['id'],
                'responses' => [
                    $criteria[8]->id => ['answer' => '50'],
                ],
            ])
            ->assertSessionHasErrors('responses');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $unitEvaluation), [
                'section' => $indexStep['id'],
                'responses' => [
                    $criteria[9]->id => ['answer' => '50'],
                ],
            ])
            ->assertSessionHasErrors('responses.'.$criteria[9]->id.'.answer');

        $this->actingAs($this->unitAdmin)
            ->put(route('evaluations.unit.save', $unitEvaluation), [
                'section' => $indexStep['id'],
                'responses' => [
                    $criteria[10]->id => ['answer' => '2'],
                    $criteria[11]->id => ['answer' => '1'],
                    $criteria[12]->id => ['answer' => '1'],
                ],
            ])
            ->assertRedirect();

        $scorer = app(WorkbookFormulaScorer::class);
        $calculatedAnswers = $scorer->calculatedAnswers($unitEvaluation->fresh(), 'unit');
        $this->assertSame('2', $calculatedAnswers[$criteria[9]->id]);
        $this->actingAs($this->unitAdmin)
            ->get(route('evaluations.unit', [
                'evaluation' => $unitEvaluation,
                'section' => $indexStep['id'],
            ]))
            ->assertOk()
            ->assertSee('<strong>2</strong>', false);
        $populatedWorkbook = $scorer->populate($unitEvaluation->fresh());
        $populatedSheet = $populatedWorkbook->getSheetByName('Jawaban');
        $this->assertSame('=K10/K12', $populatedSheet->getCell('K9')->getValue());
        $this->assertSame('=P10/P12', $populatedSheet->getCell('P9')->getValue());
        $this->assertSame('=K10/K12', $populatedSheet->getCell('K14')->getValue());
        $populatedWorkbook->disconnectWorksheets();

        $unitEvaluation->update(['status' => Evaluation::STATUS_FINAL]);
        $exportPath = app(EvaluationWorkbookExporter::class)->export($unitEvaluation->fresh());
        $exportedWorkbook = IOFactory::load($exportPath);
        $exportedSheet = $exportedWorkbook->getSheetByName('Jawaban');
        $this->assertSame('Catatan Unit untuk nilai otomatis.', $exportedSheet->getCell('N9')->getValue());
        $this->assertSame('https://example.test/evidence-unit-otomatis', $exportedSheet->getCell('O9')->getValue());
        $this->assertSame('=K10/K12', $exportedSheet->getCell('K9')->getValue());
        $exportedWorkbook->disconnectWorksheets();

        $tppWorksheet = $progress->build($tppEvaluation->fresh(), 'tpp');
        $this->assertSame(6, $tppWorksheet['total']);
        $this->assertSame(3, $tppWorksheet['steps'][1]['total']);
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', [
                'evaluation' => $tppEvaluation,
                'section' => $tppWorksheet['steps'][1]['id'],
            ]))
            ->assertOk()
            ->assertSee('ii. Rencana pembangunan zona integritas')
            ->assertDontSee('responses['.$criteria[8]->id.'][answer]')
            ->assertDontSee('responses['.$criteria[9]->id.'][answer]')
            ->assertSee('responses['.$criteria[9]->id.'][note]', false)
            ->assertSee('Catatan Unit pada jawaban otomatis.')
            ->assertSee('https://example.test/evidence-otomatis')
            ->assertSee('Hasil otomatis Excel')
            ->assertSee('Penilaian indeks ini mengacu pada jawaban butir-butir di bawahnya.')
            ->assertSee('Kriteria C')
            ->assertSee('Jumlah pengaduan diterima')
            ->assertSee('Jumlah pengaduan diproses')
            ->assertSee('Jumlah pengaduan selesai')
            ->assertSee('iii. Penilaian angka')
            ->assertSee('0 / 3 jawaban pada indeks ini');

        $this->actingAs($this->tpp)
            ->put(route('evaluations.tpp.save', $tppEvaluation), [
                'section' => $tppWorksheet['steps'][1]['id'],
                'responses' => [
                    $criteria[9]->id => ['note' => 'Catatan TPP untuk jawaban otomatis.'],
                    $criteria[10]->id => ['answer' => '2'],
                    $criteria[11]->id => ['answer' => '1'],
                    $criteria[12]->id => ['answer' => '1'],
                ],
            ])
            ->assertRedirect();
        $this->assertSame(
            'Catatan TPP untuk jawaban otomatis.',
            EvaluationResponse::query()
                ->where('evaluation_id', $tppEvaluation->id)
                ->where('evaluation_criterion_id', $criteria[9]->id)
                ->firstOrFail()
                ->tpp_note,
        );

        $tppWorksheet = $progress->build($tppEvaluation->fresh(), 'tpp');
        $this->assertSame(1, $tppWorksheet['steps'][2]['total']);
        $this->assertContains($criteria[14]->id, $tppWorksheet['unlocked_ids']);
        $this->actingAs($this->tpp)
            ->get(route('evaluations.tpp', [
                'evaluation' => $tppEvaluation,
                'section' => $tppWorksheet['steps'][2]['id'],
            ]))
            ->assertOk()
            ->assertSee('Kriteria D')
            ->assertSee('Hasil otomatis:')
            ->assertSee('responses['.$criteria[14]->id.'][answer]');
    }

    public function test_score_sum_formulas_restore_same_level_subheadings_as_children(): void
    {
        $template = 'templates/formula-hierarchy-test.xlsx';
        $this->createHierarchicalTemplate($template);

        $path = Storage::disk('local')->path($template);
        $workbook = IOFactory::load($path);
        $sheet = $workbook->getSheetByName('Jawaban');
        $sheet->setCellValue('F10', 'Penyampaian Laporan Harta Kekayaan');
        $sheet->setCellValue('H10', 2);
        $sheet->setCellValue('J10', '%');
        $sheet->setCellValue('L10', '=SUM(L11,L14)');
        $sheet->setCellValue('Q10', '=SUM(Q11,Q14)');

        $sheet->setCellValue('E11', 'a.');
        $sheet->setCellValue('F11', 'Penyampaian LHKPN');
        $sheet->setCellValue('G11', null);
        $sheet->setCellValue('H11', 1);
        $sheet->setCellValue('J11', null);
        $sheet->setCellValue('L11', '=AVERAGE(L12:L13)*H11');
        $sheet->setCellValue('Q11', '=AVERAGE(Q12:Q13)*H11');

        foreach ([12 => 'Jumlah yang harus melaporkan', 13 => 'Jumlah yang sudah melaporkan', 15 => 'Jumlah yang harus melapor Non LHKPN', 16 => 'Jumlah yang sudah melapor Non LHKPN'] as $row => $label) {
            $sheet->setCellValue('F'.$row, '-');
            $sheet->setCellValue('G'.$row, $label);
            $sheet->setCellValue('H'.$row, 0.5);
            $sheet->setCellValue('J'.$row, 'Jumlah');
            $sheet->setCellValue('L'.$row, '=IF(K'.$row.'="",0,K'.$row.')');
            $sheet->setCellValue('Q'.$row, '=IF(P'.$row.'="",0,P'.$row.')');
        }

        $sheet->setCellValue('E14', 'b.');
        $sheet->setCellValue('F14', 'Penyampaian Non LHKPN');
        $sheet->setCellValue('G14', null);
        $sheet->setCellValue('H14', 1);
        $sheet->setCellValue('J14', null);
        $sheet->setCellValue('L14', '=AVERAGE(L15:L16)*H14');
        $sheet->setCellValue('Q14', '=AVERAGE(Q15:Q16)*H14');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        $cycle = EvaluationCycle::query()->create([
            'year' => 2028,
            'name' => 'LKE ZI Formula Hierarki',
            'status' => 'active',
            'template_path' => $template,
        ]);
        app(WorkbookTemplateImporter::class)->import($cycle, $path);
        $criteria = $cycle->criteria()->get()->keyBy('source_row');
        $this->assertSame($criteria[10]->id, $criteria[11]->parent_id);
        $this->assertSame($criteria[10]->id, $criteria[14]->parent_id);
        $this->assertNull($criteria[10]->answer_type);
        $this->assertNull($criteria[11]->answer_type);
        $this->assertNull($criteria[14]->answer_type);

        $evaluation = Evaluation::query()->create([
            'evaluation_cycle_id' => $cycle->id,
            'organization_unit_id' => $this->unit->id,
            'evaluator_user_id' => $this->tpp->id,
            'status' => Evaluation::STATUS_DRAFT,
        ]);
        $worksheet = app(EvaluationWorksheetProgress::class)->build($evaluation, 'unit');
        $tppWorksheet = app(EvaluationWorksheetProgress::class)->build($evaluation, 'tpp');
        $steps = array_values(array_filter(
            $worksheet['steps'],
            fn (array $step): bool => in_array('iii. Penyampaian Laporan Harta Kekayaan', $step['breadcrumb'], true),
        ));
        $tppSteps = array_values(array_filter(
            $tppWorksheet['steps'],
            fn (array $step): bool => in_array('iii. Penyampaian Laporan Harta Kekayaan', $step['breadcrumb'], true),
        ));

        $this->assertCount(2, $steps);
        $this->assertSame(array_column($steps, 'title'), array_column($tppSteps, 'title'));
        $this->assertSame('a. Penyampaian LHKPN', $steps[0]['title']);
        $this->assertSame('b. Penyampaian Non LHKPN', $steps[1]['title']);
        $this->assertSame([2, 2], array_column($steps, 'total'));
        $stepCriterionIds = array_map(
            fn (array $node): int => (int) $node['criterion']->id,
            array_merge($steps[0]['nodes'], $steps[1]['nodes']),
        );
        $this->assertSame([
            $criteria[12]->id,
            $criteria[13]->id,
            $criteria[15]->id,
            $criteria[16]->id,
        ], $stepCriterionIds);
        $this->assertNotContains($criteria[10]->id, $worksheet['unlocked_ids']);

        $populatedWorkbook = app(WorkbookFormulaScorer::class)->populate($evaluation);
        $populatedSheet = $populatedWorkbook->getSheetByName('Jawaban');
        $this->assertSame('=SUM(L11,L14)', $populatedSheet->getCell('L10')->getValue());
        $this->assertSame('=SUM(Q11,Q14)', $populatedSheet->getCell('Q10')->getValue());
        $populatedWorkbook->disconnectWorksheets();
    }

    private function createTemplate(): void
    {
        $workbook = new Spreadsheet;
        $summary = $workbook->getActiveSheet();
        $summary->setTitle('Utama');
        $summary->setCellValue('B1', 'LEMBAR KERJA EVALUASI ZONA INTEGRITAS');
        $summary->setCellValue('B2', 'WBK');
        $summary->setCellValue('B5', 'A.');
        $summary->setCellValue('C5', 'PENGUNGKIT');
        $summary->setCellValue('E6', '1. MANAJEMEN PERUBAHAN');
        $summary->setCellValue('H5', 8);
        $summary->setCellValue('H6', 8);
        $summary->setCellValue('I6', '=Jawaban!Q2');
        $summary->setCellValue('J6', 0);
        $summary->setCellValue('K6', '=SUM(I6:J6)');
        $summary->setCellValue('L6', '=K6/H6');
        $summary->setCellValue('K12', '=SUM(K6:K11)');
        $summary->setCellValue('L12', '=K12/H5');
        $summary->setCellValue('B14', 'B.');
        $summary->setCellValue('C14', 'HASIL');
        $summary->setCellValue('C15', 'I.');
        $summary->setCellValue('D15', 'BIROKRASI BERSIH DAN AKUNTABEL');
        $summary->setCellValue('H15', 8);
        $summary->setCellValue('D16', 'a.');
        $summary->setCellValue('E16', 'Nilai survey persepsi korupsi');
        $summary->setCellValue('H16', 8);
        $summary->setCellValue('K15', '=K12');
        $summary->setCellValue('L15', '=K15/H15');
        $summary->setCellValue('C18', 'II.');
        $summary->setCellValue('D18', 'PELAYANAN PUBLIK PRIMA');
        $summary->setCellValue('H18', 8);
        $summary->setCellValue('D19', 'a.');
        $summary->setCellValue('E19', 'Nilai survey kualitas pelayanan');
        $summary->setCellValue('H19', 8);
        $summary->setCellValue('K18', 0);
        $summary->setCellValue('L18', '=K18/H18');
        $summary->setCellValue('H14', 8);
        $summary->setCellValue('K20', '=SUM(K15,K18)');
        $summary->setCellValue('L20', '=K20/H14');
        $summary->setCellValue('K22', '=K12+K20');

        $answers = $workbook->createSheet();
        $answers->setTitle('Jawaban');
        $answers->setCellValue('B1', 'Penilaian');
        $answers->setCellValue('H1', 'Bobot');
        $answers->setCellValue('I1', 'Petunjuk');
        $answers->setCellValue('J1', 'Pilihan Jawaban');
        $answers->setCellValue('K1', 'Jawaban Unit');
        $answers->setCellValue('L1', 'Nilai');
        $answers->setCellValue('G2', 'a. Contoh kriteria');
        $answers->setCellValue('H2', 8);
        $answers->setCellValue('I2', 'Pilih jawaban yang sesuai');
        $answers->setCellValue('J2', 'A/B/C');
        $answers->setCellValue('K2', 'A');
        $answers->setCellValue('L2', '=IF(K2="A",H2,IF(K2="B",H2/2,0))');
        $answers->setCellValue('M2', '=IFERROR(L2/H2,0)');
        $answers->setCellValue('N2', 'Contoh data lama yang harus dibersihkan');
        $answers->setCellValue('O2', 'Bukti lama');
        $answers->setCellValue('P2', 'A');
        $answers->setCellValue('Q2', '=IF(P2="A",H2,IF(P2="B",H2/2,0))');
        $answers->setCellValue('R2', '=IFERROR(Q2/H2,0)');
        $answers->setCellValue('S2', 'Catatan lama');

        $path = Storage::disk('local')->path($this->templateRelativePath);
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();
    }

    private function createHierarchicalTemplate(string $path): void
    {
        $workbook = new Spreadsheet;
        $summary = $workbook->getActiveSheet();
        $summary->setTitle('Utama');
        $summary->setCellValue('B2', 'WBK');
        $summary->setCellValue('E6', '1. MANAJEMEN PERUBAHAN');
        $summary->setCellValue('H5', 8);
        $summary->setCellValue('H6', 8);
        $summary->setCellValue('I6', '=Jawaban!Q6');
        $summary->setCellValue('J6', 0);
        $summary->setCellValue('K6', '=SUM(I6:J6)');
        $summary->setCellValue('L6', '=K6/H6');
        $summary->setCellValue('K12', '=SUM(K6:K11)');
        $summary->setCellValue('L12', '=K12/H5');
        $summary->setCellValue('D15', 'BIROKRASI BERSIH DAN AKUNTABEL');
        $summary->setCellValue('H15', 8);
        $summary->setCellValue('K15', '=K12');
        $summary->setCellValue('L15', '=K15/H15');
        $summary->setCellValue('D18', 'PELAYANAN PUBLIK PRIMA');
        $summary->setCellValue('H18', 8);
        $summary->setCellValue('K18', 0);
        $summary->setCellValue('L18', '=K18/H18');
        $summary->setCellValue('H14', 8);
        $summary->setCellValue('K20', '=SUM(K15,K18)');
        $summary->setCellValue('L20', '=K20/H14');
        $summary->setCellValue('K22', '=K12+K20');

        $answers = $workbook->createSheet();
        $answers->setTitle('Jawaban');
        $answers->setCellValue('B1', 'Penilaian');
        $answers->setCellValue('H1', 'Bobot');
        $answers->setCellValue('I1', 'Petunjuk');
        $answers->setCellValue('J1', 'Pilihan Jawaban');
        $answers->setCellValue('K1', 'Jawaban Unit');
        $answers->setCellValue('L1', 'Nilai');

        foreach ([
            2 => ['B' => 'A.', 'C' => 'PENGUNGKIT'],
            3 => ['C' => 'I.', 'D' => 'PEMENUHAN'],
            4 => ['D' => '1.', 'E' => 'Manajemen Perubahan'],
            5 => ['E' => 'i.', 'F' => 'Penyusunan Tim Kerja'],
            6 => ['F' => 'a.', 'G' => 'Kriteria A'],
            7 => ['F' => 'b.', 'G' => 'Kriteria B'],
            8 => ['E' => 'ii.', 'F' => 'Rencana pembangunan zona integritas'],
            9 => ['F' => 'a.', 'G' => 'Kriteria C'],
            10 => ['E' => 'iii.', 'F' => 'Penilaian angka'],
            11 => ['F' => 'a.', 'G' => 'Kriteria D'],
        ] as $row => $cells) {
            foreach ($cells as $column => $value) {
                $answers->setCellValueExplicit($column.$row, $value, DataType::TYPE_STRING);
            }
        }

        foreach ([6, 7] as $row) {
            $answers->setCellValue('H'.$row, 8);
            $answers->setCellValue('I'.$row, 'Pilih Ya jika sesuai, selain itu Tidak.');
            $answers->setCellValue('J'.$row, 'Ya/Tidak');
            $answers->setCellValue('L'.$row, '=IF(K'.$row.'="Ya",H'.$row.',0)');
            $answers->setCellValue('M'.$row, '=IFERROR(L'.$row.'/H'.$row.',0)');
            $answers->setCellValue('Q'.$row, '=IF(P'.$row.'="Ya",H'.$row.',0)');
            $answers->setCellValue('R'.$row, '=IFERROR(Q'.$row.'/H'.$row.',0)');
        }
        $answers->setCellValue('H9', 8);
        $answers->setCellValue('I9', 'Pilih peringkat sesuai kondisi.');
        $answers->setCellValue('J9', 'A/B/C/D');
        $answers->setCellValue('L9', '=IF(K9="A",H9,0)');
        $answers->setCellValue('M9', '=IFERROR(L9/H9,0)');
        $answers->setCellValue('Q9', '=IF(P9="A",H9,0)');
        $answers->setCellValue('R9', '=IFERROR(Q9/H9,0)');
        $answers->setCellValue('H11', 4);
        $answers->setCellValue('I11', 'Isi angka antara nol sampai empat.');
        $answers->setCellValue('J11', 'Nilai (0-4)');
        $answers->setCellValue('L11', '=IF(K11="",0,K11)');
        $answers->setCellValue('M11', '=IFERROR(L11/H11,0)');
        $answers->setCellValue('Q11', '=IF(P11="",0,P11)');
        $answers->setCellValue('R11', '=IFERROR(Q11/H11,0)');

        (new Xlsx($workbook))->save(Storage::disk('local')->path($path));
        $workbook->disconnectWorksheets();
    }
}
