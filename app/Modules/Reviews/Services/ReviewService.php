<?php

declare(strict_types=1);

namespace App\Modules\Reviews\Services;

use App\Models\User;
use App\Modules\AcademicAssistance\Models\Expert;
use App\Modules\AcademicAssistance\Models\ServiceRequest;
use App\Modules\CreativeStudio\Models\Designer;
use App\Modules\CreativeStudio\Models\DesignRequest;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Reviews\Models\Review;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    /**
     * @param  array{reviewable_type: string, reviewable_id: int|string, rating: int|string, comment?: string|null}  $attributes
     */
    public function create(User $student, array $attributes): Review
    {
        $type = $this->normalizeType($attributes['reviewable_type']);
        $reviewableClass = $this->classForType($type);

        return DB::transaction(function () use ($student, $attributes, $type, $reviewableClass): Review {
            $reviewable = $reviewableClass::query()
                ->lockForUpdate()
                ->with($this->providerRelation($type))
                ->findOrFail($attributes['reviewable_id']);

            abort_unless((int) $reviewable->student_id === $student->id, 403);
            abort_unless($reviewable->status === $this->completedStatus($type), 409, 'Only completed work can be reviewed.');

            $provider = $this->providerFor($reviewable);
            abort_unless($provider !== null, 409, 'This completed item has no assigned provider to review.');

            abort_if(
                Review::query()
                    ->where('student_id', $student->id)
                    ->where('reviewable_type', $reviewableClass)
                    ->where('reviewable_id', $reviewable->id)
                    ->exists(),
                409,
                'You have already reviewed this completed item.',
            );

            $review = Review::query()->create([
                'student_id' => $student->id,
                'reviewee_user_id' => $provider['user_id'],
                'reviewable_type' => $reviewableClass,
                'reviewable_id' => $reviewable->id,
                'rating' => $attributes['rating'],
                'comment' => $attributes['comment'] ?? null,
                'is_visible' => true,
            ]);

            $lockedProfile = $provider['profile']->newQuery()
                ->lockForUpdate()
                ->findOrFail($provider['profile']->getKey());
            $average = Review::query()
                ->where('reviewee_user_id', $provider['user_id'])
                ->where('reviewable_type', $reviewableClass)
                ->where('is_visible', true)
                ->avg('rating');
            $lockedProfile->update(['rating_avg' => number_format((float) $average, 2, '.', '')]);

            return $review->load(['student:id,name', 'reviewee:id,name', 'reviewable']);
        });
    }

    /**
     * @return array{user_id: int, profile: Expert|Designer|Vendor}|null
     */
    private function providerFor(Model $reviewable): ?array
    {
        if ($reviewable instanceof ServiceRequest) {
            $expert = $reviewable->assignedExpert;

            return $expert === null ? null : [
                'user_id' => (int) $expert->user_id,
                'profile' => $expert,
            ];
        }

        if ($reviewable instanceof DesignRequest) {
            $designer = $reviewable->assignedDesigner;

            return $designer === null ? null : [
                'user_id' => (int) $designer->user_id,
                'profile' => $designer,
            ];
        }

        if ($reviewable instanceof FoodOrder) {
            $vendor = $reviewable->vendor;

            return $vendor === null ? null : [
                'user_id' => (int) $vendor->user_id,
                'profile' => $vendor,
            ];
        }

        return null;
    }

    private function normalizeType(string $type): string
    {
        return match ($type) {
            'ServiceRequest', 'service_request' => ServiceRequest::class,
            'DesignRequest', 'design_request' => DesignRequest::class,
            'FoodOrder', 'food_order' => FoodOrder::class,
        };
    }

    /**
     * @return class-string<Model>
     */
    private function classForType(string $type): string
    {
        return match ($type) {
            ServiceRequest::class => ServiceRequest::class,
            DesignRequest::class => DesignRequest::class,
            FoodOrder::class => FoodOrder::class,
        };
    }

    private function providerRelation(string $type): string
    {
        return match ($type) {
            ServiceRequest::class => 'assignedExpert',
            DesignRequest::class => 'assignedDesigner',
            FoodOrder::class => 'vendor',
        };
    }

    private function completedStatus(string $type): string
    {
        return match ($type) {
            ServiceRequest::class => ServiceRequest::STATUS_COMPLETED,
            DesignRequest::class => DesignRequest::STATUS_COMPLETED,
            FoodOrder::class => FoodOrder::STATUS_COMPLETED,
        };
    }
}
