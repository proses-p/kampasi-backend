<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Models;

use App\Models\User;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceRequest extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_QUOTED = 'quoted';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_REVISION_REQUESTED = 'revision_requested';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'reference_code',
        'student_id',
        'university_id',
        'service_id',
        'assigned_expert_id',
        'title',
        'instructions',
        'deadline',
        'status',
        'agreed_price',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'datetime',
            'agreed_price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * @return BelongsTo<University, $this>
     */
    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    /**
     * @return BelongsTo<AcademicService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(AcademicService::class, 'service_id');
    }

    /**
     * @return BelongsTo<Expert, $this>
     */
    public function assignedExpert(): BelongsTo
    {
        return $this->belongsTo(Expert::class, 'assigned_expert_id');
    }

    /**
     * @return HasMany<RequestAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class);
    }

    /**
     * @return HasMany<Quotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    /**
     * @return HasOne<Quotation, $this>
     */
    public function latestQuotation(): HasOne
    {
        return $this->hasOne(Quotation::class)->latestOfMany();
    }

    /**
     * @return HasMany<ServiceDeliverable, $this>
     */
    public function deliverables(): HasMany
    {
        return $this->hasMany(ServiceDeliverable::class);
    }

    /**
     * @return HasMany<ServiceRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(ServiceRevision::class);
    }
}
