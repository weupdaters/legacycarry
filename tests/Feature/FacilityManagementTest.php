<?php

namespace Tests\Feature;

use App\Models\AssetChecklist;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\FacilityLocation;
use App\Models\Permission;
use App\Models\PreventiveMaintenance;
use App\Models\ResidentAssignment;
use App\Models\Setting;
use App\Models\Society;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FacilityManagementTest extends TestCase
{
    protected User $superAdmin;
    protected User $residentAdmin;
    protected User $staffUser;
    protected User $otherSocietyUser;
    protected Society $societyA;
    protected Society $societyB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        // Minimal base tables in SQLite :memory:
        foreach ([
            'work_order_logs', 'work_orders', 'preventive_maintenances',
            'asset_checklist_logs', 'asset_checklists', 'facility_assets',
            'facility_locations', 'facility_buildings', 'ticket_replies', 'tickets',
            'permission_user', 'permissions', 'resident_assignments', 'user_details',
            'flats', 'societies', 'notifications', 'user_notifications',
            'settings', 'withdrawals', 'users',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->unsignedBigInteger('user_society_id')->nullable();
            $table->string('role')->default('resident');
            $table->string('password');
            $table->string('avatar')->nullable();
            $table->string('fcm_token')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_active_endpoint')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('societies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('state_id')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            $table->string('pincode')->nullable();
            $table->timestamps();
        });

        Schema::create('flats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
            $table->string('building_no');
            $table->string('owner_name')->nullable();
            $table->string('status')->default('occupied');
            $table->timestamps();
        });

        Schema::create('resident_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
            $table->timestamps();
        });

        Schema::create('user_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->unsignedBigInteger('society_id')->nullable();
            $table->unsignedBigInteger('flat_id')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('permission_code')->unique();
            $table->string('module');
            $table->string('name');
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('permission_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('permission_id')->constrained('permissions')->onDelete('cascade');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('group')->default('general');
            $table->string('label')->nullable();
            $table->text('description')->nullable();
            $table->string('type')->default('text');
            $table->text('options')->nullable();
            $table->timestamps();
        });

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->unsignedBigInteger('sent_to')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('image')->nullable();
            $table->string('type')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });

        // Run ticket & facility migrations
        foreach ([
            database_path('migrations/2026_10_15_200000_create_tickets_table.php'),
            database_path('migrations/2026_12_02_100000_create_facility_buildings_and_locations_tables.php'),
            database_path('migrations/2026_12_02_100001_create_facility_assets_table.php'),
            database_path('migrations/2026_12_02_100002_create_asset_checklists_tables.php'),
            database_path('migrations/2026_12_02_100003_create_preventive_maintenances_table.php'),
            database_path('migrations/2026_12_02_100004_create_work_orders_tables.php'),
            database_path('migrations/2026_12_02_100005_add_facility_links_to_tickets_and_permissions.php'),
            database_path('migrations/2026_12_03_100000_restructure_facility_permissions_pattern.php'),
        ] as $migrationFile) {
            $migration = require $migrationFile;
            $migration->up();
        }

        Setting::create(['key' => 'site_name', 'value' => 'Legacy Carry', 'group' => 'general', 'label' => 'Site Name', 'type' => 'text']);

        $this->societyA = Society::create(['name' => 'Greenwood Heights']);
        $this->societyB = Society::create(['name' => 'Sunrise Residency']);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@test.com',
            'role' => 'super_admin',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);

        $this->residentAdmin = User::create([
            'name' => 'Society Admin A',
            'email' => 'resadmin@test.com',
            'user_society_id' => $this->societyA->id,
            'role' => 'resident',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);
        ResidentAssignment::create(['user_id' => $this->residentAdmin->id, 'society_id' => $this->societyA->id]);

        // Grant facility dashboard & work order CRUD permissions to residentAdmin
        $permIds = Permission::whereIn('permission_code', [
            'facility_dashboard_index',
            'work_order_index',
            'work_order_show',
            'work_order_create',
            'work_order_edit',
            'work_order_assign',
            'work_order_verify',
        ])->pluck('id');
        foreach ($permIds as $pid) {
            DB::table('permission_user')->insert(['user_id' => $this->residentAdmin->id, 'permission_id' => $pid]);
        }

        $this->staffUser = User::create([
            'name' => 'Electrician Ramesh',
            'email' => 'staff@test.com',
            'user_society_id' => $this->societyA->id,
            'role' => 'employee',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);

        $this->otherSocietyUser = User::create([
            'name' => 'Society B User',
            'email' => 'socb@test.com',
            'user_society_id' => $this->societyB->id,
            'role' => 'resident',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);
        ResidentAssignment::create(['user_id' => $this->otherSocietyUser->id, 'society_id' => $this->societyB->id]);
    }

    public function test_admin_can_manage_buildings_locations_assets_and_qr_downloads(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.facility.buildings.store'), [
                'society_id' => $this->societyA->id,
                'name' => 'Tower A',
                'code' => 'TWR-A',
                'building_type' => 'residential_tower',
                'floors_count' => 15,
            ])
            ->assertRedirect();

        $building = FacilityBuilding::where('name', 'Tower A')->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.facility.locations.store'), [
                'building_id' => $building->id,
                'name' => 'Basement 1 DG Room',
                'floor_number' => 'B1',
                'area_type' => 'utility_room',
            ])
            ->assertRedirect();

        $location = FacilityLocation::where('building_id', $building->id)->firstOrFail();

        $this->actingAs($this->superAdmin)
            ->post(route('admin.facility.assets.store'), [
                'society_id' => $this->societyA->id,
                'building_id' => $building->id,
                'location_id' => $location->id,
                'name' => 'Kirloskar DG Set 500KVA',
                'category' => 'dg_set',
                'brand' => 'Kirloskar',
                'serial_number' => 'KIR-500-991',
                'status' => 'active',
                'amc_vendor_name' => 'PowerCare Services',
                'amc_vendor_phone' => '9988776655',
            ])
            ->assertRedirect();

        $asset = FacilityAsset::where('name', 'Kirloskar DG Set 500KVA')->firstOrFail();
        $this->assertNotEmpty($asset->asset_code);
        $this->assertNotEmpty($asset->qr_token);

        // Verify dashboard, buildings, assets, checklists, PM, work-orders, print sheet, export, and SVG download
        $this->actingAs($this->superAdmin)->get(route('admin.facility.dashboard'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.buildings.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.assets.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.assets.create'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.assets.edit', $asset->id))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.assets.show', $asset->id))->assertOk()->assertSee($asset->asset_code);
        $this->actingAs($this->superAdmin)->get(route('admin.facility.assets.print-qr', ['society_id' => $this->societyA->id]))->assertOk()->assertSee($asset->name);
        $this->actingAs($this->superAdmin)->get(route('admin.facility.checklists.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.checklists.logs'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.pm.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.work-orders.index'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.export', ['type' => 'assets']))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.facility.export', ['type' => 'work_orders']))->assertOk();

        // Verify edit/update actions on building & location
        $this->actingAs($this->superAdmin)
            ->put(route('admin.facility.buildings.update', $building->id), [
                'name' => 'Tower A Updated',
                'code' => 'TWR-A1',
                'building_type' => 'residential_tower',
                'floors_count' => 16,
                'status' => 'active',
            ])->assertRedirect();
        $this->assertSame('Tower A Updated', $building->fresh()->name);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.facility.locations.update', $location->id), [
                'name' => 'Basement 1 Main DG Room',
                'floor_number' => 'B1',
                'area_type' => 'utility_room',
            ])->assertRedirect();
        $this->assertSame('Basement 1 Main DG Room', $location->fresh()->name);

        // Verify member portal dashboard & ticket create view with building/asset dropdowns
        $this->actingAs($this->residentAdmin, 'web')->get(route('member.facility.dashboard'))->assertOk();
        $this->actingAs($this->residentAdmin, 'web')->get(route('member.tickets.create'))->assertOk()->assertSee($asset->name);

        $svgResp = $this->actingAs($this->superAdmin)->get(route('admin.facility.assets.qr-download', $asset->id));
        $svgResp->assertOk();
        $this->assertStringContainsString('<svg', $svgResp->getContent());
    }

    public function test_mobile_api_qr_scan_and_critical_checklist_auto_creates_work_order(): void
    {
        $building = FacilityBuilding::create(['society_id' => $this->societyA->id, 'name' => 'Tower B', 'building_type' => 'residential_tower']);
        $asset = FacilityAsset::create([
            'society_id' => $this->societyA->id,
            'building_id' => $building->id,
            'asset_code' => 'AST-LIFT-1-XYZ1',
            'qr_token' => 'qr-token-lift-1',
            'name' => 'Passenger Lift #1',
            'category' => 'lift',
            'status' => 'active',
        ]);

        $checklist = AssetChecklist::create([
            'society_id' => $this->societyA->id,
            'category' => 'lift',
            'title' => 'Daily Lift Safety Check',
            'frequency' => 'daily',
            'items' => [
                ['key' => 'door_sensor', 'label' => 'Door Sensor Working', 'type' => 'boolean', 'required' => true],
                ['key' => 'fan_light', 'label' => 'Cabin Fan & Light OK', 'type' => 'boolean', 'required' => true],
            ],
            'requires_photo' => true,
            'requires_qr_scan' => true,
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->staffUser);

        // 1. Scan QR
        $scanResp = $this->postJson('/api/v1/facility/assets/scan', [
            'qr_payload' => 'LEGACY_ASSET:qr-token-lift-1',
        ]);
        $scanResp->assertOk()
            ->assertJsonPath('data.asset.id', $asset->id)
            ->assertJsonCount(1, 'data.checklists');

        // 2. Submitting without QR scan should be rejected (422)
        $this->postJson('/api/v1/facility/checklists/submit', [
            'asset_id' => $asset->id,
            'checklist_id' => $checklist->id,
            'responses' => ['door_sensor' => 'no', 'fan_light' => 'yes'],
            'qr_scanned' => false,
            'overall_status' => 'critical',
        ])->assertStatus(422);

        // 3. Submit with QR scan + live photo + critical status -> auto-creates WorkOrder
        $photo = UploadedFile::fake()->image('lift_fault.jpg');
        $submitResp = $this->post('/api/v1/facility/checklists/submit', [
            'asset_id' => $asset->id,
            'checklist_id' => $checklist->id,
            'responses' => json_encode(['door_sensor' => 'no', 'fan_light' => 'yes']),
            'qr_scanned' => 1,
            'overall_status' => 'critical',
            'notes' => 'Door sensor stuck open on 4th floor',
            'photo' => $photo,
        ], ['Accept' => 'application/json']);

        $submitResp->assertStatus(201);
        $this->assertDatabaseHas('asset_checklist_logs', [
            'asset_id' => $asset->id,
            'overall_status' => 'critical',
            'qr_scanned' => 1,
        ]);

        $wo = WorkOrder::where('asset_id', $asset->id)->first();
        $this->assertNotNull($wo);
        $this->assertSame('urgent', $wo->priority);
        $this->assertSame('under_maintenance', $asset->fresh()->status);

        // 4. Cross-society staff user cannot scan Society A asset (404), and plain resident gets 403
        $otherStaff = User::create([
            'name' => 'Society B Staff',
            'email' => 'staffb@test.com',
            'user_society_id' => $this->societyB->id,
            'role' => 'employee',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);
        Sanctum::actingAs($otherStaff);
        $this->postJson('/api/v1/facility/assets/scan', [
            'qr_payload' => 'LEGACY_ASSET:qr-token-lift-1',
        ])->assertStatus(404);

        Sanctum::actingAs($this->otherSocietyUser);
        $this->postJson('/api/v1/facility/assets/scan', [
            'qr_payload' => 'LEGACY_ASSET:qr-token-lift-1',
        ])->assertStatus(403);
    }

    public function test_preventive_maintenance_reminder_command_and_completion_cycle(): void
    {
        $asset = FacilityAsset::create([
            'society_id' => $this->societyA->id,
            'asset_code' => 'AST-PUMP-1-AB12',
            'qr_token' => 'qr-pump-1',
            'name' => 'Main Booster Water Pump',
            'category' => 'water_pump',
            'status' => 'active',
        ]);

        $pmDue = PreventiveMaintenance::create([
            'society_id' => $this->societyA->id,
            'asset_id' => $asset->id,
            'title' => 'Quarterly Pump Bearing Lubrication',
            'maintenance_type' => 'preventive',
            'frequency_days' => 90,
            'next_due_date' => now()->addDays(3)->toDateString(),
            'reminder_days_before' => 7,
            'assigned_to' => $this->staffUser->id,
            'estimated_cost' => 2500,
            'status' => 'scheduled',
        ]);

        $pmOverdue = PreventiveMaintenance::create([
            'society_id' => $this->societyA->id,
            'asset_id' => $asset->id,
            'title' => 'Annual Electrical Panel Megger Test',
            'maintenance_type' => 'statutory_inspection',
            'frequency_days' => 365,
            'next_due_date' => now()->subDays(2)->toDateString(),
            'reminder_days_before' => 7,
            'status' => 'scheduled',
        ]);

        Artisan::call('facility:send-pm-reminders');

        $this->assertSame('due_soon', $pmDue->fresh()->status);
        $this->assertSame('overdue', $pmOverdue->fresh()->status);
        $this->assertNotNull($pmDue->fresh()->last_reminded_at);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $this->staffUser->id,
            'type' => 'facility_pm_reminder',
        ]);

        // Mark due PM completed via web admin
        $this->actingAs($this->superAdmin)
            ->post(route('admin.facility.pm.complete', $pmDue->id), [
                'service_date' => now()->toDateString(),
                'actual_cost' => 2800,
                'notes' => 'Bearings greased and seal inspected',
                'log_work_order' => 1,
            ])
            ->assertRedirect();

        $pmDue->refresh();
        $this->assertSame('scheduled', $pmDue->status);
        $this->assertSame(now()->addDays(90)->toDateString(), $pmDue->next_due_date->format('Y-m-d'));
        $this->assertDatabaseHas('work_orders', [
            'preventive_maintenance_id' => $pmDue->id,
            'status' => 'completed',
            'total_cost' => 2800.00,
        ]);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.facility.pm.update', $pmDue->id), [
                'asset_id' => $asset->id,
                'title' => 'Quarterly Pump Bearing & Seal Check',
                'maintenance_type' => 'preventive',
                'frequency_days' => 90,
                'next_due_date' => now()->addDays(90)->toDateString(),
                'reminder_days_before' => 7,
                'estimated_cost' => 3000,
            ])->assertRedirect();
        $this->assertSame('Quarterly Pump Bearing & Seal Check', $pmDue->fresh()->title);
    }

    public function test_work_order_lifecycle_from_resident_ticket_auto_resolves_ticket_and_isolates_societies(): void
    {
        $building = FacilityBuilding::create(['society_id' => $this->societyA->id, 'name' => 'Tower C', 'building_type' => 'residential_tower']);
        $asset = FacilityAsset::create([
            'society_id' => $this->societyA->id,
            'building_id' => $building->id,
            'asset_code' => 'AST-FIRE-1-ZZ99',
            'qr_token' => 'qr-fire-1',
            'name' => 'Fire Hydrant Jockey Pump',
            'category' => 'fire_safety',
            'status' => 'active',
        ]);

        // Resident creates ticket linked to building & asset via API
        Sanctum::actingAs($this->residentAdmin);
        $ticketResp = $this->postJson('/api/v1/tickets', [
            'category' => 'Maintenance',
            'title' => 'Fire pump pressure alarm beeping',
            'description' => 'Pressure gauge dropping below threshold.',
            'priority' => 'high',
            'building_id' => $building->id,
            'asset_id' => $asset->id,
        ]);
        $ticketResp->assertStatus(201)->assertJsonPath('data.asset_id', $asset->id);

        $ticket = Ticket::firstOrFail();

        // Resident Admin converts ticket to Work Order via Member web portal
        $this->actingAs($this->residentAdmin, 'web')
            ->post(route('member.facility.work-orders.from-ticket', $ticket->id))
            ->assertRedirect();

        $wo = WorkOrder::where('ticket_id', $ticket->id)->firstOrFail();
        $this->assertSame('in_progress', $ticket->fresh()->status);
        $this->assertSame('under_maintenance', $asset->fresh()->status);

        // Resident Admin edits Work Order details via web portal
        $this->actingAs($this->residentAdmin, 'web')
            ->put(route('member.facility.work-orders.update', $wo->id), [
                'title' => 'Fire pump pressure alarm beeping (Urgent)',
                'priority' => 'urgent',
                'work_type' => 'breakdown',
                'asset_id' => $asset->id,
                'building_id' => $building->id,
            ])->assertRedirect();
        $this->assertSame('urgent', $wo->fresh()->priority);

        // Assign -> Start -> Complete (with spare parts) -> Verify via Staff & Admin APIs
        Sanctum::actingAs($this->residentAdmin);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/assign", [
            'assigned_to' => $this->staffUser->id,
            'vendor_name' => 'FireSafe India',
            'vendor_phone' => '9123456780',
        ])->assertOk();

        // Guard can see active vendor work order
        $this->getJson('/api/v1/facility/guard/vendor-work-orders')
            ->assertOk()
            ->assertJsonCount(1, 'data.active_vendor_work_orders');

        Sanctum::actingAs($this->staffUser);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/start")->assertOk();

        $afterPhoto = UploadedFile::fake()->image('pump_fixed.jpg');
        $this->post("/api/v1/facility/work-orders/{$wo->id}/complete", [
            'labor_cost' => 1500,
            'spare_parts_used' => json_encode([
                ['name' => 'Pressure Switch', 'qty' => 1, 'unit_cost' => 1200],
                ['name' => 'Gasket Seal', 'qty' => 2, 'unit_cost' => 150],
            ]),
            'resolution_notes' => 'Replaced pressure switch and seals.',
            'after_photo' => $afterPhoto,
        ], ['Accept' => 'application/json'])->assertOk();

        $wo->refresh();
        $this->assertSame('pending_verification', $wo->status);
        $this->assertEquals(1500.00, (float) $wo->parts_cost);
        $this->assertEquals(3000.00, (float) $wo->total_cost);

        // Resident Admin verifies & closes work order -> restores asset & resolves ticket
        $this->actingAs($this->residentAdmin, 'web')
            ->post(route('member.facility.work-orders.verify', $wo->id), [
                'resolution_notes' => 'Pressure verified normal at 7 bar.',
            ])
            ->assertRedirect();

        $this->assertSame('completed', $wo->fresh()->status);
        $this->assertSame('active', $asset->fresh()->status);
        $this->assertSame('resolved', $ticket->fresh()->status);

        // Society B resident cannot access Society A work order
        $this->actingAs($this->otherSocietyUser, 'web')
            ->get(route('member.facility.work-orders.show', $wo->id))
            ->assertStatus(403);
    }

    public function test_role_and_permission_enforcement_across_web_and_api(): void
    {
        $building = FacilityBuilding::create(['society_id' => $this->societyA->id, 'name' => 'Tower D', 'building_type' => 'residential_tower']);
        $asset = FacilityAsset::create([
            'society_id' => $this->societyA->id,
            'building_id' => $building->id,
            'asset_code' => 'AST-GEN-1-PERM',
            'qr_token' => 'qr-perm-1',
            'name' => 'Backup Generator',
            'category' => 'dg_set',
            'status' => 'active',
        ]);
        $wo = WorkOrder::create([
            'wo_number' => 'WO-PERM-001',
            'society_id' => $this->societyA->id,
            'asset_id' => $asset->id,
            'title' => 'Check oil pressure',
            'priority' => 'medium',
            'work_type' => 'breakdown',
            'status' => 'open',
            'created_by' => $this->superAdmin->id,
        ]);

        // 1. Plain resident without facility_* permissions
        $plainResident = User::create([
            'name' => 'Plain Resident',
            'email' => 'plain@test.com',
            'user_society_id' => $this->societyA->id,
            'role' => 'resident',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);
        ResidentAssignment::create(['user_id' => $plainResident->id, 'society_id' => $this->societyA->id]);

        // Blocked from Member Facility Web
        $this->actingAs($plainResident, 'web')->get(route('member.facility.dashboard'))->assertStatus(403);

        // Allowed to fetch buildings for ticket dropdown, blocked from staff/admin APIs
        Sanctum::actingAs($plainResident);
        $this->getJson('/api/v1/facility/buildings')->assertOk();
        $this->postJson('/api/v1/facility/work-orders', ['title' => 'Unauthorized WO'])->assertStatus(403);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/verify")->assertStatus(403);
        $this->getJson('/api/v1/facility/guard/vendor-work-orders')->assertStatus(403);

        // 2. Staff user (employee) can start/complete work orders, but cannot assign or verify
        Sanctum::actingAs($this->staffUser);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/assign", ['assigned_to' => $this->staffUser->id])->assertStatus(403);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/verify")->assertStatus(403);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/start")->assertOk();

        // 3. Guard user can verify vendor entries, but cannot verify/close work orders
        $guardUser = User::create([
            'name' => 'Main Gate Guard',
            'email' => 'guard@test.com',
            'user_society_id' => $this->societyA->id,
            'role' => 'guard',
            'is_active' => true,
            'password' => Hash::make('secret'),
        ]);
        Sanctum::actingAs($guardUser);
        $this->getJson('/api/v1/facility/guard/vendor-work-orders')->assertOk();
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/verify")->assertStatus(403);

        // 4. Resident Admin with ONLY facility_dashboard + work_order permissions cannot create Buildings
        $this->actingAs($this->residentAdmin, 'web')
            ->post(route('member.facility.buildings.store'), [
                'name' => 'Blocked Tower',
                'building_type' => 'residential_tower',
            ])->assertStatus(403);

        // 5. Assign Permissions page displays all 6 module rows cleanly
        $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.permissions.edit', $this->residentAdmin->id))
            ->assertOk()
            ->assertSee('Facility Dashboard')
            ->assertSee('Facility Building')
            ->assertSee('Facility Asset')
            ->assertSee('Facility Checklist')
            ->assertSee('Preventive Maintenance')
            ->assertSee('Work Order');
    }
}
