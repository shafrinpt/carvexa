<?php

namespace App\Console\Commands;

use App\Services\InsuranceService;
use Illuminate\Console\Command;

class SendInsuranceReminders extends Command
{
    protected $signature = 'carvexa:insurance-reminders';

    protected $description = 'Send insurance expiry reminders and mark lapsed policies as expired';

    public function handle(InsuranceService $insurance): int
    {
        $r = $insurance->sendExpiryReminders();
        $this->info("Reminders sent: {$r['reminders_sent']}; policies expired: {$r['policies_expired']}");

        return self::SUCCESS;
    }
}
