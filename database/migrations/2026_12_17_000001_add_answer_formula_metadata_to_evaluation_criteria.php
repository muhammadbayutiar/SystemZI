<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

return new class extends Migration
{
    public function up(): void
    {
        $formulaMetadata = $this->formulaMetadataForExistingCriteria();

        Schema::table('evaluation_criteria', function (Blueprint $table) {
            $table->boolean('unit_answer_is_formula')->default(false);
            $table->boolean('tpp_answer_is_formula')->default(false);
        });

        foreach ($formulaMetadata as $criterionId => $metadata) {
            DB::table('evaluation_criteria')
                ->where('id', $criterionId)
                ->update($metadata);
        }
    }

    public function down(): void
    {
        Schema::table('evaluation_criteria', function (Blueprint $table) {
            $table->dropColumn(['unit_answer_is_formula', 'tpp_answer_is_formula']);
        });
    }

    private function formulaMetadataForExistingCriteria(): array
    {
        $metadata = [];
        $cycleIds = DB::table('evaluation_criteria')
            ->distinct()
            ->pluck('evaluation_cycle_id');

        foreach ($cycleIds as $cycleId) {
            $cycle = DB::table('evaluation_cycles')->where('id', $cycleId)->first();
            if ($cycle === null || $cycle->template_path === null) {
                throw new RuntimeException(
                    "Tidak dapat membaca template untuk klasifikasi rumus periode evaluasi {$cycleId}."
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

            $criteria = DB::table('evaluation_criteria')
                ->where('evaluation_cycle_id', $cycleId)
                ->where('sheet_name', 'Jawaban')
                ->get(['id', 'source_row']);

            foreach ($criteria as $criterion) {
                $metadata[$criterion->id] = [
                    'unit_answer_is_formula' => $sheet->getCell([11, $criterion->source_row])->getDataType()
                        === DataType::TYPE_FORMULA,
                    'tpp_answer_is_formula' => $sheet->getCell([16, $criterion->source_row])->getDataType()
                        === DataType::TYPE_FORMULA,
                ];
            }

            $workbook->disconnectWorksheets();
        }

        return $metadata;
    }
};
