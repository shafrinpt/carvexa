<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Media;
use App\Models\Review;
use App\Models\User;
use App\Notifications\CarvexaNotification;
use App\Services\AuditLogger;
use App\Services\CloudinaryService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/** Banners, reviews moderation, website content/business settings, media library, announcements. */
class ContentController extends Controller
{
    public function __construct(private AuditLogger $audit, private SettingsService $settings) {}

    // ---------- Banners ----------
    public function banners(): JsonResponse
    {
        return response()->json(['data' => Banner::with('image')->orderBy('placement')->orderBy('sort_order')->get()]);
    }

    public function saveBanner(Request $request, ?Banner $banner = null): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:40'],
            'cta_url' => ['nullable', 'string', 'max:255', 'regex:#^(/|https://)#'],
            'placement' => ['required', 'in:home_hero,home_promo,offers,services'],
            'image_id' => ['nullable', Rule::exists('media', 'id')->where('visibility', 'public')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'sort_order' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ], ['cta_url.regex' => 'Use a site path (e.g. /services) or an https:// link.']);
        $banner ??= new Banner;
        $banner->fill($data)->save();
        $this->audit->changes('banner.saved', $banner);

        return response()->json(['data' => $banner->load('image')], $banner->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteBanner(Banner $banner): JsonResponse
    {
        $banner->delete();
        $this->audit->log('banner.deleted', $banner);

        return response()->json(['message' => 'Banner deleted.']);
    }

    // ---------- Reviews ----------
    public function reviews(Request $request): JsonResponse
    {
        $q = Review::with(['user', 'booking:id,reference'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->rating, fn ($q, $r) => $q->where('rating', $r))
            ->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function moderateReview(Request $request, Review $review): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,approved,rejected'],
            'admin_reply' => ['nullable', 'string', 'max:2000'],
            'is_featured' => ['boolean'],
        ]);
        $review->update($data);
        $this->audit->changes('review.moderated', $review);

        return response()->json(['data' => $review]);
    }

    public function deleteReview(Review $review): JsonResponse
    {
        $review->delete();
        $this->audit->log('review.deleted', $review);

        return response()->json(['message' => 'Review deleted.']);
    }

    // ---------- Settings & website content ----------
    public function settings(): JsonResponse
    {
        return response()->json(['data' => $this->settings->grouped()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate(['settings' => ['required', 'array']]);
        $user = $request->user();
        $changed = [];
        foreach ($data['settings'] as $key => $value) {
            abort_unless($this->settings->isKnown($key) && ! str_starts_with($key, 'cloudinary.'), 422, "Unknown or read-only setting: {$key}");
            // Business/booking rules are admin-only; managers may edit website content.
            abort_if(! $user->hasRole(User::ROLE_ADMIN) && ! str_starts_with($key, 'content.'), 403, 'Only administrators can change business settings.');
            $this->validateSetting($key, $value);
            $this->settings->set($key, $value);
            $changed[$key] = $value;
        }
        $this->audit->log('settings.updated', null, [], $changed);

        return response()->json(['data' => $this->settings->grouped(), 'message' => 'Settings saved.']);
    }

    public function verifyCloudinary(CloudinaryService $cloudinary): JsonResponse
    {
        $result = $cloudinary->verifyPrivateDelivery();
        $this->audit->log('cloudinary.verified', null, [], ['ok' => $result['ok']]);

        return response()->json(['data' => $result], $result['ok'] ? 200 : 422);
    }

    // ---------- Media library ----------
    public function media(Request $request): JsonResponse
    {
        $q = Media::with('uploader:id,name')
            ->when($request->collection, fn ($q, $c) => $q->where('collection', $c))
            ->when($request->visibility, fn ($q, $v) => $q->where('visibility', $v))
            ->when($request->search, fn ($q, $s) => $q->where('original_filename', 'like', "%{$s}%"))
            ->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 24), 100)));
    }

    // ---------- Announcements ----------
    public function announce(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:1000'],
            'audience' => ['required', 'in:all_customers,marketing_opt_in,user'],
            'user_id' => ['required_if:audience,user', 'nullable', 'exists:users,id'],
            'send_email' => ['boolean'],
            'action_url' => ['nullable', 'string', 'max:255', 'regex:#^(/|https://)#'],
        ]);
        $recipients = match ($data['audience']) {
            'user' => User::whereKey($data['user_id'])->get(),
            'marketing_opt_in' => User::where('role', 'customer')->where('is_active', true)->where('marketing_opt_in', true)->get(),
            default => User::where('role', 'customer')->where('is_active', true)->get(),
        };
        $url = isset($data['action_url']) && str_starts_with($data['action_url'], '/') ? rtrim(config('carvexa.customer_url'), '/').$data['action_url'] : ($data['action_url'] ?? null);
        Notification::send($recipients, new CarvexaNotification('announcement', $data['title'], $data['message'], $url, 'Learn more', [], (bool) ($data['send_email'] ?? false)));
        $this->audit->log('notification.announced', null, [], ['title' => $data['title'], 'recipients' => $recipients->count()]);

        return response()->json(['message' => "Sent to {$recipients->count()} recipient(s)."]);
    }

    private function validateSetting(string $key, mixed $value): void
    {
        $rules = [
            'business.email' => ['required', 'email'],
            'business.name' => ['required', 'string', 'max:100'],
            'business.gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'booking.slot_interval_minutes' => ['required', 'integer', 'between:5,240'],
            'booking.min_lead_minutes' => ['required', 'integer', 'between:0,10080'],
            'booking.max_advance_days' => ['required', 'integer', 'between:1,365'],
            'booking.max_reschedules' => ['required', 'integer', 'between:0,10'],
            'booking.reschedule_cutoff_hours' => ['required', 'integer', 'between:0,168'],
            'booking.cancellation_cutoff_hours' => ['required', 'integer', 'between:0,168'],
            'booking.full_refund_hours' => ['required', 'integer', 'between:0,720'],
            'booking.partial_refund_percent' => ['required', 'numeric', 'between:0,100'],
            'booking.unpaid_hold_minutes' => ['required', 'integer', 'between:5,1440'],
            'booking.allow_pay_at_station' => ['required', 'boolean'],
            'insurance.reminder_days' => ['required', 'array', 'min:1'],
            'insurance.reminder_days.*' => ['integer', 'between:1,90'],
        ];
        $ruleSet = ['v' => $rules[$key] ?? ['nullable']];
        if (isset($rules[$key.'.*'])) {
            $ruleSet['v.*'] = $rules[$key.'.*'];
        }
        validator(['v' => $value], $ruleSet)->setAttributeNames(['v' => $key])->validate();
    }
}
