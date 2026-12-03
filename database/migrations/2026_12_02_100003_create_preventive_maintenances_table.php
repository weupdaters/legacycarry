<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('preventive_maintenances')) {
            Schema::create('preventive_maintenances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->foreignId('asset_id')->constrained('facility_assets')->onDelete('cascade');
                $table->string('title', 200);
                $table->text('description')->nullable();
                $table->enum('maintenance_type', ['preventive', 'amc_service', 'statutory_inspection', 'calibration'])->default('preventive');
                $table->unsignedInteger('frequency_days')->default(30);
                $table->date('last_service_date')->nullable();
                $table->date('next_due_date');
                $table->unsignedInteger('reminder_days_before')->default(7);
                $table->string('vendor_name', 150)->nullable();
                $table->string('vendor_phone', 40)->nullable();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('estimated_cost', 12, 2)->nullable();
                $table->enum('status', ['scheduled', 'due_soon', 'overdue', 'completed', 'paused'])->default('scheduled');
                $table->timestamp('last_reminded_at')->nullable();
                $table->timestamps();

                $table->index(['society_id', 'status'], 'idx_pm_soc_status');
                $table->index(['next_due_date', 'status'], 'idx_pm_due_status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('preventive_maintenances');
    }
};
