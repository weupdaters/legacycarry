<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('facility_assets')) {
            Schema::create('facility_assets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->foreignId('building_id')->nullable()->constrained('facility_buildings')->nullOnDelete();
                $table->foreignId('location_id')->nullable()->constrained('facility_locations')->nullOnDelete();
                $table->string('asset_code', 60)->unique();
                $table->string('qr_token', 100)->unique();
                $table->string('name', 200);
                $table->string('category', 60)->default('other'); // lift, dg_set, water_pump, stp, fire_safety, hvac, transformer, gym_equipment, pool_equipment, cctv, solar, other
                $table->string('brand', 100)->nullable();
                $table->string('model_number', 100)->nullable();
                $table->string('serial_number', 120)->nullable();
                $table->date('purchase_date')->nullable();
                $table->decimal('purchase_cost', 12, 2)->nullable();
                $table->date('warranty_expiry')->nullable();
                $table->string('amc_vendor_name', 150)->nullable();
                $table->string('amc_vendor_phone', 40)->nullable();
                $table->string('amc_vendor_email', 150)->nullable();
                $table->date('amc_start_date')->nullable();
                $table->date('amc_end_date')->nullable();
                $table->enum('status', ['active', 'under_maintenance', 'out_of_service', 'retired'])->default('active');
                $table->string('invoice_path')->nullable();
                $table->string('photo_path')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['society_id', 'status'], 'idx_fac_assets_soc_status');
                $table->index(['society_id', 'category'], 'idx_fac_assets_soc_cat');
                $table->index(['building_id', 'location_id'], 'idx_fac_assets_bld_loc');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_assets');
    }
};
