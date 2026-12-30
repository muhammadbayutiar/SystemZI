<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evaluation extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_UNIT_SUBMITTED = 'unit_submitted';

    public const STATUS_REVISION_REQUIRED = 'revision_required';

    public const STATUS_FINAL = 'final';

    protected $fillable = [
        'evaluation_cycle_id',
        'organization_unit_id',
        'evaluator_user_id',
        'status',
        'revision_note',
        'unit_summary',
        'tpp_summary',
        'unit_submitted_at',
        'tpp_started_at',
        'tpp_submitted_at',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_submitted_at' => 'datetime',
            'tpp_started_at' => 'datetime',
            'tpp_submitted_at' => 'datetime',
            'finalized_at' => 'datetime',
            'unit_summary' => 'array',
            'tpp_summary' => 'array',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(EvaluationCycle::class, 'evaluation_cycle_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class, 'organization_unit_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_user_id');
    }

    public function getWorksheetTitleAttribute(): string
    {
        return 'LEMBAR KERJA EVALUASI ZONA INTEGRITAS '.mb_strtoupper($this->unit->name);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(EvaluationResponse::class);
    }

    public function scopeAssignedOrStarted(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereExists(function ($assignmentQuery): void {
                $assignmentQuery->selectRaw('1')
                    ->from('evaluation_assignments as assignments')
                    ->whereColumn('assignments.evaluation_cycle_id', 'evaluations.evaluation_cycle_id')
                    ->whereColumn('assignments.organization_unit_id', 'evaluations.organization_unit_id');
            })
                ->orWhere('evaluations.status', '!=', self::STATUS_DRAFT)
                ->orWhereNotNull('evaluations.revision_note')
                ->orWhereNotNull('evaluations.unit_summary')
                ->orWhereNotNull('evaluations.tpp_summary')
                ->orWhereNotNull('evaluations.unit_submitted_at')
                ->orWhereNotNull('evaluations.tpp_started_at')
                ->orWhereNotNull('evaluations.tpp_submitted_at')
                ->orWhereNotNull('evaluations.finalized_at')
                ->orWhereHas('responses')
                ->orWhereExists(function ($historyQuery): void {
                    $historyQuery->selectRaw('1')
                        ->from('evaluation_response_changes as response_changes')
                        ->whereColumn('response_changes.evaluation_id', 'evaluations.id');
                });
        });
    }

    public function scopeAssignedToEvaluator(Builder $query, int $evaluatorId): Builder
    {
        return $query->whereExists(function ($assignmentQuery) use ($evaluatorId): void {
            $assignmentQuery->selectRaw('1')
                ->from('evaluation_assignments as assignments')
                ->whereColumn('assignments.evaluation_cycle_id', 'evaluations.evaluation_cycle_id')
                ->whereColumn('assignments.organization_unit_id', 'evaluations.organization_unit_id')
                ->where('assignments.evaluator_user_id', $evaluatorId);
        });
    }
}
