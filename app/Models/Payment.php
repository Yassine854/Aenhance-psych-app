<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Payment extends Model
{
    use HasFactory;

    protected $hidden = ['checkout_url'];

    protected $casts = [
        'paid_at' => 'datetime',
        'checkout_url' => 'encrypted',
    ];

    protected $fillable = [
        'appointment_id',
        'amount',
        'currency',
        'transaction_id',
        'gateway_order_number',
        'checkout_url',
        'provider',
        'status',
        'payment_method',
        'failure_reason',
        'refund_reason',
        'paid_at',
    ];

    public function appointment()
    {
        return $this->belongsTo(Appointment::class);
    }

    // payout creation moved to `Appointment` saved hook; keep Payment model thin
}
