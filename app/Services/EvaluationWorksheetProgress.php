<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\EvaluationCriterion;
use Illuminate\Support\Collection;

class EvaluationWorksheetProgress
{
    public function build(Evaluation $evaluation, string $mode): array
    {
        if (! in_array($mode, ['unit', 'tpp'], true)) {
            throw new \InvalidArgumentException('Mode lembar kerja tidak valid.');
        }

        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->orderBy('display_order')
            ->get();
        $responses = $evaluation->responses()->get()->keyBy('evaluation_criterion_id');
        $children = $criteria->groupBy('parent_id');
        $unlockedIds = [];
        $calculatedAnnotationIds = [];

        $result = $this->buildChildren(
            null,
            $children,
            $responses,
            $mode,
            $unlockedIds,
            $calculatedAnnotationIds,
        );
        $total = $result['total'];
        $completed = $result['completed'];
        $steps = [];
        $this->collectSteps($result['nodes'], [], null, $steps);
        $currentStepIndex = $this->currentStepIndex($steps, $evaluation->status);

        return [
            'nodes' => $result['nodes'],
            'total' => $total,
            'completed' => $completed,
            'unlocked_ids' => $unlockedIds,
            'calculated_annotation_ids' => $calculatedAnnotationIds,
            'is_complete' => $total > 0 && $completed === $total,
            'steps' => $steps,
            'current_step_index' => $currentStepIndex,
        ];
    }

    private function collectSteps(
        array $nodes,
        array $path,
        ?int $parentId,
        array &$steps,
    ): void {
        $questionBlock = [];

        foreach ($nodes as $node) {
            if ($node['is_question'] || $node['is_calculated']) {
                $questionBlock[] = $node;

                continue;
            }

            if ($questionBlock !== []) {
                $this->appendStep($questionBlock, $path, $parentId, $steps);
                $questionBlock = [];
            }

            if ($node['children'] !== []) {
                $nextPath = [...$path, [
                    'id' => (int) $node['criterion']->id,
                    'label' => $node['criterion']->label,
                    'criterion' => $node['criterion'],
                ]];
                $this->collectSteps($node['children'], $nextPath, (int) $node['criterion']->id, $steps);
            }
        }

        if ($questionBlock !== []) {
            $this->appendStep($questionBlock, $path, $parentId, $steps);
        }
    }

    private function appendStep(array $questions, array $path, ?int $parentId, array &$steps): void
    {
        $total = array_sum(array_column($questions, 'total'));
        $completed = array_sum(array_column($questions, 'completed'));
        if ($total === 0) {
            return;
        }

        $steps[] = [
            'id' => 'step-'.($parentId ?? 'root').'-'.$questions[0]['criterion']->id,
            'title' => $path === [] ? 'Lembar Kerja' : $path[array_key_last($path)]['label'],
            'breadcrumb' => array_column($path, 'label'),
            'guidance' => array_column($path, 'criterion'),
            'nodes' => $questions,
            'total' => $total,
            'completed' => $completed,
            'complete' => $completed === $total,
            'locked' => count(array_filter($questions, fn (array $question): bool => ! $question['locked'])) === 0,
        ];
    }

    private function currentStepIndex(array $steps, string $evaluationStatus): ?int
    {
        if ($steps === []) {
            return null;
        }

        foreach ($steps as $index => $step) {
            if (! $step['complete']) {
                return $index;
            }
        }

        return $evaluationStatus === Evaluation::STATUS_REVISION_REQUIRED ? 0 : count($steps) - 1;
    }

    private function buildChildren(
        ?int $parentId,
        Collection $children,
        Collection $responses,
        string $mode,
        array &$unlockedIds,
        array &$calculatedAnnotationIds,
    ): array {
        $nodes = [];
        $total = 0;
        $completed = 0;

        foreach ($children->get($parentId, collect()) as $criterion) {
            $hasChildren = $children->has($criterion->id);
            $response = $responses->get($criterion->id);

            if ($hasChildren) {
                $childResult = $this->buildChildren(
                    (int) $criterion->id,
                    $children,
                    $responses,
                    $mode,
                    $unlockedIds,
                    $calculatedAnnotationIds,
                );
                $nodeTotal = $childResult['total'];
                $nodeCompleted = $childResult['completed'];
                $isComplete = $nodeTotal === 0 || $nodeCompleted === $nodeTotal;
                $hasUnlocked = $this->containsUnlocked($childResult['nodes']);

                $nodes[] = [
                    'criterion' => $criterion,
                    'response' => $response,
                    'is_question' => false,
                    'is_calculated' => false,
                    'locked' => false,
                    'complete' => $isComplete,
                    'total' => $nodeTotal,
                    'completed' => $nodeCompleted,
                    'has_unlocked' => $hasUnlocked,
                    'children' => $childResult['nodes'],
                ];
                $total += $nodeTotal;
                $completed += $nodeCompleted;

                continue;
            }

            $isCalculated = $mode === 'unit'
                ? $criterion->unit_answer_is_formula
                : $criterion->tpp_answer_is_formula;

            if ($criterion->answer_type !== null && ! $isCalculated) {
                $answer = $mode === 'unit' ? $response?->unit_answer : $response?->tpp_answer;
                $isCompleted = $answer !== null && trim((string) $answer) !== '';

                $unlockedIds[] = $criterion->id;

                $nodes[] = [
                    'criterion' => $criterion,
                    'response' => $response,
                    'is_question' => true,
                    'is_calculated' => false,
                    'locked' => false,
                    'complete' => $isCompleted,
                    'total' => 1,
                    'completed' => $isCompleted ? 1 : 0,
                    'has_unlocked' => true,
                    'children' => [],
                ];
                $total++;
                $completed += $isCompleted ? 1 : 0;

                continue;
            }

            if ($isCalculated) {
                $calculatedAnnotationIds[] = (int) $criterion->id;

                $nodes[] = [
                    'criterion' => $criterion,
                    'response' => $response,
                    'is_question' => false,
                    'is_calculated' => true,
                    'locked' => false,
                    'complete' => true,
                    'total' => 0,
                    'completed' => 0,
                    'has_unlocked' => false,
                    'children' => [],
                ];

                continue;
            }

            $nodes[] = [
                'criterion' => $criterion,
                'response' => $response,
                'is_question' => false,
                'is_calculated' => false,
                'locked' => false,
                'complete' => true,
                'total' => 0,
                'completed' => 0,
                'has_unlocked' => false,
                'children' => [],
            ];
        }

        return compact('nodes', 'total', 'completed');
    }

    private function containsUnlocked(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if ($node['is_question'] && ! $node['locked']) {
                return true;
            }

            if ($this->containsUnlocked($node['children'])) {
                return true;
            }
        }

        return false;
    }
}
