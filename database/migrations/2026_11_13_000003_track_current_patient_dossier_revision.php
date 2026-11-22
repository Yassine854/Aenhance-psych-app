<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('patient_dossiers', function (Blueprint $table) {
            $table->unsignedBigInteger('current_revision_id')->nullable();
        });

        Schema::create('patient_dossier_revision_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_dossier_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision_version');
            $table->text('amendment_reason')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_dossier_revision_activations');
        Schema::table('patient_dossiers', function (Blueprint $table) {
            $table->dropColumn('current_revision_id');
        });
    }
};
