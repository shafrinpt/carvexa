<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use Razorpay\Api\Api;

class RazorpayGateway implements PaymentGateway
{
    public function __construct(
        private ?string $keyId,
        private ?string $keySecret,
        private ?string $webhookSecret,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->keyId) && filled($this->keySecret);
    }

    public function publicKey(): ?string
    {
        return $this->keyId;
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        $order = $this->api()->order->create([
            'amount' => $amountPaise, 'currency' => 'INR', 'receipt' => $receipt, 'notes' => $notes,
        ]);

        return ['id' => $order['id'], 'amount' => (int) $order['amount'], 'currency' => $order['currency']];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, $this->keySecret);

        return hash_equals($expected, $signature);
    }

    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        if (blank($this->webhookSecret)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $payload, $this->webhookSecret), $signature);
    }

    public function refund(string $paymentId, int $amountPaise, array $notes = []): array
    {
        $refund = $this->api()->payment->fetch($paymentId)->refund(['amount' => $amountPaise, 'notes' => $notes]);

        return ['id' => $refund['id'], 'status' => $refund['status']];
    }

    private function api(): Api
    {
        if (! $this->isConfigured()) {
            throw new BusinessRuleException('Online payments are not configured yet. Please choose "Pay at station" or contact support.', 503, 'gateway_unconfigured');
        }

        return new Api($this->keyId, $this->keySecret);
    }
}
