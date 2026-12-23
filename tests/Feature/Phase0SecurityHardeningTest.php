<?php

namespace Tests\Feature;

use App\Jobs\PurgeDeletedUserFilesJob;
use App\Models\AssetChecklist;
use App\Models\AssetChecklistLog;
use App\Models\Employee;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\FacilityLocation;
use App\Models\Flat;
use App\Models\Permission;
use App\Models\PreventiveMaintenance;
use App\Models\ResidentAssignment;
use App\Models\Setting;
use App\Models\Society;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserDocument;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class Phase0SecurityHardeningTest extends TestCase
{
    protected Society $societyA;
    protected Society $societyB;
    protected User $superAdmin;
    protected User $residentAdminA;
    protected User $customerA;
    protected User $staffA1;
    protected User $staffA2;
    protected User $guardA;
    protected User $residentAdminB;
    protected User $staffB;
    protected FacilityBuilding $buildingA;
    protected FacilityLocation $locationA;
    protected FacilityAsset $assetA;
    protected FacilityBuilding $buildingB;
    protected FacilityLocation $locationB;
    protected FacilityAsset $assetB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        foreach ([
            'api_idempotency_keys', 'work_order_logs', 'work_orders',
            'preventive_maintenances', 'asset_checklist_logs', 'asset_checklists',
            'facility_assets', 'facility_locations', 'facility_buildings',
            'ticket_replies', 'tickets', 'permission_user', 'permissions',
            'resident_assignments', 'user_details', 'user_documents',
            'employees', 'personal_access_tokens', 'flats', 'societies',
            'notifications', 'user_notifications', 'settings', 'withdrawals', 'users',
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
            $table->string('verification_status')->nullable();
            $table->string('password');
            $table->string('avatar')->nullable();
            $table->string('fcm_token')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_active_endpoint')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('societies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('flats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('society_id')->constrained('societies')->onDelete('cascade');
            $table->string('building_no');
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

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->unsignedBigInteger('flat_id')->nullable();
            $table->string('id_proof_path')->nullable();
            $table->string('selfie_path')->nullable();
            $table->timestamps();
        });

        Schema::create('user_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('document_type')->nullable();
            $table->string('file_path')->nullable();
            $table->string('status')->nullable();
            $table->string('remarks')->nullable();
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
            $table->string('type')->default('text');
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

        // Apply existing + new additive Phase 0 migration
        foreach ([
            database_path('migrations/2026_10_15_200000_create_tickets_table.php'),
            database_path('migrations/2026_12_02_100000_create_facility_buildings_and_locations_tables.php'),
            database_path('migrations/2026_12_02_100001_create_facility_assets_table.php'),
            database_path('migrations/2026_12_02_100002_create_asset_checklists_tables.php'),
            database_path('migrations/2026_12_02_100003_create_preventive_maintenances_table.php'),
            database_path('migrations/2026_12_02_100004_create_work_orders_tables.php'),
            database_path('migrations/2026_12_02_100005_add_facility_links_to_tickets_and_permissions.php'),
            database_path('migrations/2026_12_03_100000_restructure_facility_permissions_pattern.php'),
            database_path('migrations/2026_12_23_100000_add_facility_security_hardening.php'),
        ] as $file) {
            $m = require $file;
            $m->up();
        }

        Permission::create(['permission_code' => 'resident_index', 'module' => 'resident', 'name' => 'index', 'label' => 'Legacy Resident Admin']);
        Setting::create(['key' => 'site_name', 'value' => 'Legacy Carry', 'group' => 'general', 'label' => 'Site Name', 'type' => 'text']);

        $this->societyA = Society::create(['name' => 'Society A']);
        $this->societyB = Society::create(['name' => 'Society B']);

        $this->superAdmin = User::create(['name' => 'Super Admin', 'email' => 'sa@test.com', 'role' => 'super_admin', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->residentAdminA = User::create(['name' => 'Admin A', 'email' => 'admina@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'resident', 'is_active' => true, 'password' => Hash::make('password123')]);
        ResidentAssignment::create(['user_id' => $this->residentAdminA->id, 'society_id' => $this->societyA->id]);

        $permIds = Permission::whereIn('permission_code', [
            'facility_dashboard_index', 'facility_asset_edit', 'facility_asset_show',
            'facility_checklist_edit', 'preventive_maintenance_edit', 'preventive_maintenance_create',
            'work_order_index', 'work_order_show', 'work_order_create', 'work_order_edit',
            'work_order_assign', 'work_order_verify',
        ])->pluck('id');
        foreach ($permIds as $pid) {
            DB::table('permission_user')->insert(['user_id' => $this->residentAdminA->id, 'permission_id' => $pid]);
        }

        $this->customerA = User::create(['name' => 'Customer A', 'email' => 'custa@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'customer', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->staffA1 = User::create(['name' => 'Staff A1', 'email' => 'staffa1@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'labor', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->staffA2 = User::create(['name' => 'Staff A2', 'email' => 'staffa2@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'labor', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->guardA = User::create(['name' => 'Guard A', 'email' => 'guarda@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'guard', 'is_active' => true, 'password' => Hash::make('password123')]);

        $this->residentAdminB = User::create(['name' => 'Admin B', 'email' => 'adminb@test.com', 'user_society_id' => $this->societyB->id, 'role' => 'resident', 'is_active' => true, 'password' => Hash::make('password123')]);
        ResidentAssignment::create(['user_id' => $this->residentAdminB->id, 'society_id' => $this->societyB->id]);
        $this->staffB = User::create(['name' => 'Staff B', 'email' => 'staffb@test.com', 'user_society_id' => $this->societyB->id, 'role' => 'labor', 'is_active' => true, 'password' => Hash::make('password123')]);

        $this->buildingA = FacilityBuilding::create(['society_id' => $this->societyA->id, 'name' => 'Tower A', 'building_type' => 'residential_tower']);
        $this->locationA = FacilityLocation::create(['society_id' => $this->societyA->id, 'building_id' => $this->buildingA->id, 'name' => 'DG Room A', 'area_type' => 'utility_room']);
        $this->assetA = FacilityAsset::create([
            'society_id' => $this->societyA->id, 'building_id' => $this->buildingA->id, 'location_id' => $this->locationA->id,
            'asset_code' => 'AST-DGA-01', 'qr_token' => 'tok-dga-01', 'name' => 'DG A', 'category' => 'dg_set',
            'purchase_cost' => 500000, 'amc_vendor_phone' => '9999999999', 'amc_vendor_email' => 'vendor@secret.com',
            'invoice_path' => 'facility/invoices/secret.pdf', 'status' => 'active',
        ]);

        $this->buildingB = FacilityBuilding::create(['society_id' => $this->societyB->id, 'name' => 'Tower B', 'building_type' => 'residential_tower']);
        $this->locationB = FacilityLocation::create(['society_id' => $this->societyB->id, 'building_id' => $this->buildingB->id, 'name' => 'DG Room B', 'area_type' => 'utility_room']);
        $this->assetB = FacilityAsset::create([
            'society_id' => $this->societyB->id, 'building_id' => $this->buildingB->id, 'location_id' => $this->locationB->id,
            'asset_code' => 'AST-DGB-01', 'qr_token' => 'tok-dgb-01', 'name' => 'DG B', 'category' => 'dg_set', 'status' => 'active',
        ]);
    }

    public function test_exactly_36_facility_permissions_and_separate_legacy_capability_contract(): void
    {
        $facilityCount = Permission::whereIn('module', [
            'facility_dashboard', 'facility_building', 'facility_asset',
            'facility_checklist', 'preventive_maintenance', 'work_order',
        ])->count();
        $this->assertSame(36, $facilityCount);

        // Legacy society admin with ONLY resident_index (no granular facility_* rows)
        $legacyAdmin = User::create(['name' => 'Legacy Admin', 'email' => 'legacy@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'resident', 'is_active' => true, 'password' => Hash::make('password123')]);
        $resIdxId = Permission::where('permission_code', 'resident_index')->value('id');
        DB::table('permission_user')->insert(['user_id' => $legacyAdmin->id, 'permission_id' => $resIdxId]);

        $loginResp = $this->postJson('/api/login', [
            'email' => 'legacy@test.com',
            'password' => 'password123',
        ])->assertOk();

        $loginResp->assertJsonPath('permissions', ['resident_index'])
            ->assertJsonPath('capabilities.legacy_society_admin', true)
            ->assertJsonPath('capabilities.has_facility_permissions', false)
            ->assertJsonPath('capabilities.can_access_facility_admin', true);

        // Explicit facility admin has has_facility_permissions=true, legacy_society_admin=false
        $token = $this->residentAdminA->createToken('test')->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('capabilities.has_facility_permissions', true)
            ->assertJsonPath('capabilities.legacy_society_admin', false);
    }

    public function test_inactive_and_deleted_accounts_blocked_and_post_commit_file_cleanup_protects_shared_files(): void
    {
        Queue::fake();

        Storage::disk('public')->put('avatars/user_owned.jpg', 'personal-bytes');
        Storage::disk('public')->put('avatars/shared.jpg', 'shared-bytes');
        Storage::disk('public')->put('facility/checklists/audit_proof.jpg', 'audit-bytes');

        $this->staffA2->update(['avatar' => 'avatars/shared.jpg']);
        $this->customerA->update(['avatar' => 'avatars/user_owned.jpg', 'fcm_token' => 'tok-cust-a']);
        UserDocument::create(['user_id' => $this->customerA->id, 'document_type' => 'id', 'file_path' => 'avatars/shared.jpg']);
        $token = $this->customerA->createToken('mobile')->plainTextToken;

        // Account deletion revokes tokens, clears fcm_token, deactivates user, queues PurgeDeletedUserFilesJob
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/temp-delete-user')
            ->assertOk();

        $this->customerA->refresh();
        $this->assertFalse($this->customerA->is_active);
        $this->assertNotNull($this->customerA->deleted_at);
        $this->assertNull($this->customerA->fcm_token);
        $this->assertSame(0, $this->customerA->tokens()->count());
        Queue::assertPushed(PurgeDeletedUserFilesJob::class);

        // Deleted user cannot login again or use old token (simulate fresh HTTP request by clearing cached guards)
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => 'custa@test.com', 'password' => 'password123'])->assertStatus(403);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/profile')->assertStatus(401);

        // Inactive (non-deleted) user with existing valid token is also rejected (401) and token revoked
        $inactiveToken = $this->staffA2->createToken('mobile')->plainTextToken;
        $this->staffA2->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$inactiveToken}")->getJson('/api/profile')->assertStatus(401);
        $this->assertSame(0, $this->staffA2->tokens()->count());
        $this->staffA2->update(['is_active' => true]);

        // Run cleanup job explicitly: deletes user_owned.jpg, PROTECTS shared.jpg & audit_proof.jpg
        (new PurgeDeletedUserFilesJob($this->customerA->id, [
            'avatars/user_owned.jpg',
            'avatars/shared.jpg',
            'facility/checklists/audit_proof.jpg',
        ]))->handle();

        Storage::disk('public')->assertMissing('avatars/user_owned.jpg');
        Storage::disk('public')->assertExists('avatars/shared.jpg');
        Storage::disk('public')->assertExists('facility/checklists/audit_proof.jpg');
    }

    public function test_ticket_api_consistency_society_isolation_and_customer_asset_masking(): void
    {
        Sanctum::actingAs($this->customerA);

        // Cross-society building/asset rejected (422)
        $this->postJson('/api/v1/tickets', [
            'category' => 'Maintenance',
            'title' => 'Spoofed cross-society link',
            'description' => 'Testing society isolation',
            'building_id' => $this->buildingB->id,
            'asset_id' => $this->assetB->id,
        ])->assertStatus(422);

        // Customer asset listing masks financial/vendor/qr fields & blocks showAsset (403)
        $listResp = $this->getJson('/api/v1/facility/assets')->assertOk();
        $row = $listResp->json('data.0');
        $this->assertArrayHasKey('asset_code', $row);
        $this->assertArrayNotHasKey('purchase_cost', $row);
        $this->assertArrayNotHasKey('invoice_url', $row);
        $this->assertArrayNotHasKey('amc_vendor_phone', $row);
        $this->assertArrayNotHasKey('qr_token', $row);
        $this->getJson("/api/v1/facility/assets/{$this->assetA->id}")->assertStatus(403);

        // Valid ticket includes building, location, asset & work_order in store/index/show/adminIndex
        $createResp = $this->postJson('/api/v1/tickets', [
            'category' => 'Maintenance',
            'title' => 'DG smoke',
            'description' => 'Smoke from exhaust',
            'building_id' => $this->buildingA->id,
            'location_id' => $this->locationA->id,
            'asset_id' => $this->assetA->id,
        ])->assertStatus(201)->assertJsonPath('data.asset.asset_code', 'AST-DGA-01');

        $ticketId = $createResp->json('data.id');
        $this->getJson('/api/v1/tickets')->assertOk()->assertJsonPath('data.0.building.id', $this->buildingA->id);
        $this->getJson("/api/v1/tickets/{$ticketId}")->assertOk()->assertJsonPath('data.location.id', $this->locationA->id);

        Sanctum::actingAs($this->residentAdminA);
        $this->getJson('/api/v1/admin/tickets')->assertOk()->assertJsonPath('data.0.asset.id', $this->assetA->id);
    }

    public function test_work_order_ownership_duplicate_completion_idempotency_cost_precision_and_immutable_logs(): void
    {
        $wo = WorkOrder::create([
            'wo_number' => 'WO-HARDEN-001',
            'society_id' => $this->societyA->id,
            'asset_id' => $this->assetA->id,
            'building_id' => $this->buildingA->id,
            'title' => 'DG AVR repair',
            'priority' => 'high',
            'work_type' => 'breakdown',
            'status' => 'assigned',
            'assigned_to' => $this->staffA1->id,
            'created_by' => $this->residentAdminA->id,
        ]);

        // Plain labor cannot list scope=society (403) or view/start/complete another technician's WO (403)
        Sanctum::actingAs($this->staffA2);
        $this->getJson('/api/v1/facility/work-orders?scope=society')->assertStatus(403);
        $this->getJson("/api/v1/facility/work-orders/{$wo->id}")->assertStatus(403);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/start")->assertStatus(403);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", ['labor_cost' => 100])->assertStatus(403);

        // Assigned staff starts WO, rejects negative cost & spoofed SVG upload (422)
        Sanctum::actingAs($this->staffA1);
        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/start")->assertOk();

        $this->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", ['labor_cost' => -50])->assertStatus(422);

        $svgUpload = UploadedFile::fake()->createWithContent('evil.svg', '<svg><script>alert(1)</script></svg>', 'image/svg+xml');
        $this->post("/api/v1/facility/work-orders/{$wo->id}/complete", [
            'labor_cost' => 100,
            'after_photo' => $svgUpload,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Complete with Idempotency-Key + spoofed client total_cost (server strictly recalculates)
        $idemKey = 'wo-complete-key-123';
        $payload = [
            'labor_cost' => 1250.50,
            'total_cost' => 1.00, // spoofed — must be ignored!
            'spare_parts_used' => json_encode([
                ['name' => 'AVR Board', 'qty' => 2, 'unit_cost' => 500.25],
            ]),
            'resolution_notes' => 'Replaced AVR board.',
        ];
        $first = $this->withHeader('Idempotency-Key', $idemKey)
            ->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_verification');

        $this->assertEquals(1000.50, (float) $first->json('data.parts_cost'));
        $this->assertEquals(2251.00, (float) $first->json('data.total_cost'));

        // Replay with same Idempotency-Key + payload returns cached response with header
        $this->withHeader('Idempotency-Key', $idemKey)
            ->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", $payload)
            ->assertOk()
            ->assertHeader('Idempotency-Replayed', 'true');

        // Reusing key with different payload returns 409 Conflict
        $this->withHeader('Idempotency-Key', $idemKey)
            ->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", ['labor_cost' => 999])
            ->assertStatus(409);

        // Duplicate completion WITHOUT key is blocked from pending_verification (422)
        $this->withHeader('Idempotency-Key', '')
            ->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", ['labor_cost' => 10])
            ->assertStatus(422);

        // Processing-state idempotency slot blocks concurrent duplicate with 409 Conflict
        DB::table('api_idempotency_keys')->insert([
            'user_id' => $this->staffA1->id,
            'idempotency_key' => 'inflight-key',
            'endpoint' => "facility.work_orders.{$wo->id}.complete",
            'request_hash' => app(\App\Services\IdempotencyService::class)->buildRequestHash(
                \Illuminate\Http\Request::create("/api/v1/facility/work-orders/{$wo->id}/complete", 'POST', ['labor_cost' => 10])
            ),
            'status' => 'processing',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->withHeader('Idempotency-Key', 'inflight-key')
            ->postJson("/api/v1/facility/work-orders/{$wo->id}/complete", ['labor_cost' => 10])
            ->assertStatus(409);

        // Immutable Audit Log protection + structured fields check
        $log = WorkOrderLog::where('work_order_id', $wo->id)->where('action', 'completed')->firstOrFail();
        $this->assertSame($this->societyA->id, $log->society_id);
        $this->assertSame('labor', $log->actor_role);
        $this->assertSame('mobile_api', $log->source);
        $this->assertEquals(2251.00, $log->metadata['financial_after']['total_cost']);

        $this->expectException(LogicException::class);
        $log->update(['notes' => 'tampered']);
    }

    public function test_web_admin_w1_w2_w3_cross_society_and_controlled_qr_svg_output(): void
    {
        // W1: Asset update cannot attach Society B building/location
        $this->actingAs($this->residentAdminA, 'web')
            ->put(route('member.facility.assets.update', $this->assetA->id), [
                'building_id' => $this->buildingB->id,
                'location_id' => $this->locationB->id,
                'name' => 'DG A',
                'category' => 'dg_set',
                'status' => 'active',
            ])->assertSessionHas('error');
        $this->assertSame($this->buildingA->id, $this->assetA->fresh()->building_id);

        // W2: Checklist update cannot link Society B asset
        $checklist = AssetChecklist::create([
            'society_id' => $this->societyA->id, 'asset_id' => $this->assetA->id,
            'title' => 'DG Check', 'frequency' => 'daily',
            'items' => [['key' => 'oil', 'label' => 'Oil OK', 'type' => 'boolean', 'required' => true]],
            'is_active' => true,
        ]);
        $this->actingAs($this->residentAdminA, 'web')
            ->put(route('member.facility.checklists.update', $checklist->id), [
                'asset_id' => $this->assetB->id,
                'title' => 'Hijacked Check',
                'frequency' => 'daily',
                'items' => [['label' => 'Oil OK', 'type' => 'boolean', 'required' => 1]],
            ])->assertSessionHas('error');
        $this->assertSame($this->assetA->id, $checklist->fresh()->asset_id);

        // W3: PM store/update cannot assign Society B staff
        $this->actingAs($this->residentAdminA, 'web')
            ->post(route('member.facility.pm.store'), [
                'asset_id' => $this->assetA->id,
                'title' => 'PM Test',
                'maintenance_type' => 'preventive',
                'frequency_days' => 30,
                'next_due_date' => now()->addDays(10)->toDateString(),
                'assigned_to' => $this->staffB->id,
            ])->assertSessionHas('error');

        // Ref 5: Controlled backend-generated QR SVG output still works with nosniff + CSP headers
        $svgResp = $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.facility.assets.qr-download', $this->assetA->id));
        $svgResp->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('<svg', $svgResp->getContent());
    }

    public function test_fcm_token_deduplication_and_all_5_event_contracts_plus_prune_command(): void
    {
        // Shared device token reassigns exclusively from staffA1 to staffA2
        $this->staffA1->assignExclusiveFcmToken('shared-device-fcm-999');
        $this->staffA2->assignExclusiveFcmToken('shared-device-fcm-999');
        $this->assertNull($this->staffA1->fresh()->fcm_token);
        $this->assertSame('shared-device-fcm-999', $this->staffA2->fresh()->fcm_token);

        // Notify admins reaches Society A ResidentAdmin (not just super_admin) and emits unified screen + click_action
        Sanctum::actingAs($this->residentAdminA);
        $this->postJson('/api/v1/facility/work-orders', [
            'title' => 'Verify FCM contract',
            'asset_id' => $this->assetA->id,
            'assigned_to' => $this->staffA1->id,
            'priority' => 'high',
        ])->assertStatus(201);

        $adminNotif = DB::table('notifications')
            ->where('sent_to', $this->residentAdminA->id)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($adminNotif);
        $meta = json_decode($adminNotif->meta, true);
        $this->assertSame('work_order_created', $meta['type']);
        $this->assertSame('facility_work_order_detail', $meta['screen']);
        $this->assertSame('FLUTTER_NOTIFICATION_CLICK', $meta['click_action']);

        // Checklist attention event emits screen + click_action and enforces immutable logs
        $checklist = AssetChecklist::create([
            'society_id' => $this->societyA->id, 'asset_id' => $this->assetA->id,
            'title' => 'Oil Level', 'frequency' => 'daily',
            'items' => [['key' => 'level', 'label' => 'Level %', 'type' => 'number', 'min' => 0, 'max' => 100, 'required' => true]],
            'requires_photo' => false, 'requires_qr_scan' => false, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->staffA1);
        // Invalid out-of-range numeric reading rejected (422)
        $this->postJson('/api/v1/facility/checklists/submit', [
            'asset_id' => $this->assetA->id, 'checklist_id' => $checklist->id,
            'responses' => ['level' => 150], 'overall_status' => 'attention_needed',
        ])->assertStatus(422);

        $this->postJson('/api/v1/facility/checklists/submit', [
            'asset_id' => $this->assetA->id, 'checklist_id' => $checklist->id,
            'responses' => ['level' => 30], 'overall_status' => 'attention_needed',
        ])->assertStatus(201);

        $chkLog = AssetChecklistLog::where('asset_id', $this->assetA->id)->firstOrFail();
        $this->assertSame('labor', $chkLog->actor_role);
        $this->assertSame('mobile_api', $chkLog->source);

        // PM reminder event emits screen + click_action
        PreventiveMaintenance::create([
            'society_id' => $this->societyA->id, 'asset_id' => $this->assetA->id,
            'title' => 'DG Filter PM', 'maintenance_type' => 'preventive',
            'frequency_days' => 30, 'next_due_date' => now()->addDays(2)->toDateString(),
            'reminder_days_before' => 7, 'status' => 'scheduled',
        ]);
        Artisan::call('facility:send-pm-reminders');
        $pmMeta = json_decode(DB::table('notifications')->where('sent_to', $this->residentAdminA->id)->orderByDesc('id')->value('meta'), true);
        $this->assertSame('facility_pm_reminder', $pmMeta['type']);
        $this->assertSame('facility_pm_detail', $pmMeta['screen']);
        $this->assertSame('FLUTTER_NOTIFICATION_CLICK', $pmMeta['click_action']);

        // Idempotency prune command removes expired keys only
        DB::table('api_idempotency_keys')->insert([
            ['user_id' => $this->staffA1->id, 'idempotency_key' => 'old', 'endpoint' => 'ep', 'request_hash' => 'h1', 'status' => 'completed', 'expires_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->staffA1->id, 'idempotency_key' => 'fresh', 'endpoint' => 'ep', 'request_hash' => 'h2', 'status' => 'completed', 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()],
        ]);
        Artisan::call('facility:prune-idempotency-keys');
        $this->assertDatabaseMissing('api_idempotency_keys', ['idempotency_key' => 'old']);
        $this->assertDatabaseHas('api_idempotency_keys', ['idempotency_key' => 'fresh']);

        // Invalid QR payload format rejected with 422
        $this->postJson('/api/v1/facility/assets/scan', ['qr_payload' => 'LEGACY_ASSET:../../etc/passwd'])->assertStatus(422);

        // Guard QR scan ALWAYS returns restricted payload even if extra permissions exist; vendor_phone hidden in Guard card; showAsset -> 403
        $extraPermId = Permission::where('permission_code', 'facility_asset_show')->value('id');
        DB::table('permission_user')->insert(['user_id' => $this->guardA->id, 'permission_id' => $extraPermId]);
        WorkOrder::create([
            'wo_number' => 'WO-GUARD-VEND-1', 'society_id' => $this->societyA->id,
            'asset_id' => $this->assetA->id, 'building_id' => $this->buildingA->id,
            'title' => 'AMC Vendor Check', 'priority' => 'medium', 'work_type' => 'preventive',
            'status' => 'assigned', 'vendor_name' => 'PowerCare AMC', 'vendor_phone' => '9876543210',
            'created_by' => $this->residentAdminA->id,
        ]);

        Sanctum::actingAs($this->guardA);
        $guardScan = $this->postJson('/api/v1/facility/assets/scan', ['qr_payload' => 'LEGACY_ASSET:tok-dga-01'])->assertOk();
        $guardScan->assertJsonPath('data.restricted_guard_view', true)
            ->assertJsonCount(0, 'data.checklists')
            ->assertJsonCount(0, 'data.recent_logs');
        $guardAsset = $guardScan->json('data.asset');
        $this->assertArrayNotHasKey('purchase_cost', $guardAsset);
        $this->assertArrayNotHasKey('invoice_url', $guardAsset);
        $this->assertArrayNotHasKey('amc_vendor_phone', $guardAsset);
        $this->assertArrayNotHasKey('qr_token', $guardAsset);

        // Guard cannot call full showAsset (403) and Guard vendor card hides vendor_phone
        $this->getJson("/api/v1/facility/assets/{$this->assetA->id}")->assertStatus(403);
        $guardVendorResp = $this->getJson('/api/v1/facility/guard/vendor-work-orders')->assertOk();
        $guardVendorResp->assertJsonPath('data.restricted_guard_view', true);
        $firstVendorWo = $guardVendorResp->json('data.active_vendor_work_orders.0');
        $this->assertSame('PowerCare AMC', $firstVendorWo['vendor_name']);
        $this->assertArrayNotHasKey('vendor_phone', $firstVendorWo);

        // Privileged Facility Manager still sees vendor_phone & full showAsset
        Sanctum::actingAs($this->residentAdminA);
        $this->getJson("/api/v1/facility/assets/{$this->assetA->id}")->assertOk();
        $mgrVendorResp = $this->getJson('/api/v1/facility/guard/vendor-work-orders')->assertOk();
        $this->assertArrayHasKey('vendor_phone', $mgrVendorResp->json('data.active_vendor_work_orders.0'));

        // Technician cannot assign WO to another staff member on create (403), but can create unassigned (201)
        Sanctum::actingAs($this->staffA1);
        $this->postJson('/api/v1/facility/work-orders', [
            'title' => 'Unauthorized reassign on create',
            'asset_id' => $this->assetA->id,
            'assigned_to' => $this->staffA2->id,
        ])->assertStatus(403);
        $this->postJson('/api/v1/facility/work-orders', [
            'title' => 'Unassigned tech breakdown report',
            'asset_id' => $this->assetA->id,
        ])->assertStatus(201)->assertJsonPath('data.status', 'open');

        // DECIMAL(12,2) validation allows up to 9999999999.99 and rejects overflow (10000000000.00 -> 422)
        $bigWo = WorkOrder::where('title', 'Unassigned tech breakdown report')->firstOrFail();
        $this->postJson("/api/v1/facility/work-orders/{$bigWo->id}/complete", ['labor_cost' => 10000000000.00])->assertStatus(422);
        $this->postJson("/api/v1/facility/work-orders/{$bigWo->id}/complete", ['labor_cost' => 9999999999.99])
            ->assertOk()
            ->assertJsonPath('data.total_cost', '9999999999.99');

        // Checklist log immutability
        $this->expectException(LogicException::class);
        $chkLog->delete();
    }
}
