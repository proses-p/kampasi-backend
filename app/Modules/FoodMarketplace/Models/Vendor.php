<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Models;

use App\Models\User;
use App\Modules\Universities\Models\University;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    protected $fillable = [
        'user_id',
        'submitted_by',
        'university_id',
        'business_name',
        'slug',
        'description',
        'location_on_campus',
        'contact_phone',
        'opening_time',
        'closing_time',
        'is_open',
        'is_verified',
        'rejection_reason',
        'supports_delivery',
        'delivery_fee',
        'rating_avg',
    ];

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'is_verified' => 'boolean',
            'supports_delivery' => 'boolean',
            'delivery_fee' => 'decimal:2',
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
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<University, $this>
     */
    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    /**
     * @return HasMany<FoodItem, $this>
     */
    public function foodItems(): HasMany
    {
        return $this->hasMany(FoodItem::class);
    }

    /**
     * @return HasMany<FoodOrder, $this>
     */
    public function foodOrders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }
}
