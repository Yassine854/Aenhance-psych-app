<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('registration_appointment_id')->nullable()->unique();
            $table->string('merchant_order_number', 32)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('mobile_payments', function (Blueprint $table) {
            $table->dropUnique(['registration_appointment_id']);
            $table->dropUnique(['merchant_order_number']);
            $table->dropColumn(['registration_appointment_id', 'merchant_order_number']);
        });
    }
};
