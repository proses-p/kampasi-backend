<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialFavorite extends Model
{
    protected $fillable = [
        'material_id',
        'user_id',
    ];

    /**
     * @return BelongsTo<AcademicMaterial, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(AcademicMaterial::class, 'material_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
