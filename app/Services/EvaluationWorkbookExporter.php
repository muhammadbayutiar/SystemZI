<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\EvaluationCriterion;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

class EvaluationWorkbookExporter
{
    public function __construct(private readonly WorkbookFormulaScorer $scorer) {}

    public function export(Evaluation $evaluation): string
    {
        abort_unless($evaluation->status === Evaluation::STATUS_FINAL, 403);

        $workbook = $this->scorer->populate($evaluation);
        $summarySheet = $workbook->getSheetByName('Utama');
        if ($summarySheet === null) {
            throw new RuntimeException('Sheet Utama tidak ditemukan pada template Excel.');
        }

        $sheet = $workbook->getSheetByName('Jawaban');
        if ($sheet === null) {
            throw new RuntimeException('Sheet Jawaban tidak ditemukan pada template Excel.');
        }

        $evaluation->loadMissing('unit');
        $summarySheet->setCellValue('B1', $evaluation->worksheet_title);

        $criteria = EvaluationCriterion::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('sheet_name', 'Jawaban')
            ->get()
            ->keyBy('id');
        $responses = $evaluation->responses()->get()->keyBy('evaluation_criterion_id');

        foreach ($criteria as $criterion) {
            $row = $criterion->source_row;
            foreach ([14, 15, 19] as $column) {
                $sheet->getCell([$column, $row])->setValue(null);
            }

            $response = $responses->get($criterion->id);
            if ($response === null) {
                continue;
            }

            $sheet->getCell([14, $row])->setValue($response->unit_explanation);
            $sheet->getCell([15, $row])->setValue($response->unit_evidence);
            $sheet->getCell([19, $row])->setValue($response->tpp_note);
        }

        $workbook->setActiveSheetIndexByName('Utama');
        $path = tempnam(sys_get_temp_dir(), 'lke-zi-export-');
        if ($path === false) {
            throw new RuntimeException('File sementara ekspor tidak dapat dibuat.');
        }

        $writer = new Xlsx($workbook);
        $writer->setPreCalculateFormulas(false);
        try {
            $writer->save($path);
        } catch (Throwable $exception) {
            if (is_file($path) && ! unlink($path)) {
                report(new RuntimeException('File sementara ekspor gagal dihapus setelah ekspor gagal.'));
            }

            throw $exception;
        } finally {
            $workbook->disconnectWorksheets();
        }

        return $path;
    }
}
