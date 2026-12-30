<?php

namespace App\Services;

use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WorkbookHierarchyNormalizer
{
    public function normalize(EvaluationCycle $cycle, Worksheet $sheet): void
    {
        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $cycle->id)
            ->where('sheet_name', 'Jawaban')
            ->orderBy('display_order')
            ->get();
        $criteriaByRow = $criteria->keyBy('source_row');
        $criteriaById = $criteria->keyBy('id');

        foreach ($criteria as $aggregate) {
            $unitRows = $this->sumReferences($sheet->getCell([12, $aggregate->source_row])->getValue(), 'L');
            $tppRows = $this->sumReferences($sheet->getCell([17, $aggregate->source_row])->getValue(), 'Q');
            if ($unitRows === null || $unitRows !== $tppRows) {
                continue;
            }

            $children = [];
            $childrenWeight = 0.0;
            foreach ($unitRows as $sourceRow) {
                $child = $criteriaByRow->get($sourceRow);
                if (
                    $child === null
                    || $child->weight === null
                    || ! $this->canAttach($child, $aggregate, $criteriaById)
                ) {
                    $children = [];
                    break;
                }

                $children[] = $child;
                $childrenWeight += (float) $child->weight;
            }

            if (
                $children === []
                || $aggregate->weight === null
                || abs($childrenWeight - (float) $aggregate->weight) > 0.000001
            ) {
                continue;
            }

            foreach ($children as $child) {
                if ((int) $child->parent_id === (int) $aggregate->id) {
                    continue;
                }

                $child->parent_id = $aggregate->id;
                $child->save();
            }
        }

        $parentIds = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $cycle->id)
            ->whereNotNull('parent_id')
            ->select('parent_id')
            ->distinct();

        EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $cycle->id)
            ->whereIn('id', $parentIds)
            ->update([
                'answer_type' => null,
                'answer_min' => null,
                'answer_max' => null,
                'answer_options' => null,
            ]);
    }

    private function sumReferences(mixed $formula, string $column): ?array
    {
        $pattern = '/^=\s*SUM\(\s*'.$column.'\d+(?:\s*,\s*'.$column.'\d+)*\s*\)\s*$/i';
        if (! is_string($formula) || ! preg_match($pattern, $formula)) {
            return null;
        }

        preg_match_all('/'.$column.'(\d+)/i', $formula, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    private function canAttach(
        EvaluationCriterion $candidate,
        EvaluationCriterion $aggregate,
        Collection $criteriaById,
    ): bool {
        if ((int) $candidate->parent_id === (int) $aggregate->id) {
            return true;
        }

        if ($candidate->parent_id === $aggregate->parent_id) {
            return true;
        }

        $parentId = $candidate->parent_id;
        while ($parentId !== null) {
            if ((int) $parentId === (int) $aggregate->id) {
                return true;
            }

            $parentId = $criteriaById->get($parentId)?->parent_id;
        }

        return false;
    }
}
