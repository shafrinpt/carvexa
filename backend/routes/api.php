<?php

use App\Http\Controllers\Api\V1\Admin\BookingController as AdminBooking;
use App\Http\Controllers\Api\V1\Admin\CapacityController;
use App\Http\Controllers\Api\V1\Admin\CatalogController;
use App\Http\Controllers\Api\V1\Admin\ContentController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\FinanceController;
use App\Http\Controllers\Api\V1\Admin\Insurance\InsuranceAdminController as Ins;
use App\Http\Controllers\Api\V1\Admin\PeopleController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Customer\BookingController;
use App\Http\Controllers\Api\V1\Customer\InsuranceController;
use App\Http\Controllers\Api\V1\Customer\NotificationController;
use App\Http\Controllers\Api\V1\Customer\ProfileController;
use App\Http\Controllers\Api\V1\Customer\ReviewController;
use App\Http\Controllers\Api\V1\Customer\VehicleController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\PublicController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ---------------- Public ----------------
    Route::prefix('public')->controller(PublicController::class)->group(function () {
        Route::get('home', 'home');
        Route::get('settings', 'settings');
        Route::get('vehicle-types', 'vehicleTypes');
        Route::get('categories', 'categories');
        Route::get('categories/{slug}', 'category');
        Route::get('services', 'services');
        Route::get('services/{slug}', 'service');
        Route::get('packages', 'packages');
        Route::get('packages/{slug}', 'package');
        Route::get('offers', 'offers');
        Route::get('banners', 'banners');
        Route::get('reviews', 'reviews');
        Route::get('availability', 'availability')->middleware('throttle:60,1');
    });

    Route::post('webhooks/razorpay', [WebhookController::class, 'razorpay']);

    // ---------------- Auth ----------------
    Route::prefix('auth')->controller(AuthController::class)->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('register', 'register');
            Route::post('login', 'login');
            Route::post('forgot-password', 'forgotPassword');
            Route::post('reset-password', 'resetPassword');
        });
        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::get('me', 'me');
            Route::post('logout', 'logout');
        });
    });

    // Media download is reachable with or without a token (public files); the policy decides.
    Route::get('media/{media}/download', [MediaController::class, 'download'])->middleware('throttle:120,1');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        // ---------------- Shared (any signed-in user) ----------------
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead']);

        Route::get('media/status', [MediaController::class, 'status']);
        Route::post('media', [MediaController::class, 'store'])->middleware('throttle:uploads');
        Route::get('media/{media}', [MediaController::class, 'show']);
        Route::post('media/{media}/replace', [MediaController::class, 'replace'])->middleware('throttle:uploads');
        Route::delete('media/{media}', [MediaController::class, 'destroy']);

        // ---------------- Customer ----------------
        Route::prefix('customer')->middleware('role:customer')->group(function () {
            Route::put('profile', [ProfileController::class, 'update']);
            Route::put('profile/password', [ProfileController::class, 'changePassword']);

            Route::apiResource('vehicles', VehicleController::class);

            Route::controller(BookingController::class)->group(function () {
                Route::get('bookings', 'index');
                Route::post('bookings/quote', 'quote');
                Route::post('bookings', 'store')->middleware('throttle:20,1');
                Route::get('bookings/{booking}', 'show');
                Route::post('bookings/{booking}/cancel', 'cancel');
                Route::get('bookings/{booking}/reschedule-slots', 'rescheduleSlots');
                Route::post('bookings/{booking}/reschedule', 'reschedule');
                Route::post('bookings/{booking}/pay', 'pay');
                Route::post('bookings/{booking}/pay/verify', 'verifyPayment');
                Route::get('bookings/{booking}/invoice', 'invoice');
            });
            Route::get('reviews', [ReviewController::class, 'index']);
            Route::post('bookings/{booking}/review', [ReviewController::class, 'store']);

            Route::prefix('insurance')->controller(InsuranceController::class)->group(function () {
                Route::get('/', 'overview');
                Route::post('enquiries', 'storeEnquiry');
                Route::post('policies', 'storePolicy');
                Route::put('policies/{policy}', 'updatePolicy');
                Route::delete('policies/{policy}', 'destroyPolicy');
                Route::post('policies/{policy}/renewal', 'requestRenewal');
                Route::post('policies/{policy}/claims', 'storeClaim');
                Route::post('quotations/{quotation}/respond', 'respondQuotation');
            });
        });

        // ---------------- Admin portal ----------------
        Route::prefix('admin')->group(function () {
            $ops = 'role:admin,manager,staff';
            $mgmt = 'role:admin,manager';

            Route::middleware($ops)->group(function () {
                Route::get('dashboard', [DashboardController::class, 'index']);

                Route::controller(AdminBooking::class)->group(function () {
                    Route::get('bookings', 'index');
                    Route::get('bookings/calendar', 'calendar');
                    Route::get('bookings/slots', 'slots');
                    Route::post('bookings/quote', 'quote');
                    Route::post('bookings/walk-in', 'storeWalkIn');
                    Route::get('bookings/{booking}', 'show');
                    Route::post('bookings/{booking}/status', 'updateStatus');
                    Route::post('bookings/{booking}/reschedule', 'reschedule');
                    Route::post('bookings/{booking}/cancel', 'cancel');
                    Route::post('bookings/{booking}/payments', 'recordPayment');
                    Route::put('bookings/{booking}/notes', 'updateNotes');
                });

                Route::controller(PeopleController::class)->group(function () {
                    Route::get('customers', 'customers');
                    Route::post('customers', 'saveCustomer');
                    Route::get('customers/{user}', 'customer');
                    Route::put('customers/{user}', 'saveCustomer');
                    Route::post('customers/{user}/vehicles', 'saveVehicle');
                    Route::put('customers/{user}/vehicles/{vehicle}', 'saveVehicle');
                    Route::get('vehicles', 'vehicles');
                });

                Route::get('catalog/vehicle-types', [CatalogController::class, 'vehicleTypes']);
                Route::get('catalog/categories', [CatalogController::class, 'categories']);
                Route::get('catalog/services', [CatalogController::class, 'services']);
                Route::get('catalog/packages', [CatalogController::class, 'packages']);
                Route::get('bays', [CapacityController::class, 'bays']);
                Route::get('reviews', [ContentController::class, 'reviews']);
                Route::post('bookings/{booking}/invoice', [FinanceController::class, 'generateInvoice']);
                Route::get('invoices/{invoice}/download', [FinanceController::class, 'downloadInvoice']);
            });

            Route::middleware($mgmt)->group(function () {
                Route::controller(CatalogController::class)->prefix('catalog')->group(function () {
                    Route::post('vehicle-types', 'saveVehicleType');
                    Route::put('vehicle-types/{vehicleType}', 'saveVehicleType');
                    Route::post('categories', 'saveCategory');
                    Route::put('categories/{category}', 'saveCategory');
                    Route::delete('categories/{category}', 'deleteCategory');
                    Route::post('services', 'saveService');
                    Route::put('services/{service}', 'saveService');
                    Route::delete('services/{service}', 'deleteService');
                    Route::post('packages', 'savePackage');
                    Route::put('packages/{package}', 'savePackage');
                    Route::delete('packages/{package}', 'deletePackage');
                });

                Route::controller(CapacityController::class)->group(function () {
                    Route::post('bays', 'saveBay');
                    Route::put('bays/{bay}', 'saveBay');
                    Route::get('business-hours', 'hours');
                    Route::put('business-hours', 'saveHours');
                    Route::get('availability-blocks', 'blocks');
                    Route::post('availability-blocks', 'storeBlock');
                    Route::delete('availability-blocks/{block}', 'deleteBlock');
                });

                Route::controller(FinanceController::class)->group(function () {
                    Route::get('payments', 'payments');
                    Route::get('refunds', 'refunds');
                    Route::post('refunds', 'storeRefund');
                    Route::post('refunds/{refund}/retry', 'retryRefund');
                    Route::get('invoices', 'invoices');
                    Route::get('expenses', 'expenses');
                    Route::post('expenses', 'saveExpense');
                    Route::put('expenses/{expense}', 'saveExpense');
                    Route::delete('expenses/{expense}', 'deleteExpense');
                    Route::get('coupons', 'coupons');
                    Route::post('coupons', 'saveCoupon');
                    Route::put('coupons/{coupon}', 'saveCoupon');
                    Route::delete('coupons/{coupon}', 'deleteCoupon');
                });

                Route::controller(ContentController::class)->group(function () {
                    Route::get('banners', 'banners');
                    Route::post('banners', 'saveBanner');
                    Route::put('banners/{banner}', 'saveBanner');
                    Route::delete('banners/{banner}', 'deleteBanner');
                    Route::put('reviews/{review}', 'moderateReview');
                    Route::delete('reviews/{review}', 'deleteReview');
                    Route::get('settings', 'settings');
                    Route::put('settings', 'updateSettings');
                    Route::get('media', 'media');
                    Route::post('notifications/announce', 'announce');
                });

                Route::get('reports', [ReportController::class, 'types']);
                Route::get('reports/{type}', [ReportController::class, 'show']);
                Route::get('reports/{type}/export', [ReportController::class, 'export']);
            });

            Route::middleware('role:admin')->group(function () {
                Route::get('staff', [PeopleController::class, 'staff']);
                Route::post('staff', [PeopleController::class, 'saveStaff']);
                Route::put('staff/{user}', [PeopleController::class, 'saveStaff']);
                Route::get('audit-logs', [PeopleController::class, 'auditLogs']);
                Route::post('integrations/cloudinary/verify', [ContentController::class, 'verifyCloudinary']);
                Route::post('insurance/partners', [Ins::class, 'savePartner']);
                Route::put('insurance/partners/{partner}', [Ins::class, 'savePartner']);
            });

            // ---------------- Insurance (admin, manager, partner) ----------------
            Route::prefix('insurance')->middleware('role:admin,manager,insurance_partner')->controller(Ins::class)->group(function () use ($mgmt) {
                Route::get('summary', 'summary');
                Route::get('enquiries', 'enquiries');
                Route::post('enquiries/{enquiry}/close', 'closeEnquiry');
                Route::get('quotations', 'quotations');
                Route::post('quotations', 'storeQuotation');            // partner-only (service-enforced)
                Route::post('quotations/{quotation}/issue', 'issuePolicy'); // partner-only (service-enforced)
                Route::get('policies', 'policies');
                Route::put('policies/{policy}/status', 'updatePolicyStatus');
                Route::post('policies/{policy}/remind', 'remindPolicy');
                Route::get('renewals', 'renewals');
                Route::put('renewals/{renewal}', 'updateRenewal');
                Route::get('claims', 'claims');
                Route::put('claims/{claim}', 'updateClaim');

                Route::middleware($mgmt)->group(function () {
                    Route::get('partners', 'partners');
                    Route::post('enquiries/{enquiry}/assign', 'assignEnquiry');
                    Route::post('renewals/{renewal}/assign', 'assignRenewal');
                });
            });
        });
    });
});
