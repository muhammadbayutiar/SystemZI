<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\EvaluationAssignment;
use App\Models\User;
use App\Notifications\EvaluationDeadlineNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class EvaluationDeadlineManager
{
    public const UNIT_SUBMITTED = 'unit_submitted';

    public const FINALIZED = 'finalized';

    public function processExpired(): int
    {
        $now = now();
        $assignmentIds = EvaluationAssignment::query()
            ->where(function ($query) use ($now): void {
                $query->where('unit_deadline_at', '<=', $now)
                    ->orWhere('tpp_deadline_at', '<=', $now);
            })
            ->orderBy('id')
            ->pluck('id');

        $processed = 0;
        foreach ($assignmentIds as $assignmentId) {
            if ($this->processAssignment((int) $assignmentId) !== null) {
                $processed++;
            }
        }

        return $processed;
    }

    public function processForEvaluation(Evaluation $evaluation): ?string
    {
        $assignmentId = EvaluationAssignment::query()
            ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
            ->where('organization_unit_id', $evaluation->organization_unit_id)
            ->value('id');

        return $assignmentId === null
            ? null
            : $this->processAssignment((int) $assignmentId);
    }

    private function processAssignment(int $assignmentId): ?string
    {
        $action = DB::transaction(function () use ($assignmentId): ?string {
            $assignment = EvaluationAssignment::query()
                ->lockForUpdate()
                ->find($assignmentId);
            if ($assignment === null) {
                return null;
            }

            $evaluation = Evaluation::query()
                ->where('evaluation_cycle_id', $assignment->evaluation_cycle_id)
                ->where('organization_unit_id', $assignment->organization_unit_id)
                ->lockForUpdate()
                ->first();
            if ($evaluation === null) {
                return null;
            }

            $now = now();
            if (
                $assignment->unit_deadline_at !== null
                && $assignment->unit_deadline_at->lte($now)
                && in_array($evaluation->status, [
                    Evaluation::STATUS_DRAFT,
                    Evaluation::STATUS_REVISION_REQUIRED,
                ], true)
            ) {
                $evaluation->update([
                    'status' => Evaluation::STATUS_UNIT_SUBMITTED,
                    'unit_submitted_at' => $now,
                    'revision_note' => null,
                ]);

                return self::UNIT_SUBMITTED;
            }

            if (
                $assignment->tpp_deadline_at !== null
                && $assignment->tpp_deadline_at->lte($now)
                && $evaluation->status === Evaluation::STATUS_UNIT_SUBMITTED
            ) {
                $evaluation->update([
                    'status' => Evaluation::STATUS_FINAL,
                    'tpp_submitted_at' => $now,
                    'finalized_at' => $now,
                    'revision_note' => null,
                ]);

                return self::FINALIZED;
            }

            return null;
        });

        if ($action !== null) {
            $this->notifyStakeholders($assignmentId, $action);
        }

        return $action;
    }

    private function notifyStakeholders(int $assignmentId, string $action): void
    {
        $assignment = EvaluationAssignment::query()
            ->with(['evaluator', 'unit', 'cycle'])
            ->find($assignmentId);
        if ($assignment === null) {
            return;
        }

        $evaluation = Evaluation::query()
            ->where('evaluation_cycle_id', $assignment->evaluation_cycle_id)
            ->where('organization_unit_id', $assignment->organization_unit_id)
            ->first();
        if ($evaluation === null) {
            return;
        }

        $period = $assignment->cycle->name.' '.$assignment->cycle->year;
        if ($action === self::UNIT_SUBMITTED) {
            $recipients = collect([$assignment->evaluator])->filter();
            $message = 'Batas pengerjaan Unit Kerja untuk '.$assignment->unit->name.' pada periode '.$period.' telah habis. Isian tersimpan sudah dikirim untuk penilaian TPP.';
        } else {
            $unitAdmins = User::query()
                ->where('role', User::ROLE_UNIT_ADMIN)
                ->where('organization_unit_id', $assignment->organization_unit_id)
                ->get();
            $recipients = collect([$assignment->evaluator])->filter()->concat($unitAdmins);
            $message = 'Batas pengerjaan TPP untuk '.$assignment->unit->name.' pada periode '.$period.' telah habis. Isian tersimpan telah difinalisasi.';
        }

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients->unique('id'), new EvaluationDeadlineNotification($message));
        }
    }
}
