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
        Schema::create('membership_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->unsignedInteger('min_points')->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('patient_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('membership_level_id')->constrained('membership_levels')->cascadeOnDelete();
            $table->string('member_number', 100)->unique();
            $table->date('registered_at')->index();
            $table->date('expired_at')->nullable()->index();
            $table->string('status', 30)->default('active')->index();
            $table->unsignedInteger('point_balance')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['patient_id', 'deleted_at'], 'patient_memberships_patient_active_unique');
            $table->index(['membership_level_id', 'status']);
        });

        Schema::create('membership_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('membership_level_id')->constrained('membership_levels')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('member_number', 100)->index();
            $table->string('status', 30)->index();
            $table->date('started_at')->index();
            $table->date('ended_at')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('membership_histories');
        Schema::dropIfExists('patient_memberships');
        Schema::dropIfExists('membership_levels');
    }
};
