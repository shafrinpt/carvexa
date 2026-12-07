<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\BusinessHour;
use App\Models\Coupon;
use App\Models\InsurancePartner;
use App\Models\Package;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\VehicleType;
use App\Services\AvailabilityService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Unauthenticated catalogue & content consumed by the customer website. Everything is admin-managed. */
class PublicController extends Controller
{
    public function home(SettingsService $settings): JsonResponse
    {
        return response()->json(['data' => [
            'settings' => $settings->public(),
            'banners' => Banner::live()->with('image')->where('placement', 'home_hero')->orderBy('sort_order')->get(),
            'promo_banners' => Banner::live()->with('image')->where('placement', 'home_promo')->orderBy('sort_order')->get(),
            'categories' => ServiceCategory::with('image')->withCount(['services' => fn ($q) => $q->where('is_active', true)])
                ->where('is_active', true)->orderBy('sort_order')->get(),
            'featured_services' => Service::with(['image', 'category:id,name,slug'])->where('is_active', true)->where('is_featured', true)->orderBy('sort_order')->limit(8)->get(),
            'featured_packages' => Package::with(['image', 'services:id,name'])->where('is_active', true)->where('is_featured', true)->orderBy('sort_order')->limit(4)->get(),
            'offers' => Coupon::currentlyValid()->with('image')->where('is_public', true)->latest()->limit(4)->get(),
            'reviews' => Review::with('user')->where('status', 'approved')->where('is_featured', true)->latest()->limit(6)->get(),
            'rating' => [
                'average' => round((float) Review::where('status', 'approved')->avg('rating'), 1),
                'count' => Review::where('status', 'approved')->count(),
            ],
            'insurance_partners' => InsurancePartner::where('is_active', true)->where('is_verified', true)
                ->whereDate('licence_valid_until', '>=', today())->get(['id', 'name', 'slug', 'website']),
        ]]);
    }

    public function settings(SettingsService $settings): JsonResponse
    {
        return response()->json(['data' => $settings->public() + [
            'business_hours' => BusinessHour::orderBy('day_of_week')->get(['day_of_week', 'opens_at', 'closes_at', 'is_closed']),
        ]]);
    }

    public function vehicleTypes(): JsonResponse
    {
        return response()->json(['data' => VehicleType::where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => ServiceCategory::with('image')->where('is_active', true)
            ->withCount(['services' => fn ($q) => $q->where('is_active', true)])->orderBy('sort_order')->get()]);
    }

    public function category(string $slug): JsonResponse
    {
        $category = ServiceCategory::with(['image', 'services' => fn ($q) => $q->where('is_active', true)->with(['image', 'prices'])->orderBy('sort_order')])
            ->where('slug', $slug)->where('is_active', true)->firstOrFail();

        return response()->json(['data' => $category]);
    }

    public function services(Request $request): JsonResponse
    {
        $request->validate(['category' => ['nullable', 'string'], 'search' => ['nullable', 'string', 'max:100'], 'featured' => ['nullable', 'boolean']]);

        $services = Service::with(['image', 'category:id,name,slug', 'prices'])
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->when($request->category, fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('short_description', 'like', "%{$s}%")))
            ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
            ->orderBy('sort_order')->orderBy('name')->get();

        return response()->json(['data' => $services]);
    }

    public function service(string $slug): JsonResponse
    {
        $service = Service::with(['image', 'category:id,name,slug', 'prices.vehicleType:id,name,slug'])
            ->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $related = Service::with('image')->where('service_category_id', $service->service_category_id)
            ->where('id', '!=', $service->id)->where('is_active', true)->limit(4)->get();

        return response()->json(['data' => $service, 'related' => $related]);
    }

    public function packages(): JsonResponse
    {
        return response()->json(['data' => Package::with(['image', 'services:id,name,slug', 'prices'])
            ->where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function package(string $slug): JsonResponse
    {
        return response()->json(['data' => Package::with(['image', 'services' => fn ($q) => $q->with('category:id,name'), 'prices.vehicleType:id,name,slug'])
            ->where('slug', $slug)->where('is_active', true)->firstOrFail()]);
    }

    public function offers(): JsonResponse
    {
        return response()->json(['data' => Coupon::currentlyValid()->with('image')->where('is_public', true)->orderByDesc('created_at')
            ->get(['id', 'code', 'title', 'description', 'discount_type', 'discount_value', 'max_discount', 'min_order_amount', 'ends_at', 'image_id'])]);
    }

    public function banners(Request $request): JsonResponse
    {
        return response()->json(['data' => Banner::live()->with('image')
            ->when($request->placement, fn ($q, $p) => $q->where('placement', $p))->orderBy('sort_order')->get()]);
    }

    public function reviews(Request $request): JsonResponse
    {
        $reviews = Review::with(['user', 'booking.items:id,booking_id,name'])->where('status', 'approved')->latest()->paginate(min((int) $request->input('per_page', 12), 50));

        return response()->json($reviews);
    }

    /** Public slot finder: duration & categories are derived from items so clients can't fake them. */
    public function availability(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'service_ids' => ['array'], 'service_ids.*' => ['integer'],
            'package_ids' => ['array'], 'package_ids.*' => ['integer'],
            'vehicle_type_id' => ['nullable', 'integer', 'exists:vehicle_types,id'],
        ]);

        $services = Service::with(['prices' => fn ($q) => $q->where('vehicle_type_id', $data['vehicle_type_id'] ?? 0)])
            ->whereIn('id', $data['service_ids'] ?? [])->where('is_active', true)->get();
        $packages = Package::with('services:id,service_category_id')->whereIn('id', $data['package_ids'] ?? [])->where('is_active', true)->get();
        $duration = (int) $services->sum(fn ($s) => $s->prices->first()?->duration_minutes ?: $s->duration_minutes) + (int) $packages->sum('duration_minutes');
        $categories = $services->pluck('service_category_id')->merge($packages->flatMap(fn ($p) => $p->services->pluck('service_category_id')))->unique()->all();

        return response()->json(['data' => $availability->slotsForDate($data['date'], max($duration, 30), $categories)]);
    }
}
