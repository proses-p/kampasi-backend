<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DesignService extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'starting_price',
        'max_revisions',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starting_price' => 'decimal:2',
            'max_revisions' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<DesignRequest, $this>
     */
    public function designRequests(): HasMany
    {
        return $this->hasMany(DesignRequest::class, 'service_id');
    }
}
