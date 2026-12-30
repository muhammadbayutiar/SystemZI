<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Services\EvaluationDeadlineManager;
use App\Services\EvaluationSummaryService;
use App\Services\EvaluationWorksheetProgress;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UnitWorksheetController extends Controller
{
    public function __invoke(
        Request $request,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): View
    {
        $deadlines->processExpired();
        $unitId = $request->user()->organization_unit_id;
        abort_if($unitId === null, 403);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'digits:4'],
            'status' => ['nullable', Rule::in(['process', 'final'])],
        ]);

        $assignments = EvaluationAssignment::query()
            ->where('organization_unit_id', $unitId)
            ->with('evaluator')
            ->get()
            ->keyBy('evaluation_cycle_id');
        $evaluations = Evaluation::query()
            ->where('organization_unit_id', $unitId)
            ->assignedOrStarted()
            ->with(['cycle', 'evaluator'])
            ->get()
            ->each(function (Evaluation $evaluation) use ($assignments): void {
                $assignment = $assignments->get($evaluation->evaluation_cycle_id);
                if ($assignment !== null) {
                    $evaluation->setRelation('evaluator', $assignment->evaluator);
                    $evaluation->setAttribute('dashboard_unit_deadline_at', $assignment->unit_deadline_at);
                }
            })
            ->sortByDesc(fn (Evaluation $evaluation): int => (int) $evaluation->cycle?->year)
            ->values();
        $years = $evaluations->pluck('cycle.year')->filter()->unique()->sortDesc()->values();

        if (! empty($filters['year'])) {
            $evaluations = $evaluations->filter(
                fn (Evaluation $evaluation): bool => (string) $evaluation->cycle?->year === (string) $filters['year'],
            );
        }
        if (($filters['status'] ?? null) === 'final') {
            $evaluations = $evaluations->where('status', Evaluation::STATUS_FINAL);
        } elseif (($filters['status'] ?? null) === 'process') {
            $evaluations = $evaluations->where('status', '!=', Evaluation::STATUS_FINAL);
        }
        $evaluations = $evaluations->values();

        $worksheetProgresses = $evaluations->mapWithKeys(function (Evaluation $evaluation) use ($progress): array {
            $worksheet = $progress->build($evaluation, 'unit');

            return [
                $evaluation->id => [
                    'completed' => $worksheet['completed'],
                    'total' => $worksheet['total'],
                    'is_complete' => $worksheet['is_complete'],
                    'percent' => $worksheet['total'] === 0
                        ? 0
                        : round($worksheet['completed'] / $worksheet['total'] * 100, 1),
                ],
            ];
        });

        return view('evaluations.unit-index', [
            'evaluations' => $evaluations,
            'worksheetProgresses' => $worksheetProgresses,
            'years' => $years,
            'filters' => [
                'year' => $filters['year'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
        ]);
    }

    public function dashboard(
        Request $request,
        Evaluation $evaluation,
        EvaluationSummaryService $summaryService,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): View {
        abort_unless($request->user()->belongsToUnit($evaluation->organization_unit_id), 403);
        $deadlines->processForEvaluation($evaluation);
        $evaluation->refresh();
        abort_unless(Evaluation::query()->whereKey($evaluation->id)->assignedOrStarted()->exists(), 404);

        $evaluation->loadMissing(['cycle', 'unit', 'evaluator']);
        $worksheet = $progress->build($evaluation, 'unit');
        $worksheetProgresses = collect([
            $evaluation->id => [
                'completed' => $worksheet['completed'],
                'total' => $worksheet['total'],
                'is_complete' => $worksheet['is_complete'],
                'percent' => $worksheet['total'] === 0
                    ? 0
                    : round($worksheet['completed'] / $worksheet['total'] * 100, 1),
            ],
        ]);

        return view('dashboard', [
            'cycle' => $evaluation->cycle,
            'dashboardAllPeriods' => false,
            'isWorksheetDetail' => true,
            'sheetLayout' => $summaryService->sheetLayout($evaluation->cycle),
            'evaluations' => collect([$evaluation]),
            'worksheetProgresses' => $worksheetProgresses,
            'unitSummaries' => collect([
                $evaluation->id => $summaryService->summarize($evaluation, 'unit'),
            ]),
            'tppSummaries' => collect([
                $evaluation->id => $summaryService->summarize($evaluation, 'tpp'),
            ]),
        ]);
    }
}
