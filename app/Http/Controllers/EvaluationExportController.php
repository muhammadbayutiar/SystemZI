<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Models\User;
use App\Services\EvaluationWorkbookExporter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EvaluationExportController extends Controller
{
    public function __invoke(
        Request $request,
        Evaluation $evaluation,
        EvaluationWorkbookExporter $exporter,
    ): BinaryFileResponse {
        abort_unless($evaluation->status === Evaluation::STATUS_FINAL, 403);
        abort_unless(
            $request->user()->hasRole(User::ROLE_ADMIN)
                || $request->user()->belongsToUnit($evaluation->organization_unit_id)
                || $request->user()->isEvaluatorFor($evaluation),
            403,
        );

        $evaluation->load(['unit', 'cycle']);
        $path = $exporter->export($evaluation);
        $filename = 'LKE-ZI-'.$evaluation->unit->code.'-'.$evaluation->cycle->year.'.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
