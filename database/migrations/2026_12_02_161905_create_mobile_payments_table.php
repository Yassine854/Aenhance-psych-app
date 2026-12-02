<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_payments', function (Blueprint $table) {
            $table->id();

            // Appointment ID stored in Supabase
            $table->unsignedBigInteger('supabase_appointment_id')->index();

            // Supabase Auth user UUID
            $table->uuid('supabase_patient_id')->index();

            // Payment information
            $table->decimal('amount', 10, 3);
            $table->string('currency', 3)->default('TND');
            $table->string('status', 30)->default('pending')->index();
            $table->string('provider', 30)->default('clictopay');

            // ClicToPay identifiers
            $table->string('gateway_order_id')->nullable()->unique();

            // Used to securely correlate return/fail callbacks
            $table->string('callback_token', 64)->unique();

            $table->text('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            // Useful for retry / history lookup
            $table->index(
                ['supabase_appointment_id', 'status'],
                'mobile_payments_appointment_status_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_payments');
    }
};
