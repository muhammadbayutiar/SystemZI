<?php

namespace App\Services;

use App\Models\EvaluationCycle;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;

class WorkbookTemplateStorage
{
    private const MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function has(EvaluationCycle $cycle): bool
    {
        if ($cycle->template_path !== null && Storage::disk('local')->exists($cycle->template_path)) {
            return true;
        }

        if (array_key_exists('stored_template_exists', $cycle->getAttributes())) {
            return (bool) $cycle->getAttribute('stored_template_exists');
        }

        return $cycle->storedTemplate()->exists();
    }

    public function store(EvaluationCycle $cycle, string $contents): void
    {
        $cycle->storedTemplate()->updateOrCreate([], [
            'contents' => base64_encode($contents),
            'mime_type' => self::MIME_TYPE,
        ]);
    }

    public function contents(EvaluationCycle $cycle): string
    {
        $storedTemplate = $cycle->storedTemplate()->first();
        if ($storedTemplate !== null) {
            $contents = base64_decode($storedTemplate->contents, true);
            if (! is_string($contents)) {
                throw new RuntimeException('Template Excel di database tidak dapat dibaca.');
            }

            return $contents;
        }

        if ($cycle->template_path !== null && Storage::disk('local')->exists($cycle->template_path)) {
            return Storage::disk('local')->get($cycle->template_path);
        }

        throw new RuntimeException('Template Excel periode ini tidak ditemukan.');
    }

    public function temporaryPath(EvaluationCycle $cycle): string
    {
        return $this->writeTemporaryContents($this->contents($cycle));
    }

    public function temporaryPathForContents(string $contents): string
    {
        return $this->writeTemporaryContents($contents);
    }

    public function load(EvaluationCycle $cycle): Spreadsheet
    {
        $path = $this->temporaryPath($cycle);

        try {
            return IOFactory::load($path);
        } finally {
            if (is_file($path) && ! unlink($path)) {
                report(new RuntimeException('File sementara template Excel gagal dihapus.'));
            }
        }
    }

    private function writeTemporaryContents(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zi-template-');
        if ($path === false) {
            throw new RuntimeException('File sementara template Excel tidak dapat dibuat.');
        }

        if (file_put_contents($path, $contents, LOCK_EX) !== strlen($contents)) {
            if (is_file($path) && ! unlink($path)) {
                report(new RuntimeException('File sementara template Excel gagal dihapus setelah penulisan gagal.'));
            }

            throw new RuntimeException('File sementara template Excel tidak dapat ditulis.');
        }

        return $path;
    }
}
