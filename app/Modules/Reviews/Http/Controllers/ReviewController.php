<?php

declare(strict_types=1);

namespace App\Modules\Reviews\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reviews\Http\Requests\SubmitReviewRequest;
use App\Modules\Reviews\Models\Review;
use App\Modules\Reviews\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function store(SubmitReviewRequest $request, ReviewService $reviewService): JsonResponse
    {
        $review = $reviewService->create($request->user(), $request->validated());

        return response()->json([
            'message' => 'Review submitted.',
            'data' => $review,
        ], 201);
    }

    public function providerReviews(Request $request, int $userId): JsonResponse
    {
        $reviews = Review::query()
            ->where('reviewee_user_id', $userId)
            ->where('is_visible', true)
            ->with(['student:id,name'])
            ->latest()
            ->paginate(20);

        return response()->json($reviews);
    }
}
