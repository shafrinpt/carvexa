<?php

use App\Services\BookingService;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(BookingService::class)->expireUnpaid())->name('bookings:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('carvexa:insurance-reminders')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('carvexa:booking-reminders')->dailyAt('18:00')->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
