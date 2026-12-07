<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => Review::with('booking:id,reference,scheduled_start')->where('user_id', $request->user()->id)->latest()->get()]);
    }

    public function store(Request $request, Booking $booking): JsonResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 404);
        if ($booking->status !== 'completed') {
            throw new BusinessRuleException('You can review a booking after it is completed.');
        }
        if ($booking->review()->exists()) {
            throw new BusinessRuleException('You have already reviewed this booking.');
        }
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:150'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $review = $booking->review()->create($data + ['user_id' => $request->user()->id, 'status' => 'pending']);

        return response()->json(['data' => $review, 'message' => 'Thanks! Your review will appear once approved.'], 201);
    }
}
