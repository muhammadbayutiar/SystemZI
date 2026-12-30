<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Models\EvaluationResponseChange;
use App\Services\EvaluationSummaryService;
use App\Services\EvaluationWorksheetProgress;
use App\Services\WorkbookFormulaScorer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TppResultsController extends Controller
{
    public function index(Request $request, EvaluationSummaryService $summaryService): View
    {
        $evaluations = Evaluation::query()
            ->assignedToEvaluator((int) $request->user()->id)
            ->with(['cycle', 'unit'])
            ->get()
            ->sortBy(fn (Evaluation $evaluation): string => $evaluation->unit?->name ?? '')
            ->groupBy('evaluation_cycle_id')
            ->map(fn ($cycleEvaluations): array => [
                'cycle' => $cycleEvaluations->first()->cycle,
                'evaluations' => $cycleEvaluations,
            ])
            ->sortByDesc(fn (array $period): int => (int) $period['cycle']?->year)
            ->values();

        $assignedEvaluations = $evaluations->flatMap(fn (array $period) => $period['evaluations']);

        return view('evaluations.tpp-results.index', [
            'periods' => $evaluations,
            'summaries' => $assignedEvaluations->mapWithKeys(
                fn (Evaluation $evaluation): array => [
                    $evaluation->id => [
                        'unit' => $summaryService->summarize($evaluation, 'unit'),
                        'tpp' => $summaryService->summarize($evaluation, 'tpp'),
                    ],
                ],
            ),
        ]);
    }

    public function show(
        Request $request,
        Evaluation $evaluation,
        EvaluationSummaryService $summaryService,
        EvaluationWorksheetProgress $progress,
        WorkbookFormulaScorer $scorer,
    ): View {
        abort_unless($request->user()->isEvaluatorFor($evaluation), 403);

        $evaluation->load(['cycle', 'unit']);
        $worksheet = $progress->build($evaluation, 'tpp');
        $worksheetValues = $scorer->worksheetValues($evaluation);

        return view('evaluations.tpp-results.show', [
            'evaluation' => $evaluation,
            'unitSummary' => $summaryService->summarize($evaluation, 'unit'),
            'tppSummary' => $summaryService->summarize($evaluation, 'tpp'),
            'sheetLayout' => $summaryService->sheetLayout($evaluation->cycle),
            'worksheet' => $worksheet,
            'calculatedScores' => $worksheetValues['scores'],
            'unitCalculatedAnswers' => $worksheetValues['answers']['unit'],
            'tppCalculatedAnswers' => $worksheetValues['answers']['tpp'],
            'unitChangeHistory' => EvaluationResponseChange::query()
                ->where('evaluation_id', $evaluation->id)
                ->with('actor')
                ->orderBy('id')
                ->get()
                ->groupBy('evaluation_criterion_id'),
        ]);
    }
}
