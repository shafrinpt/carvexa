<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A request that is well-formed but violates a business rule. Rendered as JSON. */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, protected int $status = 422, protected ?string $errorCode = null)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode], $this->status);
    }
}
