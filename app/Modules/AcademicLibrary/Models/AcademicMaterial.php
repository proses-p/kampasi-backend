<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Models;

use App\Models\User;
use App\Modules\Universities\Models\Course;
use App\Modules\Universities\Models\Programme;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicMaterial extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /**
     * @var list<string>
     */
    protected $hidden = [
        'file_path',
    ];

    protected $fillable = [
        'university_id',
        'programme_id',
        'course_id',
        'category_id',
        'uploaded_by',
        'title',
        'description',
        'academic_year',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'is_premium',
        'status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'downloads_count',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_premium' => 'boolean',
            'approved_at' => 'datetime',
            'downloads_count' => 'integer',
        ];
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

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<MaterialCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MaterialCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<MaterialDownload, $this>
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(MaterialDownload::class, 'material_id');
    }

    /**
     * @return HasMany<MaterialFavorite, $this>
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(MaterialFavorite::class, 'material_id');
    }
}
