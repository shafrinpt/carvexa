<?php

namespace App\Console\Commands;

use App\Services\CloudinaryService;
use Illuminate\Console\Command;

class VerifyCloudinary extends Command
{
    protected $signature = 'carvexa:cloudinary-verify';

    protected $description = 'Verify Cloudinary credentials and that authenticated (private) delivery is blocked publicly. Enables confidential uploads on success.';

    public function handle(CloudinaryService $cloudinary): int
    {
        $result = $cloudinary->verifyPrivateDelivery();
        foreach ($result['steps'] as $step => $ok) {
            $this->line(sprintf('  %-26s %s', $step, is_bool($ok) ? ($ok ? '<info>PASS</info>' : '<error>FAIL</error>') : $ok));
        }
        $result['ok'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
