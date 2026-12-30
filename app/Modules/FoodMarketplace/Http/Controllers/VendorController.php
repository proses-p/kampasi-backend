<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FoodMarketplace\Http\Requests\FoodOrderStatusRequest;
use App\Modules\FoodMarketplace\Http\Requests\StoreFoodItemRequest;
use App\Modules\FoodMarketplace\Http\Requests\UpdateFoodItemRequest;
use App\Modules\FoodMarketplace\Http\Requests\VendorOrderIndexRequest;
use App\Modules\FoodMarketplace\Models\FoodItem;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Services\FoodMarketplaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VendorController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->with('university')->firstOrFail();

        return response()->json(['data' => $vendor]);
    }

    public function toggleOpen(Request $request, FoodMarketplaceService $foodMarketplaceService): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $vendor = $foodMarketplaceService->toggleVendorOpen($vendor);

        return response()->json([
            'message' => $vendor->is_open ? 'Store is now open.' : 'Store is now closed.',
            'data' => $vendor,
        ]);
    }

    public function items(Request $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $items = $vendor->foodItems()->with('category')->orderBy('name')->paginate(15);

        return response()->json($items);
    }

    public function storeItem(
        StoreFoodItemRequest $request,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $foodItem = $foodMarketplaceService->createFoodItem($vendor, $request->validated());

        return response()->json([
            'message' => 'Food item created.',
            'data' => $foodItem,
        ], 201);
    }

    public function updateItem(
        UpdateFoodItemRequest $request,
        FoodItem $foodItem,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $foodItem = $foodMarketplaceService->updateFoodItem($foodItem, $request->validated());

        return response()->json([
            'message' => 'Food item updated.',
            'data' => $foodItem,
        ]);
    }

    public function deleteItem(FoodItem $foodItem, FoodMarketplaceService $foodMarketplaceService): JsonResponse
    {
        Gate::authorize('delete', $foodItem);
        $foodMarketplaceService->deleteFoodItem($foodItem);

        return response()->json(['message' => 'Food item deleted.']);
    }

    public function orders(VendorOrderIndexRequest $request): JsonResponse
    {
        $vendor = $request->user()->vendorProfile()->firstOrFail();
        $filters = $request->validated();
        $orders = $vendor->foodOrders()
            ->with(['student', 'items'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest()
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($orders);
    }

    public function updateOrderStatus(
        FoodOrderStatusRequest $request,
        FoodOrder $foodOrder,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $status = $request->string('status')->toString();
        Gate::authorize('transitionStatus', [$foodOrder, $status]);
        $order = $foodMarketplaceService->transitionOrderStatus(
            $foodOrder,
            $request->user(),
            $status,
            $request->input('rejection_reason'),
        );

        return response()->json([
            'message' => 'Order status updated.',
            'data' => $order,
        ]);
    }
}
