<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        // Remove legacy grouped 'facility' module permissions if present
        $oldIds = Permission::where('module', 'facility')->pluck('id');
        if ($oldIds->isNotEmpty()) {
            if (Schema::hasTable('permission_user')) {
                DB::table('permission_user')->whereIn('permission_id', $oldIds)->delete();
            }
            Permission::whereIn('id', $oldIds)->delete();
        }

        $permissions = [
            // 1. Facility Dashboard
            ['permission_code' => 'facility_dashboard_show',   'module' => 'facility_dashboard', 'name' => 'show',   'label' => 'Show'],
            ['permission_code' => 'facility_dashboard_index',  'module' => 'facility_dashboard', 'name' => 'index',  'label' => 'Index'],
            ['permission_code' => 'facility_dashboard_export', 'module' => 'facility_dashboard', 'name' => 'export', 'label' => 'Export Reports'],

            // 2. Facility Building
            ['permission_code' => 'facility_building_show',   'module' => 'facility_building', 'name' => 'show',   'label' => 'Show'],
            ['permission_code' => 'facility_building_index',  'module' => 'facility_building', 'name' => 'index',  'label' => 'Index'],
            ['permission_code' => 'facility_building_create', 'module' => 'facility_building', 'name' => 'create', 'label' => 'Create'],
            ['permission_code' => 'facility_building_edit',   'module' => 'facility_building', 'name' => 'edit',   'label' => 'Edit'],
            ['permission_code' => 'facility_building_delete', 'module' => 'facility_building', 'name' => 'delete', 'label' => 'Delete'],

            // 3. Facility Asset
            ['permission_code' => 'facility_asset_show',   'module' => 'facility_asset', 'name' => 'show',   'label' => 'Show'],
            ['permission_code' => 'facility_asset_index',  'module' => 'facility_asset', 'name' => 'index',  'label' => 'Index'],
            ['permission_code' => 'facility_asset_create', 'module' => 'facility_asset', 'name' => 'create', 'label' => 'Create'],
            ['permission_code' => 'facility_asset_edit',   'module' => 'facility_asset', 'name' => 'edit',   'label' => 'Edit'],
            ['permission_code' => 'facility_asset_delete', 'module' => 'facility_asset', 'name' => 'delete', 'label' => 'Delete'],
            ['permission_code' => 'facility_asset_qr',     'module' => 'facility_asset', 'name' => 'qr',     'label' => 'QR Print / Regenerate'],

            // 4. Facility Checklist
            ['permission_code' => 'facility_checklist_show',   'module' => 'facility_checklist', 'name' => 'show',   'label' => 'Show'],
            ['permission_code' => 'facility_checklist_index',  'module' => 'facility_checklist', 'name' => 'index',  'label' => 'Index'],
            ['permission_code' => 'facility_checklist_create', 'module' => 'facility_checklist', 'name' => 'create', 'label' => 'Create'],
            ['permission_code' => 'facility_checklist_edit',   'module' => 'facility_checklist', 'name' => 'edit',   'label' => 'Edit'],
            ['permission_code' => 'facility_checklist_delete', 'module' => 'facility_checklist', 'name' => 'delete', 'label' => 'Delete'],
            ['permission_code' => 'facility_checklist_submit', 'module' => 'facility_checklist', 'name' => 'submit', 'label' => 'Submit Inspection'],
            ['permission_code' => 'facility_checklist_logs',   'module' => 'facility_checklist', 'name' => 'logs',   'label' => 'View Inspection Logs'],

            // 5. Preventive Maintenance
            ['permission_code' => 'preventive_maintenance_show',     'module' => 'preventive_maintenance', 'name' => 'show',     'label' => 'Show'],
            ['permission_code' => 'preventive_maintenance_index',    'module' => 'preventive_maintenance', 'name' => 'index',    'label' => 'Index'],
            ['permission_code' => 'preventive_maintenance_create',   'module' => 'preventive_maintenance', 'name' => 'create',   'label' => 'Create'],
            ['permission_code' => 'preventive_maintenance_edit',     'module' => 'preventive_maintenance', 'name' => 'edit',     'label' => 'Edit'],
            ['permission_code' => 'preventive_maintenance_delete',   'module' => 'preventive_maintenance', 'name' => 'delete',   'label' => 'Delete'],
            ['permission_code' => 'preventive_maintenance_complete', 'module' => 'preventive_maintenance', 'name' => 'complete', 'label' => 'Mark Complete'],
            ['permission_code' => 'preventive_maintenance_remind',   'module' => 'preventive_maintenance', 'name' => 'remind',   'label' => 'Send Reminders'],

            // 6. Work Order
            ['permission_code' => 'work_order_show',    'module' => 'work_order', 'name' => 'show',    'label' => 'Show'],
            ['permission_code' => 'work_order_index',   'module' => 'work_order', 'name' => 'index',   'label' => 'Index'],
            ['permission_code' => 'work_order_create',  'module' => 'work_order', 'name' => 'create',  'label' => 'Create'],
            ['permission_code' => 'work_order_edit',    'module' => 'work_order', 'name' => 'edit',    'label' => 'Edit'],
            ['permission_code' => 'work_order_delete',  'module' => 'work_order', 'name' => 'delete',  'label' => 'Cancel / Delete'],
            ['permission_code' => 'work_order_assign',  'module' => 'work_order', 'name' => 'assign',  'label' => 'Assign Staff / Vendor'],
            ['permission_code' => 'work_order_execute', 'module' => 'work_order', 'name' => 'execute', 'label' => 'Start / Complete Work'],
            ['permission_code' => 'work_order_verify',  'module' => 'work_order', 'name' => 'verify',  'label' => 'Verify & Close'],
        ];

        foreach ($permissions as $p) {
            Permission::updateOrCreate(['permission_code' => $p['permission_code']], $p);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        Permission::whereIn('module', [
            'facility_dashboard',
            'facility_building',
            'facility_asset',
            'facility_checklist',
            'preventive_maintenance',
            'work_order',
        ])->delete();
    }
};
