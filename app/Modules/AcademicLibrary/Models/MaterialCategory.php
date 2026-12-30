<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    /**
     * @return HasMany<AcademicMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(AcademicMaterial::class, 'category_id');
    }
}
