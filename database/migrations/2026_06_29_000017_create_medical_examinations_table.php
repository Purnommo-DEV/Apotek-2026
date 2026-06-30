<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('medical_examinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('patient_visit_id')->nullable()->constrained('patient_visits')->nullOnDelete();
            $table->foreignId('patient_queue_id')->nullable()->constrained('patient_queues')->nullOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('examination_number', 100)->unique();
            $table->timestamp('examination_date')->index();
            $table->string('status', 30)->index();
            $table->text('subjective_complaint')->nullable();
            $table->text('subjective_disease_history')->nullable();
            $table->text('subjective_allergy_history')->nullable();
            $table->string('blood_pressure', 30)->nullable();
            $table->decimal('weight_kg', 8, 2)->nullable();
            $table->decimal('height_cm', 8, 2)->nullable();
            $table->decimal('temperature_celsius', 5, 2)->nullable();
            $table->unsignedSmallInteger('pulse_per_minute')->nullable();
            $table->unsignedSmallInteger('oxygen_saturation')->nullable();
            $table->unsignedSmallInteger('respiration_per_minute')->nullable();
            $table->text('assessment_diagnosis')->nullable();
            $table->string('icd_code', 30)->nullable();
            $table->string('icd_name', 255)->nullable();
            $table->text('plan_treatment')->nullable();
            $table->text('plan_education')->nullable();
            $table->text('plan_medication')->nullable();
            $table->text('plan_control')->nullable();
            $table->date('control_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'doctor_id', 'examination_date'], 'medical_examinations_scope_index');
            $table->index(['patient_id', 'examination_date']);
            $table->index(['status', 'examination_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medical_examinations');
    }
};
