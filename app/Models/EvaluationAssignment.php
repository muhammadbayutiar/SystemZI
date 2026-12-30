<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvaluationAssignment extends Model
{
    protected $fillable = [
        'evaluation_cycle_id',
        'organization_unit_id',
        'evaluator_user_id',
        'unit_deadline_at',
        'tpp_deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_deadline_at' => 'datetime',
            'tpp_deadline_at' => 'datetime',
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
}
