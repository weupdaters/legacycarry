<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('facility_buildings')) {
            Schema::create('facility_buildings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->string('name', 150);
                $table->string('code', 50)->nullable();
                $table->string('building_type', 50)->default('residential_tower'); // residential_tower, commercial_block, common_area, utility_room, amenity_zone
                $table->unsignedInteger('floors_count')->default(1);
                $table->text('description')->nullable();
                $table->enum('status', ['active', 'inactive'])->default('active');
                $table->timestamps();

                $table->index(['society_id', 'status'], 'idx_fac_buildings_soc_status');
            });
        }

        if (!Schema::hasTable('facility_locations')) {
            Schema::create('facility_locations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
                $table->foreignId('building_id')->constrained('facility_buildings')->onDelete('cascade');
                $table->foreignId('flat_id')->nullable()->constrained('flats')->nullOnDelete();
                $table->string('name', 150); // e.g. Basement 1, Lift Lobby Floor 4, DG Room, Terrace
                $table->string('floor_number', 30)->nullable();
                $table->string('area_type', 50)->default('common_area'); // floor, lobby, basement, terrace, utility_room, park, pool, gym, gate, other
                $table->text('description')->nullable();
                $table->enum('status', ['active', 'inactive'])->default('active');
                $table->timestamps();

                $table->index(['society_id', 'building_id'], 'idx_fac_locations_soc_bld');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_locations');
        Schema::dropIfExists('facility_buildings');
    }
};
