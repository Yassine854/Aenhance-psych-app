<?php

namespace App\Services;

use App\Models\MobilePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MobilePaymentSync
{
    public function __construct(private SupabaseMobileBridge $supabase)
    {
    }

    public function sync(MobilePayment $payment): MobilePayment
    {
        if (! in_array($payment->status, ['paid_sync_pending', 'failed_sync_pending'], true)) {
            return $payment;
        }

        return DB::transaction(function () use ($payment) {
            // Serialize retries after the gateway result has been committed locally.
            $current = MobilePayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! in_array($current->status, ['paid_sync_pending', 'failed_sync_pending'], true)) {
                return $current;
            }

            $appointmentId = (int) $current->supabase_appointment_id;
            $paid = $current->status === 'paid_sync_pending';

            try {
                if ($paid) {
                    $this->supabase->confirmAppointment($appointmentId);
                } else {
                    $this->supabase->failAppointment($appointmentId);
                }
            } catch (Throwable $e) {
                Log::error('Mobile payment appointment synchronization failed', [
                    'mobile_payment_id' => $current->id,
                    'status' => $current->status,
                    'exception' => $e::class,
                ]);

                return $current;
            }

            $current->update([
                'status' => $paid ? 'paid' : 'failed',
                'failure_reason' => $paid ? null : $current->failure_reason,
            ]);

            return $current;
        });
    }
}
