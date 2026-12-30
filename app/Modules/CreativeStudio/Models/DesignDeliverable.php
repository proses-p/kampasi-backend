<?php

declare(strict_types=1);

namespace App\Modules\CreativeStudio\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignDeliverable extends Model
{
    protected $hidden = [
        'file_path',
    ];

    protected $fillable = [
        'design_request_id',
        'designer_id',
        'file_name',
        'file_path',
        'file_size',
        'notes',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'version' => 'integer',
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
