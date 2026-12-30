<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationCriterion extends Model
{
    protected $fillable = [
        'evaluation_cycle_id',
        'parent_id',
        'sheet_name',
        'source_row',
        'criterion_code',
        'label',
        'guideline',
        'answer_definition',
        'weight',
        'answer_type',
        'answer_min',
        'answer_max',
        'answer_options',
        'unit_answer_is_formula',
        'tpp_answer_is_formula',
        'is_scored',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'decimal:6',
            'answer_min' => 'decimal:6',
            'answer_max' => 'decimal:6',
            'answer_options' => 'array',
            'unit_answer_is_formula' => 'boolean',
            'tpp_answer_is_formula' => 'boolean',
            'is_scored' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('display_order');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(EvaluationCycle::class, 'evaluation_cycle_id');
    }
}
