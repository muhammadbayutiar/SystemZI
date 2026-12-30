<?php

use App\Models\EvaluationCycle;
use App\Services\WorkbookHierarchyNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

return new class extends Migration
{
    public function up(): void
    {
        $cycleIds = DB::table('evaluation_criteria')
            ->distinct()
            ->pluck('evaluation_cycle_id');

        foreach ($cycleIds as $cycleId) {
            $cycle = EvaluationCycle::query()->find($cycleId);
            if ($cycle === null || $cycle->template_path === null) {
                throw new RuntimeException(
                    "Tidak dapat membaca template rubrik periode evaluasi {$cycleId}."
                );
            }

            $path = Storage::disk('local')->path($cycle->template_path);
            if (! is_file($path)) {
                throw new RuntimeException(
                    "Template periode evaluasi {$cycleId} tidak ditemukan: {$path}"
                );
            }

            $workbook = IOFactory::load($path);
            $sheet = $workbook->getSheetByName('Jawaban');
            if ($sheet === null) {
                throw new RuntimeException(
                    "Template periode evaluasi {$cycleId} tidak memiliki sheet Jawaban."
                );
            }

            app(WorkbookHierarchyNormalizer::class)->normalize($cycle, $sheet);
            $workbook->disconnectWorksheets();
        }
    }

    public function down(): void
    {
    }
};
