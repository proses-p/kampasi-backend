<?php

declare(strict_types=1);

namespace App\Models;

use App\Modules\AcademicAssistance\Models\Expert;
use App\Modules\AcademicAssistance\Models\RequestAttachment;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\AcademicLibrary\Models\MaterialDownload;
use App\Modules\AcademicLibrary\Models\MaterialFavorite;
use App\Modules\CreativeStudio\Models\DesignAttachment;
use App\Modules\CreativeStudio\Models\Designer;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\StudentProfile;
use App\Modules\Notifications\Models\AuditLog;
use App\Modules\Notifications\Models\PlatformNotification;
use App\Modules\Payments\Models\Payment;
use App\Modules\Reviews\Models\Review;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withTimestamps();
    }

    public function hasRole(string $roleName): bool
    {
        return $this->roles()->where('name', $roleName)->exists();
    }

    /**
     * @return HasOne<StudentProfile, $this>
     */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /**
     * @return HasMany<AcademicMaterial, $this>
     */
    public function uploadedAcademicMaterials(): HasMany
    {
        return $this->hasMany(AcademicMaterial::class, 'uploaded_by');
    }

    /**
     * @return HasMany<AcademicMaterial, $this>
     */
    public function approvedAcademicMaterials(): HasMany
    {
        return $this->hasMany(AcademicMaterial::class, 'approved_by');
    }

    /**
     * @return HasMany<MaterialDownload, $this>
     */
    public function materialDownloads(): HasMany
    {
        return $this->hasMany(MaterialDownload::class);
    }

    /**
     * @return HasMany<MaterialFavorite, $this>
     */
    public function materialFavorites(): HasMany
    {
        return $this->hasMany(MaterialFavorite::class);
    }

    /**
     * @return HasOne<Expert, $this>
     */
    public function expertProfile(): HasOne
    {
        return $this->hasOne(Expert::class);
    }

    /**
     * @return HasMany<ServiceRequest, $this>
     */
    public function assistanceRequests(): HasMany
    {
        return $this->hasMany(ServiceRequest::class, 'student_id');
    }

    /**
     * @return HasMany<RequestAttachment, $this>
     */
    public function assistanceAttachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class, 'uploaded_by');
    }

    /**
     * @return HasOne<Designer, $this>
     */
    public function designerProfile(): HasOne
    {
        return $this->hasOne(Designer::class);
    }

    /**
     * @return HasMany<DesignRequest, $this>
     */
    public function designRequests(): HasMany
    {
        return $this->hasMany(DesignRequest::class, 'student_id');
    }

    /**
     * @return HasMany<DesignAttachment, $this>
     */
    public function designAttachments(): HasMany
    {
        return $this->hasMany(DesignAttachment::class, 'uploaded_by');
    }

    /**
     * @return HasOne<Vendor, $this>
     */
    public function vendorProfile(): HasOne
    {
        return $this->hasOne(Vendor::class);
    }

    /**
     * @return HasMany<FoodOrder, $this>
     */
    public function foodOrders(): HasMany
    {
        return $this->hasMany(FoodOrder::class, 'student_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviewsWritten(): HasMany
    {
        return $this->hasMany(Review::class, 'student_id');
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_user_id');
    }

    /**
     * @return HasMany<PlatformNotification, $this>
     */
    public function platformNotifications(): HasMany
    {
        return $this->hasMany(PlatformNotification::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
