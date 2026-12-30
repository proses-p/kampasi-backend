<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignQuotation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'design_request_id',
        'designer_id',
        'amount',
        'estimated_days',
        'notes',
        'status',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'estimated_days' => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DesignRequest, $this>
     */
    public function designRequest(): BelongsTo
    {
        return $this->belongsTo(DesignRequest::class);
    }

    /**
     * @return BelongsTo<Designer, $this>
     */
    public function designer(): BelongsTo
    {
        return $this->belongsTo(Designer::class);
    }
}
