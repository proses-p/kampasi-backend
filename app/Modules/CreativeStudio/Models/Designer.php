<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Designer extends Model
{
    protected $fillable = [
        'user_id',
        'specialty',
        'portfolio_url',
        'bio',
        'is_verified',
        'is_available',
        'rating_avg',
    ];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'is_available' => 'boolean',
            'rating_avg' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<DesignRequest, $this>
     */
    public function assignedRequests(): HasMany
    {
        return $this->hasMany(DesignRequest::class, 'assigned_designer_id');
    }

    /**
     * @return HasMany<DesignQuotation, $this>
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(DesignQuotation::class);
    }

    /**
     * @return HasMany<DesignDeliverable, $this>
     */
    public function deliverables(): HasMany
    {
        return $this->hasMany(DesignDeliverable::class);
    }
}
