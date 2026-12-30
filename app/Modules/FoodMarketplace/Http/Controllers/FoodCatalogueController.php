<?php

declare(strict_types=1);

namespace App\Modules\FoodMarketplace\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FoodMarketplace\Http\Requests\FoodItemIndexRequest;
use App\Modules\FoodMarketplace\Http\Requests\VendorIndexRequest;
use App\Modules\FoodMarketplace\Models\FoodCategory;
use App\Modules\FoodMarketplace\Models\FoodItem;
use App\Modules\FoodMarketplace\Models\Vendor;
use App\Modules\Universities\Models\University;
use Illuminate\Http\JsonResponse;

class FoodCatalogueController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => FoodCategory::query()->orderBy('name')->get(),
        ]);
    }

    public function vendors(VendorIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $vendors = Vendor::query()
            ->where('is_verified', true)
            ->whereHas('university', fn ($query) => $query
                ->where('is_active', true)
                ->where('status', University::STATUS_APPROVED))
            ->with('university')
            ->when(isset($filters['university_id']), fn ($query) => $query->where('university_id', $filters['university_id']))
            ->when(array_key_exists('is_open', $filters), fn ($query) => $query->where('is_open', $filters['is_open']))
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('business_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('location_on_campus', 'like', "%{$search}%");
                });
            })
            ->orderBy('business_name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($vendors);
    }

    public function vendor(Vendor $vendor): JsonResponse
    {
        abort_unless(
            $vendor->is_verified && $vendor->university()
                ->where('is_active', true)
                ->where('status', University::STATUS_APPROVED)
                ->exists(),
            404,
        );
        $vendor->load([
            'university',
            'foodItems' => fn ($query) => $query->where('is_available', true)->with('category')->orderBy('name'),
        ]);

        $data = $vendor->toArray();
        $data['food_items'] = $vendor->foodItems
            ->groupBy('food_category_id')
            ->map(static fn ($items) => [
                'category' => $items->first()->category,
                'items' => $items->values(),
            ])
            ->values();

        return response()->json(['data' => $data]);
    }

    public function items(FoodItemIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $items = FoodItem::query()
            ->where('is_available', true)
            ->whereHas('vendor', fn ($query) => $query
                ->where('is_verified', true)
                ->whereHas('university', fn ($universityQuery) => $universityQuery
                    ->where('is_active', true)
                    ->where('status', University::STATUS_APPROVED)))
            ->with(['category', 'vendor.university'])
            ->when(isset($filters['university_id']), fn ($query) => $query->whereHas(
                'vendor',
                fn ($vendorQuery) => $vendorQuery->where('university_id', $filters['university_id']),
            ))
            ->when(isset($filters['food_category_id']), fn ($query) => $query->where(
                'food_category_id',
                $filters['food_category_id'],
            ))
            ->when(isset($filters['vendor_id']), fn ($query) => $query->where('vendor_id', $filters['vendor_id']))
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json($items);
    }
}
