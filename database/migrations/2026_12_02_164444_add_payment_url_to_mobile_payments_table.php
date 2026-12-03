<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_payments', function (Blueprint $table) {
            $table->text('payment_url')->nullable()->after('gateway_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_payments', function (Blueprint $table) {
            $table->dropColumn('payment_url');
        });
    }
};