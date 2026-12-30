<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use App\Models\EvaluationResponseChange;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Notifications\AssignmentChangedNotification;
use App\Services\EvaluationDeadlineManager;
use App\Services\EvaluationWorksheetProgress;
use App\Services\WorkbookFormulaScorer;
use App\Services\WorkbookTemplateImporter;
use App\Services\WorkbookTemplateStorage;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
class AdministrationController extends Controller
{
    public function index(
        Request $request,
        EvaluationDeadlineManager $deadlines,
        WorkbookTemplateStorage $templateStorage,
    ): View
    {
        $deadlines->processExpired();
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'digits:4'],
            'status' => ['nullable', Rule::in(['process', 'final'])],
        ]);
        $cycles = EvaluationCycle::query()
            ->with(['criteria' => fn ($query) => $query->whereNotNull('weight')->orderBy('display_order')])
            ->withExists('storedTemplate')
            ->withCount('evaluations')
            ->orderByDesc('year')
            ->get();
        $assignmentQuery = EvaluationAssignment::query()
            ->with(['cycle', 'unit', 'evaluator']);

        if (! empty($filters['year'])) {
            $assignmentQuery->whereHas('cycle', fn ($query) => $query->where('year', $filters['year']));
        }

        if (($filters['status'] ?? null) === 'final') {
            $assignmentQuery->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('evaluations')
                    ->whereColumn('evaluations.evaluation_cycle_id', 'evaluation_assignments.evaluation_cycle_id')
                    ->whereColumn('evaluations.organization_unit_id', 'evaluation_assignments.organization_unit_id')
                    ->where('evaluations.status', Evaluation::STATUS_FINAL);
            });
        } elseif (($filters['status'] ?? null) === 'process') {
            $assignmentQuery->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('evaluations')
                    ->whereColumn('evaluations.evaluation_cycle_id', 'evaluation_assignments.evaluation_cycle_id')
                    ->whereColumn('evaluations.organization_unit_id', 'evaluation_assignments.organization_unit_id')
                    ->where('evaluations.status', Evaluation::STATUS_FINAL);
            });
        }
        $assignments = $assignmentQuery->latest()->get();

        return view('admin.index', [
            'units' => OrganizationUnit::query()->orderBy('name')->get(),
            'evaluators' => User::query()->where('role', User::ROLE_TPP)->with('evaluatorGroup')->orderBy('name')->get(),
            'cycles' => $cycles,
            'assignmentYears' => $cycles->pluck('year')->unique()->sortDesc()->values(),
            'assignmentFilters' => [
                'year' => $filters['year'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
            'reusableCycles' => $cycles->filter(
                fn (EvaluationCycle $cycle): bool => $templateStorage->has($cycle),
            )->values(),
            'assignments' => $assignments->tap(function ($assignments): void {
                    $evaluations = Evaluation::query()
                        ->withCount('responses')
                        ->whereIn('evaluation_cycle_id', $assignments->pluck('evaluation_cycle_id')->unique())
                        ->whereIn('organization_unit_id', $assignments->pluck('organization_unit_id')->unique())
                        ->get()
                        ->keyBy(fn (Evaluation $evaluation): string => $evaluation->evaluation_cycle_id.':'.$evaluation->organization_unit_id);
                    $historyEvaluationIds = DB::table('evaluation_response_changes')
                        ->whereIn('evaluation_id', $evaluations->pluck('id'))
                        ->distinct()
                        ->pluck('evaluation_id');

                    $assignments->each(function (EvaluationAssignment $assignment) use ($evaluations, $historyEvaluationIds): void {
                        $evaluation = $evaluations->get($assignment->evaluation_cycle_id.':'.$assignment->organization_unit_id);
                        $assignment->setAttribute('evaluation_status', $evaluation?->status);
                        $assignment->setAttribute('evaluation_is_final', $evaluation?->status === Evaluation::STATUS_FINAL);
                        $assignment->setAttribute(
                            'evaluation_has_progress',
                            $evaluation !== null && $this->evaluationHasProgress(
                                $evaluation,
                                $historyEvaluationIds->contains($evaluation->id),
                            ),
                        );
                    });
                }),
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_UNIT_ADMIN, User::ROLE_TPP])],
            'organization_unit_id' => ['nullable', 'required_if:role,'.User::ROLE_UNIT_ADMIN, 'exists:organization_units,id'],
            'evaluator_group_id' => ['nullable', 'required_if:role,'.User::ROLE_TPP, 'exists:evaluator_groups,id'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'organization_unit_id' => $validated['role'] === User::ROLE_UNIT_ADMIN
                ? $validated['organization_unit_id']
                : null,
            'evaluator_group_id' => $validated['role'] === User::ROLE_TPP
                ? $validated['evaluator_group_id']
                : null,
            'password' => $validated['password'],
        ]);

        return back()->with('status', 'Akun berhasil dibuat.');
    }

    public function storeCycle(
        Request $request,
        WorkbookTemplateImporter $importer,
        WorkbookTemplateStorage $templateStorage,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'name' => ['required', 'string', 'max:120', Rule::unique('evaluation_cycles', 'name')->where('year', $request->input('year'))],
            'template' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ]);

        $file = $request->file('template');
        DB::transaction(function () use ($validated, $file, $importer, $templateStorage): void {
            $cycle = EvaluationCycle::query()->create([
                'year' => $validated['year'],
                'name' => $validated['name'],
                'status' => 'active',
            ]);

            $templateStorage->store($cycle, $file->get());
            $importer->import($cycle, $file->getPathname());
            $this->createEvaluationsForActiveUnits($cycle);
        });

        return back()->with('status', 'Periode dan rubrik berhasil dibuat dari template Excel.');
    }

    public function storeCycleFromExisting(
        Request $request,
        WorkbookTemplateImporter $importer,
        WorkbookTemplateStorage $templateStorage,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'name' => ['required', 'string', 'max:120', Rule::unique('evaluation_cycles', 'name')->where('year', $request->input('year'))],
            'source_cycle_id' => ['required', 'exists:evaluation_cycles,id'],
        ]);

        $sourceCycle = EvaluationCycle::query()->findOrFail($validated['source_cycle_id']);
        if (! $templateStorage->has($sourceCycle)) {
            throw ValidationException::withMessages([
                'source_cycle_id' => 'Template Excel periode yang dipilih tidak tersedia. Unggah file Excel baru atau pilih periode lain.',
            ]);
        }

        $sourceContents = $templateStorage->contents($sourceCycle);
        $temporaryPath = null;
        try {
            DB::transaction(function () use (
                $validated,
                $sourceCycle,
                $sourceContents,
                $importer,
                $templateStorage,
                &$temporaryPath,
            ): void {
                $cycle = EvaluationCycle::query()->create([
                    'year' => $validated['year'],
                    'name' => $validated['name'],
                    'status' => 'active',
                ]);

                $templateStorage->store($cycle, $sourceContents);
                $temporaryPath = $templateStorage->temporaryPathForContents($sourceContents);
                $importer->import($cycle, $temporaryPath);

                $sourceCriteria = $sourceCycle->criteria()->get()->keyBy('source_row');
                $cycle->criteria()->get()->each(function (EvaluationCriterion $criterion) use ($sourceCriteria): void {
                    $sourceCriterion = $sourceCriteria->get($criterion->source_row);
                    if ($sourceCriterion !== null) {
                        $criterion->update(['weight' => $sourceCriterion->weight]);
                    }
                });

                $this->createEvaluationsForActiveUnits($cycle);
            });
        } finally {
            if ($temporaryPath !== null && is_file($temporaryPath) && ! unlink($temporaryPath)) {
                report(new \RuntimeException('File sementara template Excel gagal dihapus.'));
            }
        }

        return back()->with('status', 'Periode baru berhasil dibuat dengan salinan format Excel periode sebelumnya.');
    }

    public function updateCycle(Request $request, EvaluationCycle $cycle): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('evaluation_cycles', 'name')
                    ->where('year', $request->input('year'))
                    ->ignore($cycle->id),
            ],
        ]);

        $cycle->update($validated);

        return back()->with('status', 'Data periode berhasil diperbarui.');
    }

    public function destroyCycle(EvaluationCycle $cycle): RedirectResponse
    {
        $templatePath = $cycle->template_path;

        DB::transaction(function () use ($cycle): void {
            $cycle = EvaluationCycle::query()->lockForUpdate()->findOrFail($cycle->id);
            $evaluations = $cycle->evaluations();
            $hasEvaluationProgress = (clone $evaluations)
                ->where(function ($query): void {
                    $query->where('status', '!=', Evaluation::STATUS_DRAFT)
                        ->orWhereNotNull('revision_note')
                        ->orWhereNotNull('unit_summary')
                        ->orWhereNotNull('tpp_summary')
                        ->orWhereNotNull('unit_submitted_at')
                        ->orWhereNotNull('tpp_started_at')
                        ->orWhereNotNull('tpp_submitted_at')
                        ->orWhereNotNull('finalized_at')
                        ->orWhereHas('responses');
                })
                ->exists();
            $hasResponseHistory = DB::table('evaluation_response_changes')
                ->whereIn('evaluation_id', $evaluations->select('id'))
                ->exists();

            if ($hasEvaluationProgress || $hasResponseHistory) {
                throw ValidationException::withMessages([
                    'cycle' => 'Periode tidak dapat dihapus karena sudah memiliki isian atau riwayat penilaian.',
                ]);
            }

            $cycle->delete();
        });

        $disk = Storage::disk('local');
        if ($templatePath !== null && $disk->exists($templatePath) && ! $disk->delete($templatePath)) {
            throw new \RuntimeException('Template Excel periode tidak dapat dihapus.');
        }

        return back()->with('status', 'Periode berhasil dihapus.');
    }

    public function assignEvaluator(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'evaluation_cycle_id' => ['required', 'exists:evaluation_cycles,id'],
            'organization_unit_id' => [
                'required',
                'exists:organization_units,id',
                Rule::unique('evaluation_assignments', 'organization_unit_id')
                    ->where('evaluation_cycle_id', $request->input('evaluation_cycle_id')),
            ],
            'evaluator_user_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', User::ROLE_TPP),
            ],
            'unit_deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $unitDeadline = $this->parseDeadline($validated['unit_deadline_at'] ?? null);

        DB::transaction(function () use ($validated, $unitDeadline): void {
            $evaluation = Evaluation::query()->firstOrCreate([
                'evaluation_cycle_id' => $validated['evaluation_cycle_id'],
                'organization_unit_id' => $validated['organization_unit_id'],
            ]);

            abort_if($evaluation->status === Evaluation::STATUS_FINAL, 409, 'Penilaian final tidak dapat ditugaskan ulang.');

            EvaluationAssignment::query()->create([
                'evaluation_cycle_id' => $validated['evaluation_cycle_id'],
                'organization_unit_id' => $validated['organization_unit_id'],
                'evaluator_user_id' => $validated['evaluator_user_id'],
                'unit_deadline_at' => $unitDeadline,
            ]);
            $evaluation->update(['evaluator_user_id' => $validated['evaluator_user_id']]);

            $this->notifyAssignmentUsers(
                [$evaluation->unit()->firstOrFail()],
                [$validated['evaluator_user_id']],
                'Anda mendapat penugasan penilaian untuk periode '.$evaluation->cycle()->firstOrFail()->name.' '.$evaluation->cycle->year.'.',
            );
        });

        return back()->with('status', 'Penugasan unit kerja kepada TPP berhasil disimpan.');
    }

    public function updateAssignment(
        Request $request,
        EvaluationAssignment $assignment,
        EvaluationDeadlineManager $deadlines,
    ): RedirectResponse
    {
        $evaluation = Evaluation::query()
            ->where('evaluation_cycle_id', $assignment->evaluation_cycle_id)
            ->where('organization_unit_id', $assignment->organization_unit_id)
            ->first();
        if ($evaluation !== null) {
            $deadlines->processForEvaluation($evaluation);
        }

        $validated = $request->validate([
            'evaluation_cycle_id' => ['required', 'exists:evaluation_cycles,id'],
            'organization_unit_id' => [
                'required',
                'exists:organization_units,id',
                Rule::unique('evaluation_assignments', 'organization_unit_id')
                    ->where('evaluation_cycle_id', $request->input('evaluation_cycle_id'))
                    ->ignore($assignment->id),
            ],
            'evaluator_user_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', User::ROLE_TPP),
            ],
            'unit_deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'tpp_deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'confirm_reset' => ['nullable', 'boolean'],
        ]);
        $unitDeadline = $this->parseDeadline($validated['unit_deadline_at'] ?? null);
        $tppDeadline = $this->parseDeadline($validated['tpp_deadline_at'] ?? null);

        $status = DB::transaction(function () use ($request, $validated, $assignment, $unitDeadline, $tppDeadline): string {
            $assignment = EvaluationAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $assignment->load(['cycle', 'unit']);
            $sourceCycle = $assignment->cycle;
            $sourceUnit = $assignment->unit;
            $sourceEvaluation = Evaluation::query()
                ->where('evaluation_cycle_id', $assignment->evaluation_cycle_id)
                ->where('organization_unit_id', $assignment->organization_unit_id)
                ->lockForUpdate()
                ->first();
            $isMoving = (int) $assignment->evaluation_cycle_id !== (int) $validated['evaluation_cycle_id']
                || (int) $assignment->organization_unit_id !== (int) $validated['organization_unit_id'];
            $targetEvaluation = $isMoving
                ? Evaluation::query()
                    ->where('evaluation_cycle_id', $validated['evaluation_cycle_id'])
                    ->where('organization_unit_id', $validated['organization_unit_id'])
                    ->lockForUpdate()
                    ->first()
                : $sourceEvaluation;

            abort_if(
                $sourceEvaluation?->status === Evaluation::STATUS_FINAL
                    || $targetEvaluation?->status === Evaluation::STATUS_FINAL,
                409,
                'Penugasan tidak dapat diubah karena lembar kerja sudah final.',
            );

            if (
                $tppDeadline !== null
                && $targetEvaluation?->status !== Evaluation::STATUS_UNIT_SUBMITTED
            ) {
                throw ValidationException::withMessages([
                    'tpp_deadline_at' => 'Batas waktu TPP hanya dapat diatur setelah penilaian mandiri diterima.',
                ]);
            }

            $assignmentChanged = $isMoving
                || (int) $assignment->evaluator_user_id !== (int) $validated['evaluator_user_id'];
            $deadlineChanged = ! $this->sameDeadline($assignment->unit_deadline_at, $unitDeadline)
                || ! $this->sameDeadline($assignment->tpp_deadline_at, $tppDeadline);
            if (! $assignmentChanged && ! $deadlineChanged) {
                return 'Penugasan dan batas waktu tidak berubah.';
            }

            $sourceHasProgress = $sourceEvaluation !== null && $this->evaluationHasProgress($sourceEvaluation);
            $targetHasProgress = $isMoving
                && $targetEvaluation !== null
                && $this->evaluationHasProgress($targetEvaluation);
            $hasProgress = $sourceHasProgress || $targetHasProgress;
            if ($assignmentChanged && $hasProgress && ! $request->boolean('confirm_reset')) {
                throw ValidationException::withMessages([
                    'confirm_reset' => 'Konfirmasi diperlukan karena pengerjaan pada lembar kerja terdampak akan dihapus dan dimulai kembali dari awal.',
                ]);
            }

            if ($isMoving) {
                $targetEvaluation ??= Evaluation::query()->create([
                    'evaluation_cycle_id' => $validated['evaluation_cycle_id'],
                    'organization_unit_id' => $validated['organization_unit_id'],
                ]);
                if ($assignmentChanged && $targetHasProgress) {
                    $this->resetEvaluation($targetEvaluation);
                }
            } else {
                $sourceEvaluation ??= Evaluation::query()->create([
                    'evaluation_cycle_id' => $assignment->evaluation_cycle_id,
                    'organization_unit_id' => $assignment->organization_unit_id,
                ]);
                if ($assignmentChanged && $sourceHasProgress) {
                    $this->resetEvaluation($sourceEvaluation);
                }
                $targetEvaluation = $sourceEvaluation;
            }

            $previousEvaluatorId = $assignment->evaluator_user_id;
            $assignment->update([
                'evaluation_cycle_id' => $validated['evaluation_cycle_id'],
                'organization_unit_id' => $validated['organization_unit_id'],
                'evaluator_user_id' => $validated['evaluator_user_id'],
                'unit_deadline_at' => $unitDeadline,
                'tpp_deadline_at' => $tppDeadline,
            ]);
            $targetEvaluation->update(['evaluator_user_id' => $validated['evaluator_user_id']]);
            if ($isMoving) {
                $sourceEvaluation?->delete();
            }

            $targetCycle = EvaluationCycle::query()->findOrFail($validated['evaluation_cycle_id']);
            $targetUnit = OrganizationUnit::query()->findOrFail($validated['organization_unit_id']);
            $message = 'Penugasan diperbarui: periode '.$sourceCycle->name.' '.$sourceCycle->year.', unit '.$sourceUnit->name.' diganti menjadi periode '.$targetCycle->name.' '.$targetCycle->year.', unit '.$targetUnit->name.'.';
            if ($hasProgress) {
                $message .= ' Isian pada lembar kerja terdampak telah direset; silakan mulai pengerjaan dari awal.';
            }

            if ($assignmentChanged) {
                $this->notifyAssignmentUsers(
                    $isMoving ? [$sourceUnit, $targetUnit] : [$sourceUnit],
                    [$previousEvaluatorId, (int) $validated['evaluator_user_id']],
                    $message,
                );
            }

            if ($assignmentChanged && $hasProgress) {
                return 'Penugasan diperbarui. Isian pada lembar kerja terdampak direset dan harus dikerjakan kembali dari awal.';
            }

            return $assignmentChanged
                ? 'Penugasan berhasil diperbarui.'
                : 'Pengaturan batas waktu berhasil diperbarui.';
        });

        return back()->with('status', $status);
    }

    public function destroyAssignment(Request $request, EvaluationAssignment $assignment): RedirectResponse
    {
        $request->validate(['confirm_reset' => ['nullable', 'boolean']]);

        $status = DB::transaction(function () use ($request, $assignment): string {
            $assignment = EvaluationAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $assignment->load(['cycle', 'unit']);
            $evaluation = Evaluation::query()
                ->where('evaluation_cycle_id', $assignment->evaluation_cycle_id)
                ->where('organization_unit_id', $assignment->organization_unit_id)
                ->lockForUpdate()
                ->first();

            $hasProgress = $evaluation !== null && $this->evaluationHasProgress($evaluation);
            if ($hasProgress && ! $request->boolean('confirm_reset')) {
                throw ValidationException::withMessages([
                    'confirm_reset' => 'Konfirmasi diperlukan karena penghapusan akan menghapus seluruh isian penilaian.',
                ]);
            }

            $message = 'Penugasan periode '.$assignment->cycle->name.' '.$assignment->cycle->year.' untuk unit '.$assignment->unit->name.' telah dihapus.';
            if ($hasProgress) {
                $message .= ' Lembar kerja dan seluruh isian terkait juga telah dihapus.';
            }

            $this->notifyAssignmentUsers(
                [$assignment->unit],
                [$assignment->evaluator_user_id],
                $message,
            );

            $assignment->delete();
            $evaluation?->delete();

            return $hasProgress
                ? 'Penugasan dihapus beserta lembar kerja dan seluruh isian terkait.'
                : 'Penugasan berhasil dihapus.';
        });

        return back()->with('status', $status);
    }

    public function updateWeights(
        Request $request,
        EvaluationCycle $cycle,
        WorkbookFormulaScorer $scorer,
        EvaluationWorksheetProgress $progress,
    ): RedirectResponse {
        abort_if(
            $cycle->evaluations()->where('status', Evaluation::STATUS_FINAL)->exists(),
            409,
            'Bobot tidak dapat diubah setelah ada penilaian final.',
        );

        $validated = $request->validate([
            'weights' => ['required', 'array'],
            'weights.*' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        $weights = $validated['weights'];
        $criteria = $cycle->criteria()->whereIn('id', array_map('intval', array_keys($weights)))->get();

        if ($criteria->count() !== count($weights)) {
            throw ValidationException::withMessages([
                'weights' => 'Terdapat bobot yang tidak termasuk dalam rubrik periode ini.',
            ]);
        }

        DB::transaction(function () use ($criteria, $weights, $cycle, $scorer, $progress): void {
            foreach ($criteria as $criterion) {
                $criterion->update(['weight' => $weights[$criterion->id]]);
            }

            $cycle->evaluations()->with('cycle')->each(function (Evaluation $evaluation) use ($scorer, $progress): void {
                if ($progress->build($evaluation, 'unit')['is_complete']) {
                    $scorer->refreshScores($evaluation, 'unit');
                }

                if ($progress->build($evaluation, 'tpp')['is_complete']) {
                    $scorer->refreshScores($evaluation, 'tpp');
                }
            });
        });

        return back()->with('status', 'Bobot rubrik berhasil diperbarui.');
    }

    private function createEvaluationsForActiveUnits(EvaluationCycle $cycle): void
    {
        OrganizationUnit::query()->where('is_active', true)->each(
            fn (OrganizationUnit $unit) => Evaluation::query()->firstOrCreate([
                'evaluation_cycle_id' => $cycle->id,
                'organization_unit_id' => $unit->id,
            ]),
        );
    }

    private function evaluationHasProgress(Evaluation $evaluation, bool $hasResponseHistory = false): bool
    {
        return $evaluation->status !== Evaluation::STATUS_DRAFT
            || $evaluation->revision_note !== null
            || $evaluation->unit_summary !== null
            || $evaluation->tpp_summary !== null
            || $evaluation->unit_submitted_at !== null
            || $evaluation->tpp_started_at !== null
            || $evaluation->tpp_submitted_at !== null
            || $evaluation->finalized_at !== null
            || (isset($evaluation->responses_count)
                ? $evaluation->responses_count > 0
                : $evaluation->responses()->exists())
            || $hasResponseHistory
            || (! isset($evaluation->responses_count)
                && EvaluationResponseChange::query()->where('evaluation_id', $evaluation->id)->exists());
    }

    private function resetEvaluation(Evaluation $evaluation): void
    {
        EvaluationResponseChange::query()->where('evaluation_id', $evaluation->id)->delete();
        $evaluation->responses()->delete();
        $evaluation->update([
            'status' => Evaluation::STATUS_DRAFT,
            'revision_note' => null,
            'unit_summary' => null,
            'tpp_summary' => null,
            'unit_submitted_at' => null,
            'tpp_started_at' => null,
            'tpp_submitted_at' => null,
            'finalized_at' => null,
        ]);
    }

    private function notifyAssignmentUsers(array $units, array $evaluatorIds, string $message): void
    {
        $unitIds = collect($units)->pluck('id')->unique()->values();
        $evaluatorIds = collect($evaluatorIds)->filter()->unique()->values();
        $recipients = User::query()
            ->where(function ($query) use ($unitIds, $evaluatorIds): void {
                $query->where(function ($query) use ($unitIds): void {
                    $query->where('role', User::ROLE_UNIT_ADMIN)
                        ->whereIn('organization_unit_id', $unitIds);
                });

                if ($evaluatorIds->isNotEmpty()) {
                    $query->orWhereIn('id', $evaluatorIds);
                }
            })
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new AssignmentChangedNotification($message));
        }
    }

    private function parseDeadline(?string $value): ?Carbon
    {
        return $value === null || $value === ''
            ? null
            : Carbon::createFromFormat('Y-m-d\TH:i', $value, 'Asia/Jakarta')->utc();
    }

    private function sameDeadline(?Carbon $current, ?Carbon $updated): bool
    {
        return $current === null
            ? $updated === null
            : $updated !== null && $current->equalTo($updated);
    }
}
