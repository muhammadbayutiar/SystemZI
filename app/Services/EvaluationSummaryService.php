<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\EvaluationCycle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class EvaluationSummaryService
{
    public function __construct(private readonly WorkbookTemplateStorage $templateStorage) {}

    public function summarize(Evaluation $evaluation, string $mode = 'unit'): array
    {
        $summary = $mode === 'tpp' ? $evaluation->tpp_summary : $evaluation->unit_summary;

        return $summary === null ? [
            'has_scores' => false,
            'areas' => [],
            'results' => [],
            'result_sections' => [],
            'pengungkit_weight' => 0.0,
            'pengungkit_status' => null,
            'hasil_weight' => 0.0,
            'hasil_status' => null,
            'total_score' => 0.0,
            'percent' => 0.0,
            'result_score' => 0.0,
            'result_percent' => 0.0,
            'result_status' => null,
            'final_score' => 0.0,
            'final_status' => null,
        ] : array_merge([
            'has_scores' => true,
            'areas' => [],
            'results' => [],
            'result_sections' => [],
            'pengungkit_weight' => 0.0,
            'pengungkit_status' => null,
            'hasil_weight' => 0.0,
            'hasil_status' => null,
            'total_score' => 0.0,
            'percent' => 0.0,
            'result_score' => 0.0,
            'result_percent' => 0.0,
            'result_status' => null,
            'final_score' => 0.0,
            'final_status' => null,
        ], $summary);
    }

    public function sheetLayout(EvaluationCycle $cycle): array
    {
        $workbook = $this->templateStorage->load($cycle);
        $sheet = $workbook->getSheetByName('Utama');
        if ($sheet === null) {
            $workbook->disconnectWorksheets();
            throw new RuntimeException('Sheet Utama tidak ditemukan pada template Excel.');
        }

        try {
            $areas = [];
            for ($row = 6; $row <= 11; $row++) {
                $name = $this->cellText($sheet, 5, $row);
                if ($name === '') {
                    continue;
                }

                $areas[] = [
                    'name' => $name,
                    'weight' => $this->cellNumber($sheet, 8, $row),
                ];
            }

            $sections = [];
            foreach ([[15, [16, 17]], [18, [19]]] as [$sectionRow, $itemRows]) {
                $name = $this->cellText($sheet, 4, $sectionRow);
                if ($name === '') {
                    continue;
                }

                $items = [];
                foreach ($itemRows as $itemRow) {
                    $itemName = $this->cellText($sheet, 5, $itemRow);
                    if ($itemName === '') {
                        continue;
                    }

                    $items[] = [
                        'code' => $this->cellText($sheet, 4, $itemRow),
                        'name' => $itemName,
                        'weight' => $this->cellNumber($sheet, 8, $itemRow),
                    ];
                }

                $sections[] = [
                    'code' => $this->cellText($sheet, 3, $sectionRow),
                    'name' => $name,
                    'weight' => $this->cellNumber($sheet, 8, $sectionRow),
                    'items' => $items,
                ];
            }

            return [
                'title' => $this->cellText($sheet, 2, 1),
                'evaluation_type' => $this->cellText($sheet, 2, 2),
                'pengungkit_label' => trim($this->cellText($sheet, 2, 5).' '.$this->cellText($sheet, 3, 5)),
                'pengungkit_weight' => $this->cellNumber($sheet, 8, 5),
                'areas' => $areas,
                'hasil_label' => trim($this->cellText($sheet, 2, 14).' '.$this->cellText($sheet, 3, 14)),
                'hasil_weight' => $this->cellNumber($sheet, 8, 14),
                'result_sections' => $sections,
            ];
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function cellText(Worksheet $sheet, int $column, int $row): string
    {
        return trim((string) $sheet->getCell([$column, $row])->getFormattedValue());
    }

    private function cellNumber(Worksheet $sheet, int $column, int $row): float
    {
        $value = $sheet->getCell([$column, $row])->getCalculatedValue();
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (! is_numeric($value)) {
            throw new RuntimeException("Nilai bobot pada sheet Utama bukan angka (baris {$row}).");
        }

        return (float) $value;
    }
}
