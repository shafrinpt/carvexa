<?php

namespace App\Contracts;

interface PaymentGateway
{
    public function isConfigured(): bool;

    public function publicKey(): ?string;

    /** @return array{id:string, amount:int, currency:string} */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array;

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool;

    public function verifyWebhookSignature(string $payload, string $signature): bool;

    /** @return array{id:string, status:string} */
    public function refund(string $paymentId, int $amountPaise, array $notes = []): array;
}
