<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationResponse extends Model
{
    protected $fillable = [
        'evaluation_id',
        'evaluation_criterion_id',
        'unit_answer',
        'unit_score',
        'unit_explanation',
        'unit_evidence',
        'tpp_answer',
        'tpp_score',
        'tpp_note',
    ];

    protected function casts(): array
    {
        return [
            'unit_score' => 'decimal:6',
            'tpp_score' => 'decimal:6',
        ];
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(EvaluationResponseChange::class);
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriterion::class, 'evaluation_criterion_id');
    }
}
