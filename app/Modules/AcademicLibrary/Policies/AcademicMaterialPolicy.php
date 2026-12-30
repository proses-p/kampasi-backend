<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Policies;

use App\Models\User;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\Payments\Models\PlatformSetting;

class AcademicMaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function view(User $user, AcademicMaterial $material): bool
    {
        return $this->canAccess($user, $material);
    }

    public function download(User $user, AcademicMaterial $material): bool
    {
        return $this->canAccess($user, $material);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin') || $user->hasRole('contributor');
    }

    public function approve(User $user, AcademicMaterial $material): bool
    {
        return $user->hasRole('admin');
    }

    public function reject(User $user, AcademicMaterial $material): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, AcademicMaterial $material): bool
    {
        return $user->hasRole('admin');
    }

    private function canAccess(User $user, AcademicMaterial $material): bool
    {
        if ($material->status !== AcademicMaterial::STATUS_APPROVED) {
            return false;
        }

        if (! $material->is_premium) {
            return true;
        }

        if (PlatformSetting::freeLaunchModeEnabled()) {
            return true;
        }

        if ($user->hasRole('admin') || $user->hasRole('contributor')) {
            return true;
        }

        $profile = $user->studentProfile;

        return $profile !== null
            && $profile->is_premium
            && ($profile->premium_expires_at === null || $profile->premium_expires_at->isFuture());
    }
}
