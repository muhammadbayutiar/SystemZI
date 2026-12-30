<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\EvaluationCycle;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\EvaluationSummaryService;
use App\Services\EvaluationDeadlineManager;
use App\Services\EvaluationWorksheetProgress;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        EvaluationSummaryService $summaryService,
        EvaluationWorksheetProgress $worksheetProgress,
        EvaluationDeadlineManager $deadlines,
    ) {
        $deadlines->processExpired();
        $user = $request->user();
        $cycle = EvaluationCycle::query()->orderByDesc('year')->orderByDesc('id')->first();

        if ($user->hasRole(User::ROLE_ADMIN)) {
            $availableYears = EvaluationCycle::query()
                ->orderByDesc('year')
                ->distinct()
                ->pluck('year');
            $selectedYear = $request->validate([
                'year' => ['nullable', 'integer', Rule::in($availableYears->all())],
            ])['year'] ?? null;

            $assignments = EvaluationAssignment::query()
                ->when($selectedYear !== null, fn ($query) => $query->whereHas(
                    'cycle',
                    fn ($cycleQuery) => $cycleQuery->where('year', $selectedYear),
                ))
                ->with('evaluator')
                ->get()
                ->keyBy(fn (EvaluationAssignment $assignment): string => $assignment->evaluation_cycle_id.':'.$assignment->organization_unit_id);
            $trackedEvaluations = Evaluation::query()
                ->assignedOrStarted()
                ->when($selectedYear !== null, fn ($query) => $query->whereHas(
                    'cycle',
                    fn ($cycleQuery) => $cycleQuery->where('year', $selectedYear),
                ))
                ->with(['cycle', 'unit', 'evaluator'])
                ->withCount('responses')
                ->get()
                ->sortBy([
                    ['cycle.year', 'desc'],
                    ['cycle.id', 'desc'],
                    ['unit.name', 'asc'],
                ])
                ->values();

            $trackedEvaluations = $trackedEvaluations->map(function (Evaluation $evaluation) use (
                $assignments,
                $summaryService,
                $worksheetProgress,
            ): Evaluation {
                $key = $evaluation->evaluation_cycle_id.':'.$evaluation->organization_unit_id;
                $assignment = $assignments->get($key);
                if ($assignment !== null) {
                    $evaluation->setRelation('evaluator', $assignment->evaluator ?? $evaluation->evaluator);
                }

                $unit = $worksheetProgress->build($evaluation, 'unit');
                $tpp = $worksheetProgress->build($evaluation, 'tpp');
                $summary = $summaryService->summarize($evaluation, 'tpp');
                $unitPercent = $unit['total'] === 0 ? 0 : round($unit['completed'] / $unit['total'] * 100, 1);
                $tppPercent = $tpp['total'] === 0 ? 0 : round($tpp['completed'] / $tpp['total'] * 100, 1);

                $evaluation->setAttribute('dashboard_is_assigned', $assignment !== null);
                $evaluation->setAttribute('dashboard_unit_progress', [
                    'completed' => $unit['completed'],
                    'total' => $unit['total'],
                    'percent' => $unitPercent,
                ]);
                $evaluation->setAttribute('dashboard_tpp_progress', [
                    'completed' => $tpp['completed'],
                    'total' => $tpp['total'],
                    'percent' => $tppPercent,
                ]);
                $evaluation->setAttribute('dashboard_status_label', $this->evaluationStatusLabel(
                    $evaluation,
                    $unit['completed'],
                    $unit['total'],
                    $tpp['completed'],
                    $assignment !== null,
                ));
                $evaluation->setAttribute('dashboard_summary', $summary);

                return $evaluation;
            });

            $unitCompleted = $trackedEvaluations->sum(fn (Evaluation $evaluation): int => $evaluation->dashboard_unit_progress['completed']);
            $unitTotal = $trackedEvaluations->sum(fn (Evaluation $evaluation): int => $evaluation->dashboard_unit_progress['total']);
            $tppCompleted = $trackedEvaluations->sum(fn (Evaluation $evaluation): int => $evaluation->dashboard_tpp_progress['completed']);
            $tppTotal = $trackedEvaluations->sum(fn (Evaluation $evaluation): int => $evaluation->dashboard_tpp_progress['total']);
            $finalCount = $trackedEvaluations->where('status', Evaluation::STATUS_FINAL)->count();
            $activeUnitCount = OrganizationUnit::query()->where('is_active', true)->count();
            $inactiveUnitCount = OrganizationUnit::query()->where('is_active', false)->count();
            $tppCount = User::query()->where('role', User::ROLE_TPP)->count();
            $assignedTppCount = $assignments->pluck('evaluator')
                ->filter()
                ->unique('id')
                ->count();
            $cycles = EvaluationCycle::query()
                ->when($selectedYear !== null, fn ($query) => $query->where('year', $selectedYear))
                ->get(['id', 'status']);
            $activeCycleCount = $cycles->where('status', 'active')->count();

            return view('dashboard', [
                'cycle' => $cycle,
                'dashboardAllPeriods' => true,
                'availableYears' => $availableYears,
                'selectedYear' => $selectedYear,
                'unitCount' => $activeUnitCount,
                'activeUnitCount' => $activeUnitCount,
                'inactiveUnitCount' => $inactiveUnitCount,
                'tppCount' => $tppCount,
                'assignedTppCount' => $assignedTppCount,
                'unassignedTppCount' => max(0, $tppCount - $assignedTppCount),
                'periodCount' => $cycles->count(),
                'activePeriodCount' => $activeCycleCount,
                'inactivePeriodCount' => $cycles->count() - $activeCycleCount,
                'totalEvaluations' => $trackedEvaluations->count(),
                'finalCount' => $finalCount,
                'nonFinalCount' => $trackedEvaluations->count() - $finalCount,
                'unitProgress' => $unitTotal === 0 ? 0 : round($unitCompleted / $unitTotal * 100),
                'unitProgressDetail' => $unitCompleted.'/'.$unitTotal.' butir terisi',
                'tppProgress' => $tppTotal === 0 ? 0 : round($tppCompleted / $tppTotal * 100),
                'tppProgressDetail' => $tppCompleted.'/'.$tppTotal.' butir terisi',
                'finalProgress' => $trackedEvaluations->isEmpty()
                    ? 0
                    : round($finalCount / $trackedEvaluations->count() * 100),
                'evaluations' => $trackedEvaluations,
                'summaries' => $trackedEvaluations->mapWithKeys(
                    fn (Evaluation $evaluation) => [$evaluation->id => $evaluation->dashboard_summary],
                ),
            ]);
        }

        if ($user->hasRole(User::ROLE_UNIT_ADMIN)) {
            $unitId = $user->organization_unit_id;
            abort_if($unitId === null, 403);

            $assignments = EvaluationAssignment::query()
                ->where('organization_unit_id', $unitId)
                ->with('evaluator')
                ->get()
                ->keyBy('evaluation_cycle_id');
            $evaluations = Evaluation::query()
                ->where('organization_unit_id', $unitId)
                ->assignedOrStarted()
                ->with(['cycle', 'unit', 'evaluator'])
                ->get()
                ->each(function (Evaluation $evaluation) use ($assignments): void {
                    $assignment = $assignments->get($evaluation->evaluation_cycle_id);
                    if ($assignment !== null) {
                        $evaluation->setRelation('evaluator', $assignment->evaluator);
                        $evaluation->setAttribute('dashboard_unit_deadline_at', $assignment->unit_deadline_at);
                    }
                })
                ->sortBy([
                    ['cycle.year', 'desc'],
                    ['cycle.id', 'desc'],
                ])
                ->values();
            $worksheetProgresses = $evaluations->mapWithKeys(function (Evaluation $evaluation) use ($worksheetProgress): array {
                $progress = $worksheetProgress->build($evaluation, 'unit');

                return [
                    $evaluation->id => [
                        'completed' => $progress['completed'],
                        'total' => $progress['total'],
                        'is_complete' => $progress['is_complete'],
                        'percent' => $progress['total'] === 0
                            ? 0
                            : round($progress['completed'] / $progress['total'] * 100, 1),
                    ],
                ];
            });
            $totalCompleted = $worksheetProgresses->sum('completed');
            $totalItems = $worksheetProgresses->sum('total');

            return view('dashboard.unit-overview', [
                'evaluations' => $evaluations,
                'worksheetProgresses' => $worksheetProgresses,
                'totalEvaluations' => $evaluations->count(),
                'finalEvaluations' => $evaluations->where('status', Evaluation::STATUS_FINAL)->count(),
                'totalCompleted' => $totalCompleted,
                'totalItems' => $totalItems,
                'overallProgress' => $totalItems === 0
                    ? 0
                    : round($totalCompleted / $totalItems * 100, 1),
            ]);
        }

        if ($user->hasRole(User::ROLE_TPP)) {
            $evaluations = Evaluation::query()
                ->assignedToEvaluator((int) $user->id)
                ->with(['cycle', 'unit'])
                ->get()
                ->sortBy([
                    ['cycle.year', 'desc'],
                    ['cycle.id', 'desc'],
                    ['unit.name', 'asc'],
                ])
                ->values();
            $worksheetProgresses = $evaluations->mapWithKeys(function (Evaluation $evaluation) use ($worksheetProgress): array {
                $progress = $worksheetProgress->build($evaluation, 'tpp');

                return [
                    $evaluation->id => [
                        'completed' => $progress['completed'],
                        'total' => $progress['total'],
                        'is_complete' => $progress['is_complete'],
                        'percent' => $progress['total'] === 0
                            ? 0
                            : round($progress['completed'] / $progress['total'] * 100, 1),
                    ],
                ];
            });
            $totalCompleted = $worksheetProgresses->sum('completed');
            $totalItems = $worksheetProgresses->sum('total');

            return view('dashboard.tpp-overview', [
                'evaluations' => $evaluations,
                'worksheetProgresses' => $worksheetProgresses,
                'totalEvaluations' => $evaluations->count(),
                'finalEvaluations' => $evaluations->where('status', Evaluation::STATUS_FINAL)->count(),
                'totalCompleted' => $totalCompleted,
                'totalItems' => $totalItems,
                'overallProgress' => $totalItems === 0
                    ? 0
                    : round($totalCompleted / $totalItems * 100, 1),
                'periodYears' => $evaluations->pluck('cycle.year')->filter()->unique()->count(),
            ]);
        }

        $relevantCycles = EvaluationCycle::query()->whereHas('evaluations', function ($query) use ($user): void {
            $query->assignedToEvaluator((int) $user->id);
        });
        $cycle = $relevantCycles->orderByDesc('year')->orderByDesc('id')->first() ?? $cycle;

        $evaluations = $cycle
            ? Evaluation::query()
                ->where('evaluation_cycle_id', $cycle->id)
                ->assignedToEvaluator((int) $user->id)
                ->with(['unit', 'evaluator'])
                ->get()
            : collect();
        $isTpp = $user->hasRole(User::ROLE_TPP);
        $hasEvaluationDashboard = $isTpp;
        $worksheetMode = 'tpp';
        $worksheetProgresses = $hasEvaluationDashboard
            ? $evaluations->mapWithKeys(function (Evaluation $evaluation) use (
                $worksheetProgress,
                $worksheetMode,
                $isTpp,
            ): array {
                $progressMode = $isTpp && $evaluation->status === Evaluation::STATUS_REVISION_REQUIRED
                    ? 'unit'
                    : $worksheetMode;
                $progress = $worksheetProgress->build($evaluation, $progressMode);

                return [
                    $evaluation->id => [
                        'completed' => $progress['completed'],
                        'total' => $progress['total'],
                        'percent' => $progress['total'] === 0
                            ? 0
                            : round($progress['completed'] / $progress['total'] * 100, 1),
                    ],
                ];
            })
            : collect();
        $unitSummaries = $hasEvaluationDashboard
            ? $evaluations->mapWithKeys(
                fn (Evaluation $evaluation) => [
                    $evaluation->id => $summaryService->summarize($evaluation, 'unit'),
                ],
            )
            : collect();
        $tppSummaries = $hasEvaluationDashboard
            ? $evaluations->mapWithKeys(
                fn (Evaluation $evaluation) => [
                    $evaluation->id => $summaryService->summarize($evaluation, 'tpp'),
                ],
            )
            : collect();

        return view('dashboard', [
            'cycle' => $cycle,
            'dashboardAllPeriods' => false,
            'sheetLayout' => $hasEvaluationDashboard && $cycle ? $summaryService->sheetLayout($cycle) : null,
            'evaluations' => $evaluations,
            'worksheetProgresses' => $worksheetProgresses,
            'unitSummaries' => $unitSummaries,
            'tppSummaries' => $tppSummaries,
            'unitCount' => null,
            'tppCount' => null,
            'totalEvaluations' => $evaluations->count(),
            'unitProgress' => null,
            'tppProgress' => null,
            'finalProgress' => null,
            'summaries' => $evaluations->mapWithKeys(
                fn (Evaluation $evaluation) => [
                    $evaluation->id => $summaryService->summarize(
                        $evaluation,
                        $user->hasRole(User::ROLE_TPP) ? 'tpp' : 'unit',
                    ),
                ],
            ),
        ]);
    }

    private function evaluationStatusLabel(
        Evaluation $evaluation,
        int $unitCompleted,
        int $unitTotal,
        int $tppCompleted,
        bool $isAssigned,
    ): string {
        if ($evaluation->status === Evaluation::STATUS_FINAL) {
            return 'Finalisasi selesai';
        }

        if ($evaluation->status === Evaluation::STATUS_REVISION_REQUIRED) {
            return 'Perlu perbaikan oleh unit';
        }

        if ($evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED) {
            return $evaluation->tpp_started_at !== null || $tppCompleted > 0
                ? 'Sedang dinilai TPP'
                : 'Menunggu penilaian TPP';
        }

        if ($unitCompleted > 0 && $unitCompleted === $unitTotal) {
            return 'Isian unit lengkap, belum dikirim';
        }

        if ($unitCompleted > 0) {
            return 'Sedang dikerjakan unit';
        }

        if ($tppCompleted > 0 || $evaluation->tpp_started_at !== null) {
            return 'Ada pengerjaan TPP';
        }

        return $isAssigned ? 'Penugasan baru, belum dimulai' : 'Ada pengerjaan, belum ditugaskan';
    }
}
