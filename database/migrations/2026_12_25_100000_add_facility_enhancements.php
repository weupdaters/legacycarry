<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('facility_asset_categories')) {
            Schema::create('facility_asset_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('society_id')->nullable()->constrained('societies')->onDelete('cascade');
                $table->string('slug', 60);
                $table->string('name', 120);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['society_id', 'slug'], 'uniq_fac_cat_soc_slug');
            });

            $defaults = [
                'lift'           => 'Lift / Elevator',
                'dg_set'         => 'DG Set / Generator',
                'water_pump'     => 'Water Pump / Motor',
                'stp'            => 'STP / Water Treatment',
                'fire_safety'    => 'Fire Safety System',
                'hvac'           => 'HVAC / Chiller / AC',
                'transformer'    => 'Transformer / Electrical Panel',
                'gym_equipment'  => 'Gym Equipment',
                'pool_equipment' => 'Pool Filtration / Pump',
                'cctv'           => 'CCTV / Security System',
                'solar'          => 'Solar Power System',
                'other'          => 'Other Equipment',
            ];

            $now = now();
            $rows = [];
            foreach ($defaults as $slug => $name) {
                $rows[] = [
                    'society_id' => null,
                    'slug'       => $slug,
                    'name'       => $name,
                    'is_active'  => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('facility_asset_categories')->insert($rows);
        }

        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('work_orders', 'is_payable')) {
                    $table->boolean('is_payable')->default(false)->after('total_cost');
                }
                if (!Schema::hasColumn('work_orders', 'payout_amount')) {
                    $table->decimal('payout_amount', 12, 2)->nullable()->after('is_payable');
                }
                if (!Schema::hasColumn('work_orders', 'payout_payment_id')) {
                    $table->unsignedBigInteger('payout_payment_id')->nullable()->after('payout_amount');
                }
            });
        }

        if (Schema::hasTable('asset_checklists')) {
            Schema::table('asset_checklists', function (Blueprint $table) {
                if (!Schema::hasColumn('asset_checklists', 'assigned_to')) {
                    $table->foreignId('assigned_to')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asset_checklists') && Schema::hasColumn('asset_checklists', 'assigned_to')) {
            Schema::table('asset_checklists', function (Blueprint $table) {
                $table->dropConstrainedForeignId('assigned_to');
            });
        }

        if (Schema::hasTable('work_orders')) {
            Schema::table('work_orders', function (Blueprint $table) {
                foreach (['payout_payment_id', 'payout_amount', 'is_payable'] as $col) {
                    if (Schema::hasColumn('work_orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('facility_asset_categories');
    }
};
