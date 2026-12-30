<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationResponse;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class WorkbookFormulaScorer
{
    public function __construct(private readonly WorkbookTemplateStorage $templateStorage) {}

    public function populate(Evaluation $evaluation, string $mode = 'saved', array $answerOverrides = []): Spreadsheet
    {
        $workbook = $this->templateStorage->load($evaluation->cycle);
        $sheet = $workbook->getSheetByName('Jawaban');
        if ($sheet === null) {
            throw new RuntimeException('Sheet Jawaban tidak ditemukan pada template Excel.');
        }

        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->get();
        $responses = $evaluation->responses()->get()->keyBy('evaluation_criterion_id');
        $parentIds = $criteria->pluck('parent_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach ($criteria as $criterion) {
            $row = $criterion->source_row;
            $response = $responses->get($criterion->id);
            $unitAnswer = $response?->unit_answer;
            $tppAnswer = $response?->tpp_answer;
            if (array_key_exists($criterion->id, $answerOverrides['unit'] ?? [])) {
                $unitAnswer = $answerOverrides['unit'][$criterion->id];
            }
            if (array_key_exists($criterion->id, $answerOverrides['tpp'] ?? [])) {
                $tppAnswer = $answerOverrides['tpp'][$criterion->id];
            }

            if ($mode === 'tpp_summary' && ($tppAnswer === null || $tppAnswer === '')) {
                $tppAnswer = $unitAnswer;
            }

            if ($criterion->weight !== null) {
                $sheet->getCell([8, $row])->setValue((float) $criterion->weight);
            }

            $unitCell = $sheet->getCell([11, $row]);
            if (
                $criterion->answer_type !== null
                && ! $criterion->unit_answer_is_formula
                && ! in_array((int) $criterion->id, $parentIds, true)
                && $unitCell->getDataType() !== DataType::TYPE_FORMULA
            ) {
                $unitCell->setValue($unitAnswer);
            }

            $tppCell = $sheet->getCell([16, $row]);
            if ($criterion->tpp_answer_is_formula && $tppCell->getDataType() !== DataType::TYPE_FORMULA) {
                $unitFormula = $unitCell->getValue();
                if (
                    ! is_string($unitFormula)
                    || ! preg_match('/^=\s*\$?K\$?\d+\s*\/\s*\$?K\$?\d+\s*$/i', $unitFormula)
                ) {
                    throw new RuntimeException(
                        "Rumus jawaban TPP otomatis pada baris {$row} tidak dapat dibentuk dari rumus Unit."
                    );
                }

                $tppCell->setValue(preg_replace('/K/i', 'P', $unitFormula));
            }

            if (
                $criterion->answer_type !== null
                && ! $criterion->tpp_answer_is_formula
                && ! in_array((int) $criterion->id, $parentIds, true)
                && $tppCell->getDataType() !== DataType::TYPE_FORMULA
            ) {
                $tppCell->setValue($tppAnswer);
            }
        }

        $this->normalizePercentageFormulaLiterals($sheet, $criteria);
        $workbook->getCalculationEngine()->clearCalculationCache();

        if ($mode === 'unit_summary') {
            $this->useUnitScoreReferences($workbook);
        }

        return $workbook;
    }

    private function normalizePercentageFormulaLiterals(Worksheet $sheet, Collection $criteria): void
    {
        foreach ($criteria as $criterion) {
            if (trim((string) $criterion->answer_definition) !== '%') {
                continue;
            }

            foreach ([11, 16] as $column) {
                $cell = $sheet->getCell([$column, $criterion->source_row]);
                $formula = $cell->getValue();
                if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                    continue;
                }

                $numericFormula = str_replace('"100%"', '1', $formula);
                if ($numericFormula !== $formula) {
                    $cell->setValue($numericFormula);
                }
            }
        }
    }

    private function useUnitScoreReferences(Spreadsheet $workbook): void
    {
        $summary = $workbook->getSheetByName('Utama');
        if ($summary === null) {
            throw new RuntimeException('Sheet Utama tidak ditemukan pada template Excel.');
        }

        $lastRow = $summary->getHighestRow();
        $lastColumn = Coordinate::columnIndexFromString($summary->getHighestColumn());
        $pattern = '/((?:\'Jawaban\'|Jawaban)!)(\$?)([QR])(?=\$?\d)/i';

        for ($row = 1; $row <= $lastRow; $row++) {
            for ($column = 1; $column <= $lastColumn; $column++) {
                $cell = $summary->getCell([$column, $row]);
                $formula = $cell->getValue();
                if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                    continue;
                }

                $unitFormula = preg_replace_callback(
                    $pattern,
                    fn (array $matches): string => $matches[1].$matches[2].(
                        strtoupper($matches[3]) === 'Q' ? 'L' : 'M'
                    ),
                    $formula,
                );
                if ($unitFormula !== $formula) {
                    $cell->setValue($unitFormula);
                }
            }
        }

        $workbook->getCalculationEngine()->clearCalculationCache();
    }

    public function calculatedAnswers(Evaluation $evaluation, string $mode): array
    {
        if (! in_array($mode, ['unit', 'tpp'], true)) {
            throw new InvalidArgumentException('Mode penghitungan jawaban tidak valid.');
        }

        $workbook = $this->populate($evaluation);
        $sheet = $workbook->getSheetByName('Jawaban');
        if ($sheet === null) {
            throw new RuntimeException('Sheet Jawaban tidak ditemukan pada template Excel.');
        }

        $column = $mode === 'unit' ? 11 : 16;
        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->get();
        $answers = [];

        foreach ($criteria as $criterion) {
            $isFormula = $mode === 'unit'
                ? $criterion->unit_answer_is_formula
                : $criterion->tpp_answer_is_formula;
            $cell = $sheet->getCell([$column, $criterion->source_row]);
            if (! $isFormula && $cell->getDataType() !== DataType::TYPE_FORMULA) {
                continue;
            }

            $value = $cell->getCalculatedValue();
            $answers[$criterion->id] = is_string($value) && str_starts_with($value, '#')
                ? null
                : $cell->getFormattedValue();
        }

        $workbook->disconnectWorksheets();

        return $answers;
    }

    public function worksheetValues(
        Evaluation $evaluation,
        array $answerOverrides = [],
        ?string $previewMode = null,
    ): array
    {
        $workbook = $this->populate($evaluation, answerOverrides: $answerOverrides);
        $sheet = $workbook->getSheetByName('Jawaban');
        if ($sheet === null) {
            throw new RuntimeException('Sheet Jawaban tidak ditemukan pada template Excel.');
        }

        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->get();
        $emptyParentIds = [];
        if ($previewMode !== null) {
            if (! in_array($previewMode, ['unit', 'tpp'], true)) {
                throw new InvalidArgumentException('Mode pratinjau skor tidak valid.');
            }
            $emptyParentIds = $this->zeroEmptyParentScores($sheet, $criteria, $previewMode);
            $workbook->getCalculationEngine()->clearCalculationCache();
        }
        $values = [
            'answers' => ['unit' => [], 'tpp' => []],
            'scores' => ['unit' => [], 'tpp' => []],
        ];

        foreach ($criteria as $criterion) {
            $row = $criterion->source_row;

            foreach ([
                'unit' => ['answer' => 11, 'score' => 12, 'percent' => 13, 'answer_is_formula' => $criterion->unit_answer_is_formula],
                'tpp' => ['answer' => 16, 'score' => 17, 'percent' => 18, 'answer_is_formula' => $criterion->tpp_answer_is_formula],
            ] as $mode => $columns) {
                $answerCell = $sheet->getCell([$columns['answer'], $row]);
                if ($columns['answer_is_formula'] || $answerCell->getDataType() === DataType::TYPE_FORMULA) {
                    $values['answers'][$mode][$criterion->id] = $this->formattedFormulaValue($answerCell);
                }

                if (isset($emptyParentIds[$criterion->id])) {
                    continue;
                }

                $scoreCell = $sheet->getCell([$columns['score'], $row]);
                $scoreFormula = $scoreCell->getValue();
                $scoreValue = $scoreCell->getCalculatedValue();
                if (
                    (! is_string($scoreFormula) || ! str_starts_with($scoreFormula, '='))
                    && ! is_numeric($scoreValue)
                ) {
                    continue;
                }

                $score = $this->formattedFormulaValue($scoreCell);
                $percentCell = $sheet->getCell([$columns['percent'], $row]);
                $percentFormula = $percentCell->getValue();
                $percent = is_string($percentFormula) && str_starts_with($percentFormula, '=')
                    ? $this->formattedFormulaValue($percentCell)
                    : (
                        is_numeric($scoreValue) && $criterion->weight !== null && (float) $criterion->weight > 0
                            ? NumberFormat::toFormattedString(
                                (float) $scoreValue / (float) $criterion->weight,
                                NumberFormat::FORMAT_PERCENTAGE_00,
                            )
                            : null
                    );

                $values['scores'][$mode][$criterion->id] = [
                    'score' => $score,
                    'percent' => $percent,
                ];
            }
        }

        $workbook->disconnectWorksheets();

        return $values;
    }

    private function zeroEmptyParentScores(Worksheet $sheet, Collection $criteria, string $mode): array
    {
        $answerColumn = $mode === 'unit' ? 11 : 16;
        $scoreColumn = $mode === 'unit' ? 12 : 17;
        $children = $criteria->groupBy('parent_id');
        $answered = [];

        foreach ($criteria as $criterion) {
            if (
                $criterion->answer_type === null
                || ($mode === 'unit' ? $criterion->unit_answer_is_formula : $criterion->tpp_answer_is_formula)
            ) {
                continue;
            }

            $answer = $sheet->getCell([$answerColumn, $criterion->source_row])->getValue();
            $answered[$criterion->id] = $answer !== null && trim((string) $answer) !== '';
        }

        $hasAnsweredDescendant = function (int $criterionId) use (&$hasAnsweredDescendant, $children, $answered): bool {
            foreach ($children->get($criterionId, collect()) as $child) {
                if (($answered[$child->id] ?? false) || $hasAnsweredDescendant((int) $child->id)) {
                    return true;
                }
            }

            return false;
        };

        $emptyParentIds = [];
        foreach ($criteria as $criterion) {
            if (
                $children->get($criterion->id, collect())->isEmpty()
                || $hasAnsweredDescendant((int) $criterion->id)
            ) {
                continue;
            }

            $scoreCell = $sheet->getCell([$scoreColumn, $criterion->source_row]);
            $formula = $scoreCell->getValue();
            if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                continue;
            }

            $scoreCell->setValue(0);
            $emptyParentIds[$criterion->id] = true;
        }

        return $emptyParentIds;
    }

    private function formattedFormulaValue(Cell $cell): ?string
    {
        $value = $cell->getCalculatedValue();
        if ($value === null || $value === '' || (is_string($value) && str_starts_with($value, '#'))) {
            return null;
        }

        return (string) $cell->getFormattedValue();
    }

    public function refreshScores(Evaluation $evaluation, string $mode): void
    {
        if (! in_array($mode, ['unit', 'tpp'], true)) {
            throw new InvalidArgumentException('Mode penghitungan skor tidak valid.');
        }

        $evaluation->loadMissing('cycle');
        $workbook = $this->populate($evaluation, $mode === 'unit' ? 'unit_summary' : 'tpp_summary');
        $sheet = $workbook->getSheetByName('Jawaban');
        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->get();
        $responses = $evaluation->responses()->get()->keyBy('evaluation_criterion_id');

        foreach ($criteria as $criterion) {
            $row = $criterion->source_row;
            $scoreColumn = $mode === 'unit' ? 12 : 17;
            $formula = $sheet->getCell([$scoreColumn, $row])->getValue();
            if (! is_string($formula) || ! str_starts_with($formula, '=')) {
                continue;
            }

            $response = $responses->get($criterion->id)
                ?? new EvaluationResponse([
                    'evaluation_id' => $evaluation->id,
                    'evaluation_criterion_id' => $criterion->id,
                ]);

            if ($mode === 'unit') {
                $response->unit_score = $this->formulaNumber($sheet->getCell([12, $row])->getCalculatedValue(), $row, 'L');
            } else {
                $response->tpp_score = $this->formulaNumber($sheet->getCell([17, $row])->getCalculatedValue(), $row, 'Q');
            }

            $response->save();
        }

        $workbook->getCalculationEngine()->clearCalculationCache();
        $summary = $this->readSummary($workbook);

        $evaluation->forceFill([$mode.'_summary' => $summary])->save();
    }

    private function readSummary(Spreadsheet $workbook): array
    {
        $sheet = $workbook->getSheetByName('Utama');
        if ($sheet === null) {
            throw new RuntimeException('Sheet Utama tidak ditemukan pada template Excel.');
        }

        $areas = [];
        for ($row = 6; $row <= 11; $row++) {
            $name = trim((string) $sheet->getCell([5, $row])->getFormattedValue());
            if ($name === '') {
                continue;
            }
            $areas[] = [
                'name' => $name,
                'weight' => $this->displayNumber($sheet->getCell([8, $row])->getCalculatedValue()),
                'pemenuhan' => $this->displayNumber($sheet->getCell([9, $row])->getCalculatedValue()),
                'reform' => $this->displayNumber($sheet->getCell([10, $row])->getCalculatedValue()),
                'score' => $this->displayNumber($sheet->getCell([11, $row])->getCalculatedValue()),
                'percent' => $this->displayNumber($sheet->getCell([12, $row])->getCalculatedValue()),
                'status' => trim((string) $sheet->getCell([13, $row])->getCalculatedValue()),
            ];
        }

        $results = [];
        $resultSections = [];
        foreach ([[15, [16, 17]], [18, [19]]] as [$row, $itemRows]) {
            $name = trim((string) $sheet->getCell([4, $row])->getFormattedValue());
            if ($name === '') {
                continue;
            }

            $items = [];
            foreach ($itemRows as $itemRow) {
                $itemName = trim((string) $sheet->getCell([5, $itemRow])->getFormattedValue());
                if ($itemName === '') {
                    continue;
                }
                $items[] = [
                    'code' => trim((string) $sheet->getCell([4, $itemRow])->getFormattedValue()),
                    'name' => $itemName,
                    'weight' => $this->displayNumber($sheet->getCell([8, $itemRow])->getCalculatedValue()),
                    'score' => $this->displayNumber($sheet->getCell([11, $itemRow])->getCalculatedValue()),
                    'percent' => $this->displayNumber($sheet->getCell([12, $itemRow])->getCalculatedValue()),
                    'status' => trim((string) $sheet->getCell([13, $itemRow])->getCalculatedValue()),
                ];
            }

            $section = [
                'name' => $name,
                'weight' => $this->displayNumber($sheet->getCell([8, $row])->getCalculatedValue()),
                'score' => $this->displayNumber($sheet->getCell([11, $row])->getCalculatedValue()),
                'percent' => $this->displayNumber($sheet->getCell([12, $row])->getCalculatedValue()),
                'status' => trim((string) $sheet->getCell([13, $row])->getCalculatedValue()),
                'items' => $items,
            ];
            $resultSections[] = $section;
            $results[] = $section;
        }

        return [
            'has_scores' => true,
            'areas' => $areas,
            'results' => $results,
            'result_sections' => $resultSections,
            'pengungkit_weight' => $this->displayNumber($sheet->getCell([8, 5])->getCalculatedValue()),
            'pengungkit_status' => trim((string) $sheet->getCell([13, 12])->getCalculatedValue()),
            'hasil_weight' => $this->displayNumber($sheet->getCell([8, 14])->getCalculatedValue()),
            'hasil_status' => trim((string) $sheet->getCell([13, 20])->getCalculatedValue()),
            'total_score' => $this->displayNumber($sheet->getCell([11, 12])->getCalculatedValue()),
            'percent' => $this->displayNumber($sheet->getCell([12, 12])->getCalculatedValue()),
            'result_score' => $this->displayNumber($sheet->getCell([11, 20])->getCalculatedValue()),
            'result_percent' => $this->displayNumber($sheet->getCell([12, 20])->getCalculatedValue()),
            'result_status' => trim((string) $sheet->getCell([13, 20])->getCalculatedValue()),
            'final_score' => $this->displayNumber($sheet->getCell([11, 22])->getCalculatedValue()),
            'final_status' => trim((string) $sheet->getCell([13, 22])->getCalculatedValue()),
        ];
    }

    private function formulaNumber(mixed $value, int $row, string $column): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            throw new InvalidArgumentException(
                "Rumus skor {$column}{$row} tidak menghasilkan angka: ".(string) $value
            );
        }

        return (float) $value;
    }

    private function displayNumber(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Rumus pada sheet Utama menghasilkan nilai bukan angka.');
        }

        return (float) $value;
    }
}
