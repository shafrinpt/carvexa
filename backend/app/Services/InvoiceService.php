<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(private SettingsService $settings) {}

    public function ensureFor(Booking $booking): Invoice
    {
        if ($existing = Invoice::where('booking_id', $booking->id)->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($booking) {
            $booking->loadMissing(['items', 'user', 'vehicle.vehicleType', 'payments']);
            $year = now()->format('Y');
            $seq = Invoice::where('number', 'like', "INV-{$year}-%")->lockForUpdate()->count() + 1;

            return Invoice::create([
                'number' => sprintf('INV-%s-%06d', $year, $seq),
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'issued_on' => now()->toDateString(),
                'subtotal' => $booking->subtotal,
                'discount_amount' => $booking->discount_amount,
                'tax_amount' => $booking->tax_amount,
                'total_amount' => $booking->total_amount,
                'snapshot' => [
                    'business' => [
                        'name' => $this->settings->get('business.name'),
                        'address' => $this->settings->get('business.address'),
                        'phone' => $this->settings->get('business.phone'),
                        'email' => $this->settings->get('business.email'),
                        'gstin' => $this->settings->get('business.gstin'),
                    ],
                    'customer' => $booking->user->only(['name', 'email', 'phone', 'address_line', 'city', 'state', 'postal_code']),
                    'vehicle' => [
                        'name' => trim($booking->vehicle->make.' '.$booking->vehicle->model),
                        'registration_number' => $booking->vehicle->registration_number,
                        'type' => $booking->vehicle->vehicleType?->name,
                    ],
                    'booking' => ['reference' => $booking->reference, 'scheduled_start' => $booking->scheduled_start->toIso8601String()],
                    'items' => $booking->items->map->only(['name', 'quantity', 'unit_price', 'discount_amount', 'tax_rate', 'tax_amount', 'line_total'])->all(),
                ],
            ]);
        });
    }

    public function pdf(Invoice $invoice)
    {
        $booking = $invoice->booking()->with(['payments', 'refunds'])->first();

        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice, 'booking' => $booking])->setPaper('a4');
    }
}
