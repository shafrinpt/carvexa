<?php

namespace App\Events;

use App\Models\Booking;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Pushes booking changes to the admin dashboard/calendar and to the owning customer in real time. */
class BookingChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Booking $booking, public string $change) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('backoffice'), new PrivateChannel('users.'.$this->booking->user_id)];
    }

    public function broadcastAs(): string
    {
        return 'booking.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->booking->id,
            'reference' => $this->booking->reference,
            'status' => $this->booking->status,
            'payment_status' => $this->booking->payment_status,
            'scheduled_start' => $this->booking->scheduled_start?->toIso8601String(),
            'change' => $this->change,
        ];
    }
}
