<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\VehicleType;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Service categories, services, packages, vehicle types and vehicle-based pricing. */
class CatalogController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    // ---------- Vehicle types ----------
    public function vehicleTypes(): JsonResponse
    {
        return response()->json(['data' => VehicleType::orderBy('sort_order')->get()]);
    }

    public function saveVehicleType(Request $request, ?VehicleType $vehicleType = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'price_multiplier' => ['required', 'numeric', 'between:0.1,10'],
            'sort_order' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
        $vehicleType ??= new VehicleType;
        $vehicleType->fill($data + ['slug' => $vehicleType->slug ?? $this->slug(VehicleType::class, $data['name'])])->save();
        $this->audit->changes('vehicle_type.saved', $vehicleType);

        return response()->json(['data' => $vehicleType], $vehicleType->wasRecentlyCreated ? 201 : 200);
    }

    // ---------- Categories ----------
    public function categories(): JsonResponse
    {
        return response()->json(['data' => ServiceCategory::with('image')->withCount('services')->orderBy('sort_order')->get()]);
    }

    public function saveCategory(Request $request, ?ServiceCategory $category = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'icon' => ['nullable', 'string', 'max:60'],
            'image_id' => ['nullable', Rule::exists('media', 'id')->where('visibility', 'public')],
            'sort_order' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
        $category ??= new ServiceCategory;
        $category->fill($data + ['slug' => $category->slug ?? $this->slug(ServiceCategory::class, $data['name'])])->save();
        $this->audit->changes('category.saved', $category);

        return response()->json(['data' => $category->load('image')], $category->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteCategory(ServiceCategory $category): JsonResponse
    {
        if ($category->services()->exists()) {
            throw new BusinessRuleException('Move or delete the services in this category first.');
        }
        $category->delete();
        $this->audit->log('category.deleted', $category);

        return response()->json(['message' => 'Category deleted.']);
    }

    // ---------- Services ----------
    public function services(Request $request): JsonResponse
    {
        return response()->json(['data' => Service::with(['category:id,name', 'image', 'prices'])
            ->when($request->category_id, fn ($q, $c) => $q->where('service_category_id', $c))
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->orderBy('service_category_id')->orderBy('sort_order')->get()]);
    }

    public function saveService(Request $request, ?Service $service = null): JsonResponse
    {
        $data = $request->validate([
            'service_category_id' => ['required', 'exists:service_categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'features' => ['array', 'max:20'], 'features.*' => ['string', 'max:150'],
            'duration_minutes' => ['required', 'integer', 'between:10,720'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'tax_rate' => ['required', 'numeric', 'between:0,40'],
            'image_id' => ['nullable', Rule::exists('media', 'id')->where('visibility', 'public')],
            'is_featured' => ['boolean'], 'is_active' => ['boolean'], 'sort_order' => ['integer', 'min:0'],
            'prices' => ['array'],
            'prices.*.vehicle_type_id' => ['required', 'distinct', 'exists:vehicle_types,id'],
            'prices.*.price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'prices.*.duration_minutes' => ['nullable', 'integer', 'between:10,720'],
        ]);

        $service ??= new Service;
        DB::transaction(function () use ($service, $data) {
            $service->fill(collect($data)->except('prices')->all() + ['slug' => $service->slug ?? $this->slug(Service::class, $data['name'])])->save();
            if (array_key_exists('prices', $data)) {
                $service->prices()->whereNotIn('vehicle_type_id', array_column($data['prices'], 'vehicle_type_id'))->delete();
                foreach ($data['prices'] as $p) {
                    $service->prices()->updateOrCreate(['vehicle_type_id' => $p['vehicle_type_id']], ['price' => $p['price'], 'duration_minutes' => $p['duration_minutes'] ?? null]);
                }
            }
        });
        $this->audit->changes('service.saved', $service);

        return response()->json(['data' => $service->load(['category:id,name', 'image', 'prices'])], $service->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteService(Service $service): JsonResponse
    {
        $service->update(['is_active' => false]);
        $service->delete();
        $this->audit->log('service.deleted', $service);

        return response()->json(['message' => 'Service archived.']);
    }

    // ---------- Packages ----------
    public function packages(): JsonResponse
    {
        return response()->json(['data' => Package::with(['services:id,name', 'image', 'prices'])->orderBy('sort_order')->get()]);
    }

    public function savePackage(Request $request, ?Package $package = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'tax_rate' => ['required', 'numeric', 'between:0,40'],
            'duration_minutes' => ['required', 'integer', 'between:10,720'],
            'validity_days' => ['nullable', 'integer', 'min:1'],
            'image_id' => ['nullable', Rule::exists('media', 'id')->where('visibility', 'public')],
            'is_featured' => ['boolean'], 'is_active' => ['boolean'], 'sort_order' => ['integer', 'min:0'],
            'service_ids' => ['required', 'array', 'min:1'], 'service_ids.*' => ['exists:services,id'],
            'prices' => ['array'],
            'prices.*.vehicle_type_id' => ['required', 'distinct', 'exists:vehicle_types,id'],
            'prices.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $package ??= new Package;
        DB::transaction(function () use ($package, $data) {
            $package->fill(collect($data)->except(['prices', 'service_ids'])->all() + ['slug' => $package->slug ?? $this->slug(Package::class, $data['name'])])->save();
            $package->services()->sync($data['service_ids']);
            if (array_key_exists('prices', $data)) {
                $package->prices()->whereNotIn('vehicle_type_id', array_column($data['prices'], 'vehicle_type_id'))->delete();
                foreach ($data['prices'] as $p) {
                    $package->prices()->updateOrCreate(['vehicle_type_id' => $p['vehicle_type_id']], ['price' => $p['price']]);
                }
            }
        });
        $this->audit->changes('package.saved', $package);

        return response()->json(['data' => $package->load(['services:id,name', 'image', 'prices'])], $package->wasRecentlyCreated ? 201 : 200);
    }

    public function deletePackage(Package $package): JsonResponse
    {
        $package->update(['is_active' => false]);
        $package->delete();
        $this->audit->log('package.deleted', $package);

        return response()->json(['message' => 'Package archived.']);
    }

    private function slug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $i = 2;
        while ($model::withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
