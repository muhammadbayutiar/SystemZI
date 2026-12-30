<?php

namespace App\Services;

use App\Models\EvaluationCriterion;
use App\Models\EvaluationCycle;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

class WorkbookTemplateImporter
{
    public function __construct(private readonly WorkbookHierarchyNormalizer $hierarchyNormalizer) {}

    public function import(EvaluationCycle $cycle, string $path): int
    {
        $workbook = IOFactory::load($path);

        foreach (['Utama', 'Jawaban'] as $requiredSheet) {
            if (! $workbook->sheetNameExists($requiredSheet)) {
                throw new InvalidArgumentException("Template tidak memiliki sheet wajib: {$requiredSheet}.");
            }
        }

        $sheet = $workbook->getSheetByName('Jawaban');
        $maximumRow = $sheet->getHighestDataRow();
        $stack = [];
        $imported = 0;

        if ($cycle->evaluations()->whereHas('responses')->exists()) {
            throw new InvalidArgumentException(
                'Rubrik tidak dapat diganti setelah isian evaluasi mulai tersimpan. Buat periode baru.'
            );
        }

        DB::transaction(function () use ($cycle, $sheet, $maximumRow, &$stack, &$imported): void {
            EvaluationCriterion::query()
                ->where('evaluation_cycle_id', $cycle->id)
                ->delete();

            for ($row = 2; $row <= $maximumRow; $row++) {
                $labels = [];
                $depth = null;
                $previousColumn = null;
                for ($column = 2; $column <= 7; $column++) {
                    $value = trim((string) $sheet->getCell([$column, $row])->getFormattedValue());
                    if ($value !== '') {
                        if (
                            $previousColumn === $column - 1
                            && $labels !== []
                            && $labels[array_key_last($labels)] === $value
                        ) {
                            continue;
                        }

                        $labels[] = $value;
                        $depth = $column;
                        $previousColumn = $column;
                    }
                }

                if ($labels === []) {
                    continue;
                }

                $parentId = null;
                if ($depth !== null) {
                    for ($parentDepth = $depth - 1; $parentDepth >= 2; $parentDepth--) {
                        if (isset($stack[$parentDepth])) {
                            $parentId = $stack[$parentDepth];
                            break;
                        }
                    }
                }
                if (in_array($labels[0] ?? null, ['A.', 'B.'], true)) {
                    $parentId = null;
                }

                $label = implode(' ', $labels);
                $weight = $sheet->getCell([8, $row])->getCalculatedValue();
                $weight = is_numeric($weight) ? (float) $weight : null;
                $guideline = $this->cellText($sheet, 9, $row);
                $answerDefinition = $this->cellText($sheet, 10, $row);
                $options = $this->parseOptions($answerDefinition);
                $answerType = $this->answerType($answerDefinition, $options);
                [$answerMin, $answerMax] = $this->answerRange($answerDefinition);
                $unitScoreFormula = $sheet->getCell([12, $row])->getValue();
                $tppScoreFormula = $sheet->getCell([17, $row])->getValue();
                $unitAnswerCell = $sheet->getCell([11, $row]);
                $tppAnswerCell = $sheet->getCell([16, $row]);
                $unitAnswerIsFormula = $unitAnswerCell->getDataType() === DataType::TYPE_FORMULA;
                $tppAnswerIsFormula = $tppAnswerCell->getDataType() === DataType::TYPE_FORMULA;

                if (
                    ! $tppAnswerIsFormula
                    && $unitAnswerIsFormula
                    && trim($answerDefinition) === '%'
                    && is_numeric($tppAnswerCell->getValue())
                    && is_string($unitAnswerCell->getValue())
                    && preg_match('/^=\s*\$?K\$?\d+\s*\/\s*\$?K\$?\d+\s*$/i', $unitAnswerCell->getValue())
                ) {
                    $tppAnswerIsFormula = true;
                }

                $criterion = EvaluationCriterion::query()->create([
                    'evaluation_cycle_id' => $cycle->id,
                    'parent_id' => $parentId,
                    'sheet_name' => 'Jawaban',
                    'source_row' => $row,
                    'criterion_code' => null,
                    'label' => $label,
                    'guideline' => $guideline,
                    'answer_definition' => $answerDefinition !== '' ? $answerDefinition : null,
                    'weight' => $weight,
                    'answer_type' => $answerType,
                    'answer_min' => $answerMin,
                    'answer_max' => $answerMax,
                    'answer_options' => $options,
                    'unit_answer_is_formula' => $unitAnswerIsFormula,
                    'tpp_answer_is_formula' => $tppAnswerIsFormula,
                    'is_scored' => (is_string($unitScoreFormula) && str_starts_with($unitScoreFormula, '='))
                        || (is_string($tppScoreFormula) && str_starts_with($tppScoreFormula, '='))
                        || is_numeric($unitScoreFormula)
                        || is_numeric($tppScoreFormula),
                    'display_order' => $row,
                ]);

                if ($depth !== null) {
                    $stack[$depth] = $criterion->id;
                    foreach (array_keys($stack) as $stackDepth) {
                        if ($stackDepth > $depth) {
                            unset($stack[$stackDepth]);
                        }
                    }
                }

                $imported++;
            }

            $this->hierarchyNormalizer->normalize($cycle, $sheet);
        });

        return $imported;
    }

    private function parseOptions(string $definition): ?array
    {
        $definition = trim($definition);
        if ($definition === '' || ! str_contains($definition, '/')) {
            return null;
        }

        $options = array_map('trim', explode('/', $definition));
        if (count($options) < 2 || count($options) > 8) {
            return null;
        }

        foreach ($options as $option) {
            if (! preg_match('/^[A-Za-z0-9]+$/', $option)) {
                return null;
            }
        }

        return $options;
    }

    private function answerType(string $definition, ?array $options): ?string
    {
        if ($options !== null) {
            return 'choice';
        }

        if (preg_match('/jumlah/i', $definition)) {
            return 'integer';
        }

        if (preg_match('/%|persentase|nilai|rupiah/i', $definition)) {
            return 'number';
        }

        return $definition === '' ? null : 'text';
    }

    private function answerRange(string $definition): array
    {
        if (! preg_match('/\(\s*(-?\d+(?:[.,]\d+)?)\s*-\s*(-?\d+(?:[.,]\d+)?)\s*\)/', $definition, $matches)) {
            return [null, null];
        }

        return [
            (float) str_replace(',', '.', $matches[1]),
            (float) str_replace(',', '.', $matches[2]),
        ];
    }

    private function cellText($sheet, int $column, int $row): string
    {
        $value = $sheet->getCell([$column, $row])->getFormattedValue();

        return is_string($value) ? trim($value) : (string) $value;
    }
}
