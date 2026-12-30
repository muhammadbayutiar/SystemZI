<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EvaluationCycle extends Model
{
    protected $fillable = ['year', 'name', 'status', 'template_path'];

    public function criteria(): HasMany
    {
        return $this->hasMany(EvaluationCriterion::class)->orderBy('display_order');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EvaluationAssignment::class);
    }

    public function storedTemplate(): HasOne
    {
        return $this->hasOne(EvaluationCycleTemplate::class);
    }
}
