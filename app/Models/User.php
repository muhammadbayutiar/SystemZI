<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const ROLE_ADMIN = 'admin_system';

    public const ROLE_UNIT_ADMIN = 'unit_admin';

    public const ROLE_TPP = 'tpp';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'organization_unit_id',
        'evaluator_group_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function belongsToUnit(int $unitId): bool
    {
        return $this->role === self::ROLE_UNIT_ADMIN
            && (int) $this->organization_unit_id === $unitId;
    }

    public function isEvaluatorFor(Evaluation $evaluation): bool
    {
        return $this->role === self::ROLE_TPP
            && EvaluationAssignment::query()
                ->where('evaluation_cycle_id', $evaluation->evaluation_cycle_id)
                ->where('organization_unit_id', $evaluation->organization_unit_id)
                ->where('evaluator_user_id', $this->id)
                ->exists();
    }

    public function evaluatorGroup(): BelongsTo
    {
        return $this->belongsTo(EvaluatorGroup::class);
    }

    public function assignedEvaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'evaluator_user_id');
    }

    public function evaluationAssignments(): HasMany
    {
        return $this->hasMany(EvaluationAssignment::class, 'evaluator_user_id');
    }

    public function profilePhotoRecord(): HasOne
    {
        return $this->hasOne(UserProfilePhoto::class);
    }

    public function getHasProfilePhotoAttribute(): bool
    {
        if (array_key_exists('profile_photo_record_exists', $this->attributes)) {
            return (bool) $this->attributes['profile_photo_record_exists'] || $this->profile_photo_path !== null;
        }

        if ($this->relationLoaded('profilePhotoRecord')) {
            return $this->profilePhotoRecord !== null || $this->profile_photo_path !== null;
        }

        return $this->profile_photo_path !== null || $this->profilePhotoRecord()->exists();
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }
}
