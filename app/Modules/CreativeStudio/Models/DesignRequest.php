<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Models;

use App\Models\User;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DesignRequest extends Model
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
        'assigned_designer_id',
        'title',
        'design_brief',
        'deadline',
        'status',
        'agreed_price',
        'revisions_used',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'datetime',
            'agreed_price' => 'decimal:2',
            'revisions_used' => 'integer',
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
     * @return BelongsTo<DesignService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(DesignService::class, 'service_id');
    }

    /**
     * @return BelongsTo<Designer, $this>
     */
    public function assignedDesigner(): BelongsTo
    {
        return $this->belongsTo(Designer::class, 'assigned_designer_id');
    }

    /**
     * @return HasMany<DesignAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(DesignAttachment::class);
    }

    /**
     * @return HasMany<DesignQuotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(DesignQuotation::class);
    }

    /**
     * @return HasOne<DesignQuotation, $this>
     */
    public function latestQuotation(): HasOne
    {
        return $this->hasOne(DesignQuotation::class)->latestOfMany();
    }

    /**
     * @return HasMany<DesignDeliverable, $this>
     */
    public function deliverables(): HasMany
    {
        return $this->hasMany(DesignDeliverable::class);
    }

    /**
     * @return HasMany<DesignRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(DesignRevision::class);
    }
}
