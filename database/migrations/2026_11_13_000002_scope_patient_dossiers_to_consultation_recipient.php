<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('patient_dossiers', function (Blueprint $table) {
            $table->string('recipient_key', 64)->default('self');
            $table->index('psychologist_id', 'patient_dossiers_psychologist_index');
            $table->dropUnique(['psychologist_id', 'patient_id']);
            $table->unique(['psychologist_id', 'patient_id', 'recipient_key'], 'patient_dossiers_recipient_unique');
        });
        DB::table('patient_dossiers')->where('status', 'draft')->update(['status' => 'saved']);
        // Previous revision snapshots remain unchanged for traceability.
    }

    public function down(): void
    {
        // Reverting cannot safely combine clinical records belonging to different people.
        if (DB::table('patient_dossiers')->where('recipient_key', '!=', 'self')->exists()) {
            throw new RuntimeException('Recipient records exist. Restore from a verified backup instead of merging different patients.');
        }
        Schema::table('patient_dossiers', function (Blueprint $table) {
            $table->dropUnique('patient_dossiers_recipient_unique');
            $table->dropColumn('recipient_key');
            $table->unique(['psychologist_id', 'patient_id']);
        });
    }
};
