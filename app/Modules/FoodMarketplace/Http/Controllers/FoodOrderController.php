<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FoodMarketplace\Http\Requests\CancelFoodOrderRequest;
use App\Modules\FoodMarketplace\Http\Requests\PlaceFoodOrderRequest;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Services\FoodMarketplaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FoodOrderController extends Controller
{
    public function store(
        PlaceFoodOrderRequest $request,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $order = $foodMarketplaceService->placeOrder($request->user(), $request->validated());

        return response()->json([
            'message' => 'Food order placed.',
            'data' => $order,
        ], 201);
    }

    public function myOrders(Request $request): JsonResponse
    {
        $orders = FoodOrder::query()
            ->where('student_id', $request->user()->id)
            ->with(['vendor', 'items'])
            ->latest()
            ->paginate(15);

        return response()->json($orders);
    }

    public function show(FoodOrder $foodOrder): JsonResponse
    {
        Gate::authorize('view', $foodOrder);
        $foodOrder->load(['student', 'vendor.university', 'items.foodItem']);

        return response()->json(['data' => $foodOrder]);
    }

    public function cancel(
        CancelFoodOrderRequest $request,
        FoodOrder $foodOrder,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $order = $foodMarketplaceService->cancelOrder($foodOrder, $request->user());

        return response()->json([
            'message' => 'Food order cancelled.',
            'data' => $order,
        ]);
    }
}
