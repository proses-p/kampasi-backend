<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FoodCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
    ];

    /**
     * @return HasMany<FoodItem, $this>
     */
    public function foodItems(): HasMany
    {
        return $this->hasMany(FoodItem::class);
    }
}
