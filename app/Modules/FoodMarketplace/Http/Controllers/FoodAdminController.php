<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\FoodMarketplace\Http\Requests\AdminFoodMarketplaceRequest;
use App\Modules\FoodMarketplace\Http\Requests\RegisterVendorRequest;
use App\Modules\FoodMarketplace\Http\Requests\RejectVendorRequest;
use App\Modules\FoodMarketplace\Http\Requests\SubmitVendorRequest;
use App\Modules\FoodMarketplace\Models\FoodOrder;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\FoodMarketplace\Services\FoodMarketplaceService;
use Illuminate\Http\JsonResponse;

class FoodAdminController extends Controller
{
    public function vendors(AdminFoodMarketplaceRequest $request): JsonResponse
    {
        return response()->json(
            Vendor::query()->with(['user', 'university'])->latest()->paginate(15),
        );
    }

    public function registerVendor(
        RegisterVendorRequest $request,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $vendor = $foodMarketplaceService->registerVendor($request->user(), $request->validated());

        return response()->json([
            'message' => 'Vendor registered and verified.',
            'data' => $vendor,
        ], 201);
    }

    public function submitVendor(
        SubmitVendorRequest $request,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $attributes = $request->validated();
        if (! isset($attributes['user_id'])) {
            $attributes['user_id'] = User::query()
                ->where('email', $attributes['owner_email'])
                ->firstOrFail()
                ->id;
        }
        unset($attributes['owner_email']);

        $vendor = $foodMarketplaceService->registerVendor($request->user(), $attributes);

        return response()->json([
            'message' => $request->user()->hasRole('admin')
                ? 'Vendor registered and verified.'
                : 'Vendor submitted for administrator verification.',
            'data' => $vendor,
        ], 201);
    }

    public function verifyVendor(
        AdminFoodMarketplaceRequest $request,
        Vendor $vendor,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $vendor = $foodMarketplaceService->verifyVendor($vendor);

        return response()->json([
            'message' => 'Vendor verified.',
            'data' => $vendor,
        ]);
    }

    public function rejectVendor(
        RejectVendorRequest $request,
        Vendor $vendor,
        FoodMarketplaceService $foodMarketplaceService,
    ): JsonResponse {
        $vendor = $foodMarketplaceService->rejectVendor($vendor, $request->validated('rejection_reason'));

        return response()->json([
            'message' => 'Vendor submission rejected.',
            'data' => $vendor,
        ]);
    }

    public function orders(AdminFoodMarketplaceRequest $request): JsonResponse
    {
        $orders = FoodOrder::query()
            ->with(['student', 'vendor', 'university', 'items'])
            ->latest()
            ->paginate(20);

        return response()->json($orders);
    }
}
