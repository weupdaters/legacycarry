<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('work_orders')) {
            Schema::create('work_orders', function (Blueprint $table) {
                $table->id();
                $table->string('wo_number', 40)->unique();
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->foreignId('asset_id')->nullable()->constrained('facility_assets')->nullOnDelete();
                $table->foreignId('building_id')->nullable()->constrained('facility_buildings')->nullOnDelete();
                $table->foreignId('location_id')->nullable()->constrained('facility_locations')->nullOnDelete();
                $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
                $table->foreignId('checklist_log_id')->nullable()->constrained('asset_checklist_logs')->nullOnDelete();
                $table->foreignId('preventive_maintenance_id')->nullable()->constrained('preventive_maintenances')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->string('vendor_name', 150)->nullable();
                $table->string('vendor_phone', 40)->nullable();
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium');
                $table->enum('work_type', ['breakdown', 'preventive', 'inspection', 'installation', 'other'])->default('breakdown');
                $table->enum('status', ['open', 'assigned', 'in_progress', 'pending_verification', 'completed', 'cancelled'])->default('open');
                $table->string('before_photo')->nullable();
                $table->string('after_photo')->nullable();
                $table->json('spare_parts_used')->nullable(); // [{name, qty, unit_cost}]
                $table->decimal('labor_cost', 12, 2)->default(0);
                $table->decimal('parts_cost', 12, 2)->default(0);
                $table->decimal('total_cost', 12, 2)->default(0);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->text('resolution_notes')->nullable();
                $table->timestamps();

                $table->index(['society_id', 'status'], 'idx_wo_soc_status');
                $table->index(['assigned_to', 'status'], 'idx_wo_assignee_status');
                $table->index(['asset_id', 'status'], 'idx_wo_asset_status');
            });
        }

        if (!Schema::hasTable('work_order_logs')) {
            Schema::create('work_order_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_order_id')->constrained('work_orders')->onDelete('cascade');
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 60); // created, assigned, started, completed, verified, cancelled, updated
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index('work_order_id', 'idx_wo_logs_wo');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_logs');
        Schema::dropIfExists('work_orders');
    }
};
