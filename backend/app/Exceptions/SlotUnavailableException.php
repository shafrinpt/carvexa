<?php

namespace App\Exceptions;

class SlotUnavailableException extends BusinessRuleException
{
    public function __construct(string $message = 'The selected time slot is no longer available. Please pick another slot.')
    {
        parent::__construct($message, 409, 'slot_unavailable');
    }
}
