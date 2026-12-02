<?php

namespace App\Console\Commands;

use App\Models\MobilePayment;
use App\Services\MobilePaymentSync;
use Illuminate\Console\Command;

class SyncMobilePayments extends Command
{
    protected $signature = 'mobile-payments:sync';

    protected $description = 'Retry appointment updates for mobile payments with a verified outcome';

    public function handle(MobilePaymentSync $sync): void
    {
        MobilePayment::query()
            ->whereIn('status', ['paid_sync_pending', 'failed_sync_pending'])
            ->lazyById()
            ->each(fn (MobilePayment $payment) => $sync->sync($payment));
    }
}
