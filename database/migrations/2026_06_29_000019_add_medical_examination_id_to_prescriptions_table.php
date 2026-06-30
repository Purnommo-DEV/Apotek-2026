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
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->foreignId('medical_examination_id')
                ->nullable()
                ->after('patient_visit_id')
                ->constrained('medical_examinations')
                ->nullOnDelete();

            $table->index(['medical_examination_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropForeign(['medical_examination_id']);
            $table->dropIndex(['medical_examination_id', 'status']);
            $table->dropColumn('medical_examination_id');
        });
    }
};
