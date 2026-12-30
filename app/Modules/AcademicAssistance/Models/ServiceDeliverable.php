<?php

declare(strict_types=1);

namespace App\Modules\AcademicAssistance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceDeliverable extends Model
{
    protected $hidden = [
        'file_path',
    ];

    protected $fillable = [
        'service_request_id',
        'expert_id',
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
     * @return BelongsTo<ServiceRequest, $this>
     */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /**
     * @return BelongsTo<Expert, $this>
     */
    public function expert(): BelongsTo
    {
        return $this->belongsTo(Expert::class);
    }
}
