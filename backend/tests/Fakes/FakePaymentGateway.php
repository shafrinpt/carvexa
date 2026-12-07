<?php

namespace Tests\Fakes;

use App\Contracts\PaymentGateway;

/** Network-free gateway that uses the same HMAC rules as Razorpay. */
class FakePaymentGateway implements PaymentGateway
{
    public array $orders = [];

    public array $refunds = [];

    public function __construct(public string $secret = 'fake_secret', public string $webhookSecret = 'fake_webhook_secret') {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function publicKey(): ?string
    {
        return 'rzp_test_fake';
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        $id = 'order_'.count($this->orders).bin2hex(random_bytes(4));
        $this->orders[$id] = $amountPaise;

        return ['id' => $id, 'amount' => $amountPaise, 'currency' => 'INR'];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $this->secret), $signature);
    }

    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $payload, $this->webhookSecret), $signature);
    }

    public function refund(string $paymentId, int $amountPaise, array $notes = []): array
    {
        $this->refunds[] = [$paymentId, $amountPaise];

        return ['id' => 'rfnd_'.count($this->refunds), 'status' => 'processed'];
    }

    public function sign(string $orderId, string $paymentId): string
    {
        return hash_hmac('sha256', $orderId.'|'.$paymentId, $this->secret);
    }
}
