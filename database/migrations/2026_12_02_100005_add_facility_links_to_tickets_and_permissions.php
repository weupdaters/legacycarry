<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tickets')) {
            Schema::table('tickets', function (Blueprint $table) {
                if (!Schema::hasColumn('tickets', 'building_id')) {
                    $table->foreignId('building_id')->nullable()->after('society_id')->constrained('facility_buildings')->nullOnDelete();
                }
                if (!Schema::hasColumn('tickets', 'location_id')) {
                    $table->foreignId('location_id')->nullable()->after('building_id')->constrained('facility_locations')->nullOnDelete();
                }
                if (!Schema::hasColumn('tickets', 'asset_id')) {
                    $table->foreignId('asset_id')->nullable()->after('location_id')->constrained('facility_assets')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('permissions')) {
            $permissions = [
                ['permission_code' => 'facility_index',               'module' => 'facility', 'name' => 'index',               'label' => 'View Facility Dashboard'],
                ['permission_code' => 'facility_building_manage',     'module' => 'facility', 'name' => 'building_manage',     'label' => 'Manage Buildings & Areas'],
                ['permission_code' => 'facility_asset_manage',        'module' => 'facility', 'name' => 'asset_manage',        'label' => 'Manage Assets & QR Codes'],
                ['permission_code' => 'facility_checklist_manage',    'module' => 'facility', 'name' => 'checklist_manage',    'label' => 'Manage Checklist Templates'],
                ['permission_code' => 'facility_checklist_submit',    'module' => 'facility', 'name' => 'checklist_submit',    'label' => 'Submit Asset Checklists'],
                ['permission_code' => 'facility_pm_manage',           'module' => 'facility', 'name' => 'pm_manage',           'label' => 'Manage Preventive Maintenance'],
                ['permission_code' => 'facility_work_order_manage',   'module' => 'facility', 'name' => 'work_order_manage',   'label' => 'Manage & Verify Work Orders'],
                ['permission_code' => 'facility_work_order_execute',  'module' => 'facility', 'name' => 'work_order_execute',  'label' => 'Execute Assigned Work Orders'],
                ['permission_code' => 'facility_reports',             'module' => 'facility', 'name' => 'reports',             'label' => 'View & Export Facility Reports'],
            ];

            foreach ($permissions as $p) {
                Permission::updateOrCreate(['permission_code' => $p['permission_code']], $p);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            Permission::where('module', 'facility')->delete();
        }

        if (Schema::hasTable('tickets')) {
            Schema::table('tickets', function (Blueprint $table) {
                if (Schema::hasColumn('tickets', 'asset_id')) {
                    $table->dropConstrainedForeignId('asset_id');
                }
                if (Schema::hasColumn('tickets', 'location_id')) {
                    $table->dropConstrainedForeignId('location_id');
                }
                if (Schema::hasColumn('tickets', 'building_id')) {
                    $table->dropConstrainedForeignId('building_id');
                }
            });
        }
    }
};
