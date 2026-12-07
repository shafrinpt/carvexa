<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function razorpay(Request $request, PaymentGateway $gateway, PaymentService $payments): JsonResponse
    {
        $payload = $request->getContent();
        if (! $gateway->verifyWebhookSignature($payload, (string) $request->header('X-Razorpay-Signature'))) {
            Log::warning('Rejected Razorpay webhook with invalid signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }
        $payments->handleWebhook(json_decode($payload, true) ?? []);

        return response()->json(['status' => 'ok']);
    }
}
