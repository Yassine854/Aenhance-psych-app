<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('patient_dossiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('psychologist_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('users')->restrictOnDelete();
            $table->uuid('clinical_id')->unique();
            $table->longText('content');
            $table->unsignedInteger('version')->default(0);
            $table->string('status')->default('draft');
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->unique(['psychologist_id', 'patient_id']);
        });
        Schema::create('patient_dossier_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_dossier_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->longText('content');
            $table->string('status');
            $table->text('amendment_reason')->nullable();
            $table->timestamp('created_at');
            $table->unique(['patient_dossier_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_dossier_revisions');
        Schema::dropIfExists('patient_dossiers');
    }
};
