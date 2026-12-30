<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Services\EvaluationDeadlineManager;
use App\Services\EvaluationSummaryService;
use App\Services\EvaluationWorksheetProgress;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TppEvaluationController extends Controller
{
    public function dashboard(
        Request $request,
        Evaluation $evaluation,
        EvaluationSummaryService $summaryService,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): View {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);
        $deadlines->processForEvaluation($evaluation);
        $evaluation->refresh();

        $evaluation->loadMissing(['cycle', 'unit', 'evaluator']);
        $worksheet = $progress->build($evaluation, 'tpp');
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

    public function __invoke(
        Request $request,
        EvaluationWorksheetProgress $progress,
        EvaluationDeadlineManager $deadlines,
    ): View
    {
        $deadlines->processExpired();
        $evaluations = Evaluation::query()
            ->assignedToEvaluator((int) $request->user()->id)
            ->with(['cycle', 'unit'])
            ->get()
            ->sortByDesc(fn (Evaluation $evaluation): int => (int) $evaluation->cycle?->year)
            ->values();

        $worksheetProgresses = $evaluations->mapWithKeys(function (Evaluation $evaluation) use ($progress): array {
            $mode = in_array($evaluation->status, [
                Evaluation::STATUS_DRAFT,
                Evaluation::STATUS_REVISION_REQUIRED,
            ], true) ? 'unit' : 'tpp';
            $worksheet = $progress->build($evaluation, $mode);

            return [
                $evaluation->id => [
                    'completed' => $worksheet['completed'],
                    'total' => $worksheet['total'],
                    'percent' => $worksheet['total'] === 0
                        ? 0
                        : round($worksheet['completed'] / $worksheet['total'] * 100, 1),
                ],
            ];
        });

        $unitGroups = $evaluations
            ->groupBy('organization_unit_id')
            ->map(fn ($unitEvaluations): array => [
                'unit' => $unitEvaluations->first()->unit,
                'evaluations' => $unitEvaluations,
            ])
            ->values();

        return view('evaluations.tpp-index', [
            'unitGroups' => $unitGroups,
            'worksheetProgresses' => $worksheetProgresses,
        ]);
    }
}
