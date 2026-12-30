<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationResponse;
use App\Models\EvaluationResponseChange;
use App\Services\EvaluationDeadlineManager;
use App\Services\EvaluationWorksheetProgress;
use App\Services\WorkbookFormulaScorer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EvaluationController extends Controller
{
    public function unitSheet(
        Request $request,
        Evaluation $evaluation,
        EvaluationWorksheetProgress $progress,
        WorkbookFormulaScorer $scorer,
        EvaluationDeadlineManager $deadlines,
    ): View {
        abort_unless($request->user()->belongsToUnit($evaluation->organization_unit_id), 403);
        $deadlines->processForEvaluation($evaluation);
        $evaluation->refresh();
        $this->ensureUnitWorksheetIsAvailable($evaluation);
        abort_unless(in_array($evaluation->status, [
            Evaluation::STATUS_DRAFT,
            Evaluation::STATUS_REVISION_REQUIRED,
            Evaluation::STATUS_UNIT_SUBMITTED,
            Evaluation::STATUS_FINAL,
        ], true), 403);

        return $this->sheet($request, $evaluation, 'unit', $progress, $scorer);
    }

    public function saveUnit(
        Request $request,
        Evaluation $evaluation,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): RedirectResponse {
        abort_unless($request->user()->belongsToUnit($evaluation->organization_unit_id), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return redirect()->route('dashboard')->with('status', $this->deadlineMessage($action));
        }
        $evaluation->refresh();
        $this->ensureUnitWorksheetIsAvailable($evaluation);
        abort_unless(in_array($evaluation->status, [
            Evaluation::STATUS_DRAFT,
            Evaluation::STATUS_REVISION_REQUIRED,
        ], true), 403);

        $this->assertStepAccessible($request, $evaluation, 'unit', $progress);
        if ($action = $this->saveResponses($request, $evaluation, 'unit', $scorer, $progress, $deadlines)) {
            return redirect()->route('dashboard')->with('status', $this->deadlineMessage($action));
        }

        if ($request->boolean('next_step')) {
            return $this->advanceStep($request, $evaluation, 'unit', $progress);
        }

        return $this->savedStepRedirect($request, $evaluation, 'unit', 'Isian unit kerja berhasil disimpan.');
    }

    public function autosaveUnit(
        Request $request,
        Evaluation $evaluation,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): JsonResponse {
        abort_unless($request->user()->belongsToUnit($evaluation->organization_unit_id), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return response()->json(['message' => $this->deadlineMessage($action)], 409);
        }
        $evaluation->refresh();
        $this->ensureUnitWorksheetIsAvailable($evaluation);
        abort_unless(in_array($evaluation->status, [
            Evaluation::STATUS_DRAFT,
            Evaluation::STATUS_REVISION_REQUIRED,
        ], true), 409, 'Lembar kerja sudah dikirim dan tidak dapat diubah.');

        $this->assertStepAccessible($request, $evaluation, 'unit', $progress);
        if ($action = $this->saveResponses($request, $evaluation, 'unit', $scorer, $progress, $deadlines)) {
            return response()->json(['message' => $this->deadlineMessage($action)], 409);
        }

        return response()->json(['saved' => true, 'message' => 'Perubahan tersimpan otomatis.']);
    }

    public function previewUnitScores(
        Request $request,
        Evaluation $evaluation,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): JsonResponse {
        abort_unless($request->user()->belongsToUnit($evaluation->organization_unit_id), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return response()->json(['message' => $this->deadlineMessage($action)], 409);
        }
        $evaluation->refresh();
        $this->ensureUnitWorksheetIsAvailable($evaluation);
        abort_unless(in_array($evaluation->status, [
            Evaluation::STATUS_DRAFT,
            Evaluation::STATUS_REVISION_REQUIRED,
        ], true), 403);

        return $this->previewScores($request, $evaluation, 'unit', $scorer, $progress);
    }

    public function submitUnit(
        Request $request,
        Evaluation $evaluation,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): RedirectResponse {
        abort_unless($request->user()->belongsToUnit($evaluation->organization_unit_id), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return redirect()->route('dashboard')->with('status', $this->deadlineMessage($action));
        }
        $evaluation->refresh();
        $this->ensureUnitWorksheetIsAvailable($evaluation);
        abort_unless(in_array($evaluation->status, [
            Evaluation::STATUS_DRAFT,
            Evaluation::STATUS_REVISION_REQUIRED,
            Evaluation::STATUS_UNIT_SUBMITTED,
        ], true), 403);

        $this->ensureComplete($evaluation, 'unit', $progress);

        $evaluation->update([
            'status' => Evaluation::STATUS_UNIT_SUBMITTED,
            'unit_submitted_at' => now(),
            'revision_note' => null,
        ]);

        return redirect()->route('dashboard')->with('status', 'Lembar kerja telah dikirim kepada TPP.');
    }

    public function tppSheet(
        Request $request,
        Evaluation $evaluation,
        EvaluationWorksheetProgress $progress,
        WorkbookFormulaScorer $scorer,
        EvaluationDeadlineManager $deadlines,
    ): View {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);
        $deadlines->processForEvaluation($evaluation);
        $evaluation->refresh();
        abort_unless(in_array($evaluation->status, [
            Evaluation::STATUS_UNIT_SUBMITTED,
            Evaluation::STATUS_FINAL,
        ], true), 403);

        return $this->sheet($request, $evaluation, 'tpp', $progress, $scorer);
    }

    public function saveTpp(
        Request $request,
        Evaluation $evaluation,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): RedirectResponse {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return redirect()->route('dashboard')->with('status', $this->deadlineMessage($action));
        }
        $evaluation->refresh();
        abort_unless($evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED, 403);

        $this->assertStepAccessible($request, $evaluation, 'tpp', $progress);
        if ($action = $this->saveResponses($request, $evaluation, 'tpp', $scorer, $progress, $deadlines)) {
            return redirect()->route('dashboard')->with('status', $this->deadlineMessage($action));
        }
        $evaluation->update(['tpp_started_at' => $evaluation->tpp_started_at ?? now()]);

        if ($request->boolean('next_step')) {
            return $this->advanceStep($request, $evaluation, 'tpp', $progress);
        }

        return $this->savedStepRedirect($request, $evaluation, 'tpp', 'Catatan penilaian TPP berhasil disimpan.');
    }

    public function autosaveTpp(
        Request $request,
        Evaluation $evaluation,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): JsonResponse {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return response()->json(['message' => $this->deadlineMessage($action)], 409);
        }
        $evaluation->refresh();
        abort_unless(
            $evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED,
            409,
            'Lembar kerja sudah difinalisasi dan tidak dapat diubah.',
        );

        $this->assertStepAccessible($request, $evaluation, 'tpp', $progress);
        if ($action = $this->saveResponses($request, $evaluation, 'tpp', $scorer, $progress, $deadlines)) {
            return response()->json(['message' => $this->deadlineMessage($action)], 409);
        }
        $evaluation->update(['tpp_started_at' => $evaluation->tpp_started_at ?? now()]);

        return response()->json(['saved' => true, 'message' => 'Perubahan tersimpan otomatis.']);
    }

    public function previewTppScores(
        Request $request,
        Evaluation $evaluation,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): JsonResponse {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return response()->json(['message' => $this->deadlineMessage($action)], 409);
        }
        $evaluation->refresh();
        abort_unless($evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED, 403);

        return $this->previewScores($request, $evaluation, 'tpp', $scorer, $progress);
    }

    public function submitTpp(
        Request $request,
        Evaluation $evaluation,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): RedirectResponse {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);
        if ($action = $deadlines->processForEvaluation($evaluation)) {
            return redirect()->route('dashboard')->with('status', $this->deadlineMessage($action));
        }
        $evaluation->refresh();
        abort_unless($evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED, 403);

        $this->ensureComplete($evaluation, 'tpp', $progress);

        $evaluation->update([
            'status' => Evaluation::STATUS_FINAL,
            'tpp_submitted_at' => now(),
            'finalized_at' => now(),
            'revision_note' => null,
        ]);

        return redirect()->route('dashboard')->with('status', 'Penilaian TPP telah difinalkan.');
    }

    private function ensureUnitWorksheetIsAvailable(Evaluation $evaluation): void
    {
        abort_unless(
            Evaluation::query()->whereKey($evaluation->id)->assignedOrStarted()->exists(),
            404,
        );
    }

    private function deadlineMessage(string $action): string
    {
        return $action === EvaluationDeadlineManager::UNIT_SUBMITTED
            ? 'Batas pengerjaan Unit Kerja telah habis. Isian terakhir yang tersimpan telah dikirim kepada TPP.'
            : 'Batas pengerjaan TPP telah habis. Isian terakhir yang tersimpan telah difinalisasi.';
    }

    private function sheet(
        Request $request,
        Evaluation $evaluation,
        string $mode,
        EvaluationWorksheetProgress $progress,
        WorkbookFormulaScorer $scorer,
    ): View {
        $evaluation->load(['cycle', 'unit']);
        $assignment = EvaluationAssignment::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('organization_unit_id', $evaluation->organization_unit_id)
            ->first();
        $deadlineAt = $mode === 'unit'
            ? $assignment?->unit_deadline_at
            : $assignment?->tpp_deadline_at;
        $worksheet = $progress->build($evaluation, $mode);
        $stepIndex = $worksheet['current_step_index'];
        $readOnly = $evaluation->status === Evaluation::STATUS_FINAL
            || ($mode === 'unit' && $evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED);

        if ($readOnly && $stepIndex !== null) {
            $stepIndex = 0;
        }

        if ($request->query('section') !== null) {
            $requestedIndex = $this->findStepIndex($worksheet['steps'], (string) $request->query('section'));
            abort_if($requestedIndex === null, 404);
            $stepIndex = $requestedIndex;
        }

        $activeStep = $stepIndex === null ? null : $worksheet['steps'][$stepIndex];
        $worksheetValues = $scorer->worksheetValues($evaluation, previewMode: $mode);
        $unitCalculatedAnswers = $worksheetValues['answers']['unit'];
        $tppCalculatedAnswers = $worksheetValues['answers']['tpp'];
        $unitChangeHistory = $mode === 'tpp'
            ? EvaluationResponseChange::query()
                ->where('evaluation_id', $evaluation->id)
                ->with('actor')
                ->orderBy('id')
                ->get()
                ->groupBy('evaluation_criterion_id')
            : collect();

        return view('evaluations.sheet', [
            'evaluation' => $evaluation,
            'total' => $worksheet['total'],
            'completed' => $worksheet['completed'],
            'isComplete' => $worksheet['is_complete'],
            'steps' => $worksheet['steps'],
            'activeStep' => $activeStep,
            'stepIndex' => $stepIndex,
            'stepCount' => count($worksheet['steps']),
            'previousStepId' => $stepIndex !== null && $stepIndex > 0
                ? $worksheet['steps'][$stepIndex - 1]['id']
                : null,
            'nextStepId' => $stepIndex !== null
                ? ($worksheet['steps'][$stepIndex + 1]['id'] ?? null)
                : null,
            'mode' => $mode,
            'deadlineAt' => $deadlineAt,
            'readOnly' => $readOnly,
            'calculatedScores' => $worksheetValues['scores'],
            'unitCalculatedAnswers' => $unitCalculatedAnswers,
            'tppCalculatedAnswers' => $tppCalculatedAnswers,
            'unitChangeHistory' => $unitChangeHistory,
        ]);
    }

    private function assertStepAccessible(
        Request $request,
        Evaluation $evaluation,
        string $mode,
        EvaluationWorksheetProgress $progress,
    ): void {
        $sectionId = $request->input('section');
        if ($sectionId === null) {
            return;
        }

        $worksheet = $progress->build($evaluation, $mode);
        $stepIndex = $this->findStepIndex($worksheet['steps'], (string) $sectionId);
        if ($stepIndex === null) {
            throw ValidationException::withMessages([
                'section' => 'Bagian yang dipilih tidak tersedia pada lembar kerja periode ini.',
            ]);
        }
    }

    private function advanceStep(
        Request $request,
        Evaluation $evaluation,
        string $mode,
        EvaluationWorksheetProgress $progress,
    ): RedirectResponse {
        $worksheet = $progress->build($evaluation, $mode);
        $stepIndex = $this->findStepIndex($worksheet['steps'], (string) $request->input('section'));

        if ($stepIndex === null || $worksheet['steps'][$stepIndex]['locked']) {
            throw ValidationException::withMessages([
                'section' => 'Bagian yang dipilih tidak tersedia.',
            ]);
        }

        $step = $worksheet['steps'][$stepIndex];
        if (! $step['complete']) {
            throw ValidationException::withMessages([
                'responses' => 'Lengkapi semua jawaban pada indeks ini sebelum melanjutkan.',
            ]);
        }

        $nextStep = $worksheet['steps'][$stepIndex + 1] ?? null;
        if ($nextStep === null) {
            return redirect()->to($this->worksheetUrl($evaluation, $mode, $step['id']))
                ->with('status', 'Seluruh indeks telah selesai. Lembar kerja siap dikirim atau difinalkan.');
        }

        if ($nextStep['locked']) {
            throw ValidationException::withMessages([
                'responses' => 'Selesaikan semua jawaban pada bagian sebelumnya sebelum melanjutkan.',
            ]);
        }

        return redirect()->to($this->worksheetUrl($evaluation, $mode, $nextStep['id']))
            ->with('status', 'Indeks berhasil disimpan. Silakan lanjutkan ke indeks berikutnya.');
    }

    private function savedStepRedirect(
        Request $request,
        Evaluation $evaluation,
        string $mode,
        string $message,
    ): RedirectResponse {
        $sectionId = $request->input('section');
        if ($sectionId !== null) {
            return redirect()->to($this->worksheetUrl($evaluation, $mode, (string) $sectionId))
                ->with('status', $message);
        }

        return back()->with('status', $message);
    }

    private function worksheetUrl(Evaluation $evaluation, string $mode, string $sectionId): string
    {
        $routeName = $mode === 'unit' ? 'evaluations.unit' : 'evaluations.tpp';

        return route($routeName, ['evaluation' => $evaluation, 'section' => $sectionId]);
    }

    private function findStepIndex(array $steps, string $sectionId): ?int
    {
        foreach ($steps as $index => $step) {
            if ($step['id'] === $sectionId) {
                return $index;
            }
        }

        return null;
    }

    private function previewScores(
        Request $request,
        Evaluation $evaluation,
        string $mode,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
    ): JsonResponse {
        $values = $request->validate([
            'responses' => ['nullable', 'array'],
            'responses.*.answer' => ['nullable', 'string', 'max:10000'],
        ])['responses'] ?? [];

        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->whereIn('id', array_map('intval', array_keys($values)))
            ->get()
            ->keyBy('id');

        if ($criteria->count() !== count($values)) {
            throw ValidationException::withMessages([
                'responses' => 'Terdapat isian yang tidak termasuk dalam lembar kerja periode ini.',
            ]);
        }

        $worksheet = $progress->build($evaluation, $mode);
        $submittedIds = array_map('intval', array_keys($values));
        if (array_diff($submittedIds, $worksheet['unlocked_ids']) !== []) {
            throw ValidationException::withMessages([
                'responses' => 'Terdapat butir yang tidak dapat diisi secara manual pada lembar kerja ini.',
            ]);
        }

        $answers = [];
        foreach ($values as $criterionId => $value) {
            $criterion = $criteria->get((int) $criterionId);
            $isCalculated = $mode === 'unit'
                ? $criterion->unit_answer_is_formula
                : $criterion->tpp_answer_is_formula;

            if ($isCalculated || $criterion->answer_type === null) {
                throw ValidationException::withMessages([
                    "responses.$criterionId.answer" => 'Jawaban ini tidak dapat diubah secara manual.',
                ]);
            }

            $answer = $value['answer'] ?? null;
            $this->validateAnswer($criterion, $answer, (string) $criterionId);
            $answers[$criterion->id] = $answer;
        }

        $scores = $scorer->worksheetValues($evaluation, [$mode => $answers], $mode)['scores'][$mode];

        return response()->json(['scores' => $scores]);
    }

    private function saveResponses(
        Request $request,
        Evaluation $evaluation,
        string $mode,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): ?string {
        $values = $request->validate([
            'responses' => ['nullable', 'array'],
            'responses.*.answer' => ['nullable', 'string', 'max:10000'],
            'responses.*.explanation' => ['nullable', 'string', 'max:30000'],
            'responses.*.evidence' => ['nullable', 'string', 'max:30000'],
            'responses.*.note' => ['nullable', 'string', 'max:30000'],
        ])['responses'] ?? [];

        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->whereIn('id', array_map('intval', array_keys($values)))
            ->get()
            ->keyBy('id');

        if ($criteria->count() !== count($values)) {
            throw ValidationException::withMessages([
                'responses' => 'Terdapat isian yang tidak termasuk dalam lembar kerja periode ini.',
            ]);
        }

        $worksheet = $progress->build($evaluation, $mode);
        $submittedIds = array_map('intval', array_keys($values));
        $allowedIds = [
            ...$worksheet['unlocked_ids'],
            ...$worksheet['calculated_annotation_ids'],
        ];
        if (array_diff($submittedIds, $allowedIds) !== []) {
            throw ValidationException::withMessages([
                'responses' => 'Terdapat butir yang tidak dapat diisi secara manual pada lembar kerja ini.',
            ]);
        }

        foreach ($values as $criterionId => $value) {
            $criterion = $criteria->get((int) $criterionId);
            $isCalculated = $mode === 'unit'
                ? $criterion->unit_answer_is_formula
                : $criterion->tpp_answer_is_formula;

            if ($isCalculated) {
                if (array_key_exists('answer', $value)) {
                    throw ValidationException::withMessages([
                        "responses.$criterionId.answer" => 'Jawaban ini dihitung otomatis dari formula Excel dan tidak dapat diubah.',
                    ]);
                }

                continue;
            }

            if ($criterion->answer_type === null) {
                throw ValidationException::withMessages([
                    'responses' => 'Terdapat isian yang tidak termasuk dalam lembar kerja periode ini.',
                ]);
            }

            $this->validateAnswer($criterion, $value['answer'] ?? null, (string) $criterionId);
        }

        return DB::transaction(function () use (
            $values,
            $criteria,
            $evaluation,
            $mode,
            $scorer,
            $progress,
            $submittedIds,
            $request,
            $deadlines,
        ): ?string {
            if ($action = $deadlines->processForEvaluation($evaluation)) {
                return $action;
            }
            $evaluation->refresh();
            $allowedStatuses = $mode === 'unit'
                ? [Evaluation::STATUS_DRAFT, Evaluation::STATUS_REVISION_REQUIRED]
                : [Evaluation::STATUS_UNIT_SUBMITTED];
            if (! in_array($evaluation->status, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'responses' => 'Lembar kerja sudah dikunci dan tidak dapat diubah.',
                ]);
            }

            $trackUnitHistory = $mode === 'unit'
                && $evaluation->status === Evaluation::STATUS_REVISION_REQUIRED;

            foreach ($values as $criterionId => $value) {
                $criterion = $criteria->get((int) $criterionId);
                $answer = $value['answer'] ?? null;

                $response = EvaluationResponse::query()->firstOrNew([
                    'evaluation_id' => $evaluation->id,
                    'evaluation_criterion_id' => $criterion->id,
                ]);

                if ($mode === 'unit') {
                    if (! $criterion->unit_answer_is_formula) {
                        $this->updateUnitField(
                            $response,
                            $criterion,
                            'unit_answer',
                            $answer,
                            $trackUnitHistory,
                            $request->user()->id,
                        );
                    }
                    $this->updateUnitField(
                        $response,
                        $criterion,
                        'unit_explanation',
                        $value['explanation'] ?? null,
                        $trackUnitHistory,
                        $request->user()->id,
                    );
                    $this->updateUnitField(
                        $response,
                        $criterion,
                        'unit_evidence',
                        $value['evidence'] ?? null,
                        $trackUnitHistory,
                        $request->user()->id,
                    );
                } else {
                    if (! $criterion->tpp_answer_is_formula) {
                        $response->tpp_answer = $answer;
                    }
                    $response->tpp_note = $value['note'] ?? null;
                }

                $response->save();
            }

            $updatedWorksheet = $progress->build($evaluation, $mode);
            $updatedAllowedIds = [
                ...$updatedWorksheet['unlocked_ids'],
                ...$updatedWorksheet['calculated_annotation_ids'],
            ];
            if (array_diff($submittedIds, $updatedAllowedIds) !== []) {
                throw ValidationException::withMessages([
                    'responses' => 'Terdapat butir yang tidak dapat diisi secara manual pada lembar kerja ini.',
                ]);
            }

            if ($updatedWorksheet['is_complete']) {
                $scorer->refreshScores($evaluation, $mode);
            } else {
                $scoreColumn = $mode === 'unit' ? 'unit_score' : 'tpp_score';
                $evaluation->responses()->update([$scoreColumn => null]);
                $evaluation->forceFill([$mode.'_summary' => null])->save();
            }

            return null;
        });
    }

    private function updateUnitField(
        EvaluationResponse $response,
        EvaluationCriterion $criterion,
        string $field,
        ?string $newValue,
        bool $trackHistory,
        int $actorUserId,
    ): void {
        $oldValue = $response->getAttribute($field);
        if ($oldValue === $newValue) {
            return;
        }

        if ($trackHistory && $response->exists) {
            EvaluationResponseChange::query()->create([
                'evaluation_id' => $response->evaluation_id,
                'evaluation_criterion_id' => $criterion->id,
                'evaluation_response_id' => $response->id,
                'actor_user_id' => $actorUserId,
                'field' => $field,
                'old_value' => $oldValue,
                'new_value' => $newValue,
            ]);
        }

        $response->setAttribute($field, $newValue);
    }

    private function ensureComplete(
        Evaluation $evaluation,
        string $mode,
        EvaluationWorksheetProgress $progress,
    ): void {
        if (! $progress->build($evaluation, $mode)['is_complete']) {
            throw ValidationException::withMessages([
                'responses' => 'Seluruh jawaban pada lembar kerja harus diisi sebelum dikirim atau difinalkan.',
            ]);
        }
    }

    private function validateAnswer(
        EvaluationCriterion $criterion,
        ?string $answer,
        string $criterionId,
    ): void {
        if ($answer === null || trim($answer) === '') {
            return;
        }

        $message = null;
        if ($criterion->answer_type === 'choice') {
            if (! in_array($answer, $criterion->answer_options ?? [], true)) {
                $message = 'Pilihan jawaban harus sesuai dengan opsi pada rubrik Excel.';
            }
        } elseif ($criterion->answer_type === 'integer') {
            if (! preg_match('/^\d+$/', $answer)) {
                $message = 'Isian ini harus berupa bilangan bulat nonnegatif.';
            }
        } elseif ($criterion->answer_type === 'number') {
            if (! is_numeric($answer)) {
                $message = 'Isian ini harus berupa angka.';
            } elseif (
                ($criterion->answer_min !== null && (float) $answer < (float) $criterion->answer_min)
                || ($criterion->answer_max !== null && (float) $answer > (float) $criterion->answer_max)
            ) {
                $message = 'Angka harus berada dalam rentang yang ditentukan rubrik Excel.';
            }
        }

        if ($message !== null) {
            throw ValidationException::withMessages([
                "responses.$criterionId.answer" => $message,
            ]);
        }
    }
}
