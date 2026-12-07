<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Models\AvailabilityBlock;
use App\Models\Banner;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Expense;
use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePartner;
use App\Models\InsurancePolicy;
use App\Models\InsuranceQuotation;
use App\Models\InsuranceRenewalRequest;
use App\Models\Invoice;
use App\Models\Media;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBay;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Services\Payments\RazorpayGateway;
use App\Services\SettingsService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(PaymentGateway::class, fn () => new RazorpayGateway(
            config('carvexa.razorpay.key_id'),
            config('carvexa.razorpay.key_secret'),
            config('carvexa.razorpay.webhook_secret'),
        ));
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Relation::enforceMorphMap([
            'user' => User::class,
            'vehicle' => Vehicle::class,
            'booking' => Booking::class,
            'payment' => Payment::class,
            'refund' => Refund::class,
            'invoice' => Invoice::class,
            'service' => Service::class,
            'service_category' => ServiceCategory::class,
            'package' => Package::class,
            'coupon' => Coupon::class,
            'banner' => Banner::class,
            'review' => Review::class,
            'expense' => Expense::class,
            'media' => Media::class,
            'service_bay' => ServiceBay::class,
            'setting' => Setting::class,
            'insurance_partner' => InsurancePartner::class,
            'insurance_enquiry' => InsuranceEnquiry::class,
            'insurance_policy' => InsurancePolicy::class,
            'insurance_quotation' => InsuranceQuotation::class,
            'insurance_renewal' => InsuranceRenewalRequest::class,
            'insurance_claim' => InsuranceClaim::class,
            'vehicle_type' => VehicleType::class,
            'availability_block' => AvailabilityBlock::class,
        ]);

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('auth', fn (Request $r) => [
            Limit::perMinute(10)->by($r->ip()),
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
        ]);
        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));

        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('carvexa.customer_url'), '/')
            ."/reset-password?token={$token}&email=".urlencode($user->email));
    }
}
