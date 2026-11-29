<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['patient_profiles', 'psychologist_profiles'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->char('phone_country', 2)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['patient_profiles', 'psychologist_profiles'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('phone_country');
            });
        }
    }
};
