<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentProfile extends Model
{
    protected $appends = [
        'current_year_of_study',
    ];

    protected $fillable = [
        'user_id',
        'university_id',
        'programme_id',
        'registration_number',
        'year_of_study',
        'intake_academic_start_year',
        'is_premium',
        'premium_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'year_of_study' => 'integer',
            'intake_academic_start_year' => 'integer',
            'is_premium' => 'boolean',
            'premium_expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (StudentProfile $profile): void {
            if (! $profile->exists || $profile->isDirty('year_of_study')) {
                $currentAcademicStartYear = self::currentAcademicStartYear();
                $yearOfStudy = (int) ($profile->year_of_study ?? 1);
                $profile->intake_academic_start_year = $currentAcademicStartYear - ($yearOfStudy - 1);
            }
        });
    }

    public function getCurrentYearOfStudyAttribute(): int
    {
        $currentAcademicStartYear = self::currentAcademicStartYear();
        $intakeAcademicStartYear = $this->intake_academic_start_year ?? $currentAcademicStartYear;
        $elapsedYears = $currentAcademicStartYear - $intakeAcademicStartYear + 1;
        $programmeDuration = max(1, (int) ($this->programme?->duration_years ?? 4));

        return min(max(1, $elapsedYears), $programmeDuration);
    }

    private static function currentAcademicStartYear(): int
    {
        $now = now();

        return $now->month >= 10 ? $now->year : $now->year - 1;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<University, $this>
     */
    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }
}
