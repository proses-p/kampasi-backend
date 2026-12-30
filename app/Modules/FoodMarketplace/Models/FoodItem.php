<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FoodItem extends Model
{
    protected $fillable = [
        'vendor_id',
        'food_category_id',
        'name',
        'description',
        'price',
        'preparation_minutes',
        'image_path',
        'is_available',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'preparation_minutes' => 'integer',
            'is_available' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<FoodCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FoodCategory::class, 'food_category_id');
    }

    /**
     * @return HasMany<FoodOrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(FoodOrderItem::class);
    }
}
