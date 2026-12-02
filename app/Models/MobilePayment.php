<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobilePayment extends Model
{
    protected $fillable = [
        'supabase_appointment_id',
        'supabase_patient_id',
        'amount',
        'currency',
        'status',
        'provider',
        'gateway_order_id',
        'payment_url',
        'callback_token',
        'failure_reason',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:3',
        'paid_at' => 'datetime',
    ];
}