<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\CarvexaNotification;
use Illuminate\Console\Command;

class SendBookingReminders extends Command
{
    protected $signature = 'carvexa:booking-reminders';

    protected $description = 'Remind customers about tomorrow\'s confirmed bookings';

    public function handle(): int
    {
        $count = 0;
        Booking::with('user', 'vehicle')->where('status', 'confirmed')
            ->whereBetween('scheduled_start', [now()->addDay()->startOfDay(), now()->addDay()->endOfDay()])
            ->each(function (Booking $b) use (&$count) {
                $b->user->notify(new CarvexaNotification('booking', 'See you tomorrow!',
                    "Reminder: {$b->vehicle->registration_number} is booked for {$b->scheduled_start->format('h:i A')} tomorrow (ref {$b->reference}).",
                    rtrim(config('carvexa.customer_url'), '/')."/account/bookings/{$b->id}", 'View booking'));
                $count++;
            });
        $this->info("Reminders sent: {$count}");

        return self::SUCCESS;
    }
}
