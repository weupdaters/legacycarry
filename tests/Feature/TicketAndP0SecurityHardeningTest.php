<?php

namespace Tests\Feature;

use App\Helpers\HtmlSanitizer;
use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\AssetChecklist;
use App\Models\FacilityAsset;
use App\Models\FacilityBuilding;
use App\Models\FacilityLocation;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\PreventiveMaintenance;
use App\Models\ResidentAssignment;
use App\Models\Setting;
use App\Models\Society;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;
use App\Models\UserCode;
use App\Models\UserDetail;
use App\Models\UserPaymentMethod;
use App\Models\Withdrawal;
use App\Models\WorkOrder;
use App\Services\CashfreePayoutService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketAndP0SecurityHardeningTest extends TestCase
{
    protected Society $societyA;
    protected Society $societyB;
    protected User $superAdmin;
    protected User $residentAdminA;
    protected User $customerA;
    protected User $neighborA;
    protected User $staffA;
    protected User $guardA;
    protected User $guardB;
    protected User $customerB;
    protected User $staffB;
    protected FacilityBuilding $buildingA;
    protected FacilityLocation $locationA;
    protected FacilityAsset $assetA;
    protected FacilityAsset $assetB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        foreach ([
            'api_idempotency_keys', 'api_activity_logs', 'work_order_logs', 'work_orders',
            'preventive_maintenances', 'asset_checklist_logs', 'asset_checklists',
            'facility_assets', 'facility_locations', 'facility_buildings',
            'ticket_replies', 'tickets', 'payments', 'withdrawals', 'appointments',
            'job_applications', 'job_posts', 'user_payment_methods', 'user_codes',
            'permission_user', 'permissions', 'resident_assignments', 'user_details',
            'user_documents', 'employees', 'personal_access_tokens', 'flats',
            'societies', 'notifications', 'user_notifications', 'settings', 'users',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable()->unique();
            $table->unsignedBigInteger('user_society_id')->nullable();
            $table->string('user_residential_status')->nullable();
            $table->string('role')->default('customer');
            $table->string('verification_status')->nullable();
            $table->string('aadhaar_number')->nullable();
            $table->string('password');
            $table->string('avatar')->nullable();
            $table->string('language')->nullable();
            $table->string('region')->nullable();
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
            $table->string('address')->nullable();
            $table->string('pincode')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            $table->unsignedBigInteger('state_id')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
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
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });

        Schema::create('user_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->unsignedBigInteger('society_id')->nullable();
            $table->unsignedBigInteger('flat_id')->nullable();
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender')->nullable();
            $table->string('occupation')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->unsignedBigInteger('flat_id')->nullable();
            $table->string('id_number')->nullable();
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

        Schema::create('user_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('phone');
            $table->string('country_code')->nullable();
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->integer('attempts')->default(0);
            $table->string('purpose')->default('login');
            $table->timestamps();
        });

        Schema::create('user_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('method_type')->default('upi');
            $table->json('details')->nullable();
            $table->string('masked')->nullable();
            $table->string('verification_status')->default('verified');
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_primary')->default(true);
            $table->string('provider')->nullable();
            $table->timestamps();
        });

        Schema::create('job_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('job_title')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('job_posts')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('status')->default('hired');
            $table->timestamps();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('society_id')->default(1);
            $table->unsignedBigInteger('resident_id');
            $table->unsignedBigInteger('employer_id');
            $table->unsignedBigInteger('job_application_id')->nullable();
            $table->decimal('total_amount', 10, 2)->default(1000);
            $table->decimal('advance_percentage', 5, 2)->default(20);
            $table->decimal('advance_amount', 10, 2)->default(200);
            $table->decimal('final_amount', 10, 2)->default(800);
            $table->boolean('advance_paid')->default(false);
            $table->boolean('final_paid')->default(false);
            $table->string('status')->default('approved');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_post_id')->nullable();
            $table->unsignedBigInteger('job_application_id')->nullable();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->unsignedBigInteger('payer_id')->nullable();
            $table->unsignedBigInteger('payee_id')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('currency')->default('INR');
            $table->string('payment_method')->nullable();
            $table->string('payment_id')->unique();
            $table->string('payment_reference')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('target_account')->nullable();
            $table->string('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('withdrawal_id')->nullable()->unique();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('amount', 10, 2);
            $table->string('currency')->default('INR');
            $table->unsignedBigInteger('user_payment_method_id')->nullable();
            $table->string('payout_type')->default('upi');
            $table->json('payout_details')->nullable();
            $table->string('status')->default('pending');
            $table->boolean('is_auto_payout')->default(false);
            $table->string('cf_transfer_id')->nullable();
            $table->string('cf_reference_id')->nullable();
            $table->json('cf_response')->nullable();
            $table->text('admin_notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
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

        Schema::create('api_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('endpoint')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_type')->nullable();
            $table->integer('status_code')->nullable();
            $table->integer('response_time_ms')->nullable();
            $table->timestamp('created_at')->nullable();
        });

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

        Permission::insert([
            ['permission_code' => 'ticket_index', 'module' => 'ticket', 'name' => 'index', 'label' => 'Ticket Index'],
            ['permission_code' => 'guard_edit', 'module' => 'guard', 'name' => 'edit', 'label' => 'Guard Edit'],
            ['permission_code' => 'guard_delete', 'module' => 'guard', 'name' => 'delete', 'label' => 'Guard Delete'],
            ['permission_code' => 'user_update', 'module' => 'user', 'name' => 'update', 'label' => 'User Update'],
        ]);

        Setting::create(['key' => 'site_name', 'value' => 'Legacy Carry', 'group' => 'general', 'label' => 'Site Name', 'type' => 'text']);
        Setting::create(['key' => 'razorpay_secret', 'value' => 'super-secret-rzp-value', 'group' => 'payment', 'label' => 'Razorpay Secret', 'type' => 'password']);
        Setting::create(['key' => 'cashfree_environment', 'value' => 'sandbox', 'group' => 'payment', 'label' => 'CF Env', 'type' => 'text']);
        Setting::create(['key' => 'cashfree_sandbox_app_id', 'value' => 'TEST_CF_APP_ID', 'group' => 'payment', 'label' => 'CF App ID', 'type' => 'text']);
        Setting::create(['key' => 'cashfree_sandbox_secret_key', 'value' => 'cfsk_secret_keep_me', 'group' => 'payment', 'label' => 'CF Secret', 'type' => 'password']);

        $this->societyA = Society::create(['name' => 'Society A']);
        $this->societyB = Society::create(['name' => 'Society B']);

        $this->superAdmin = User::create(['name' => 'Super Admin', 'email' => 'sa@test.com', 'role' => 'super_admin', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->residentAdminA = User::create(['name' => 'Admin A', 'email' => 'admina@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'resident', 'is_active' => true, 'password' => Hash::make('password123')]);
        ResidentAssignment::create(['user_id' => $this->residentAdminA->id, 'society_id' => $this->societyA->id]);

        $permIds = Permission::whereIn('permission_code', [
            'facility_dashboard_index', 'facility_asset_index', 'facility_asset_show',
            'facility_checklist_index', 'facility_checklist_show', 'facility_checklist_logs', 'facility_checklist_submit',
            'preventive_maintenance_index', 'preventive_maintenance_show', 'preventive_maintenance_complete',
            'work_order_index', 'work_order_show', 'work_order_create', 'work_order_edit', 'work_order_assign', 'work_order_verify',
            'ticket_index', 'guard_edit', 'guard_delete', 'user_update',
        ])->pluck('id');
        foreach ($permIds as $pid) {
            DB::table('permission_user')->insert(['user_id' => $this->residentAdminA->id, 'permission_id' => $pid]);
        }

        $this->customerA = User::create(['name' => 'Customer A', 'email' => 'custa@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'customer', 'aadhaar_number' => '123456789012', 'fcm_token' => 'secret-fcm-tok', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->neighborA = User::create(['name' => 'Neighbor A', 'email' => 'neighbora@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'customer', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->staffA = User::create(['name' => 'Staff A', 'email' => 'staffa@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'labor', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->guardA = User::create(['name' => 'Guard A', 'email' => 'guarda@test.com', 'user_society_id' => $this->societyA->id, 'role' => 'guard', 'is_active' => true, 'password' => Hash::make('password123')]);
        UserDetail::create(['user_id' => $this->guardA->id, 'society_id' => $this->societyA->id]);

        $this->customerB = User::create(['name' => 'Customer B', 'email' => 'custb@test.com', 'user_society_id' => $this->societyB->id, 'role' => 'customer', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->staffB = User::create(['name' => 'Staff B', 'email' => 'staffb@test.com', 'user_society_id' => $this->societyB->id, 'role' => 'labor', 'is_active' => true, 'password' => Hash::make('password123')]);
        $this->guardB = User::create(['name' => 'Guard B', 'email' => 'guardb@test.com', 'user_society_id' => $this->societyB->id, 'role' => 'guard', 'is_active' => true, 'password' => Hash::make('password123')]);
        UserDetail::create(['user_id' => $this->guardB->id, 'society_id' => $this->societyB->id]);

        $this->buildingA = FacilityBuilding::create(['society_id' => $this->societyA->id, 'name' => 'Tower A', 'building_type' => 'residential_tower']);
        $this->locationA = FacilityLocation::create(['society_id' => $this->societyA->id, 'building_id' => $this->buildingA->id, 'name' => 'Pump Room A', 'area_type' => 'utility_room']);
        $this->assetA = FacilityAsset::create([
            'society_id' => $this->societyA->id, 'building_id' => $this->buildingA->id, 'location_id' => $this->locationA->id,
            'asset_code' => 'AST-PMP-01', 'qr_token' => 'tok-pmp-01', 'name' => 'Main Booster Pump', 'category' => 'water_pump', 'status' => 'active',
        ]);
        $buildingB = FacilityBuilding::create(['society_id' => $this->societyB->id, 'name' => 'Tower B', 'building_type' => 'residential_tower']);
        $this->assetB = FacilityAsset::create([
            'society_id' => $this->societyB->id, 'building_id' => $buildingB->id,
            'asset_code' => 'AST-PMP-02', 'qr_token' => 'tok-pmp-02', 'name' => 'Other Pump B', 'category' => 'water_pump', 'status' => 'active',
        ]);
    }

    public function test_remaining_facility_endpoints_and_ticket_admin_authorization_work_end_to_end(): void
    {
        $checklist = AssetChecklist::create([
            'society_id' => $this->societyA->id, 'asset_id' => $this->assetA->id,
            'title' => 'Daily Pump Check', 'frequency' => 'daily',
            'items' => [['key' => 'pressure', 'label' => 'Pressure OK', 'type' => 'boolean', 'required' => true]],
            'requires_photo' => false, 'requires_qr_scan' => false, 'is_active' => true,
        ]);
        $pm = PreventiveMaintenance::create([
            'society_id' => $this->societyA->id, 'asset_id' => $this->assetA->id,
            'title' => 'Pump Quarterly PM', 'maintenance_type' => 'preventive',
            'frequency_days' => 90, 'next_due_date' => now()->addDays(2)->toDateString(),
            'reminder_days_before' => 7, 'estimated_cost' => 1200, 'status' => 'scheduled',
        ]);

        // Plain customer blocked from reading checklists or PM completion or Ticket Admin routes
        Sanctum::actingAs($this->customerA);
        $this->getJson("/api/v1/facility/checklists/{$this->assetA->id}")->assertStatus(403);
        $this->postJson("/api/v1/facility/preventive-maintenance/{$pm->id}/complete")->assertStatus(403);

        // Customer creates Ticket A
        $ticketResp = $this->postJson('/api/v1/tickets', [
            'category' => 'Plumbing', 'title' => 'Pump leak', 'description' => 'Seal dripping',
            'building_id' => $this->buildingA->id, 'asset_id' => $this->assetA->id,
        ])->assertStatus(201);
        $ticketId = $ticketResp->json('data.id');

        // Plain customer CANNOT hit admin ticket endpoints, and Neighbor CANNOT reply
        $this->getJson('/api/v1/admin/tickets')->assertStatus(403);
        $this->patchJson("/api/v1/admin/tickets/{$ticketId}/status", ['status' => 'closed'])->assertStatus(403);
        $this->postJson("/api/v1/admin/tickets/{$ticketId}/assign", ['assigned_to' => $this->staffA->id])->assertStatus(403);
        $this->postJson("/api/v1/tickets/{$ticketId}/reply", ['message' => 'Owner note', 'is_internal' => true])->assertStatus(201);
        $this->assertFalse((bool) TicketReply::firstOrFail()->is_internal);

        Sanctum::actingAs($this->neighborA);
        $this->postJson("/api/v1/tickets/{$ticketId}/reply", ['message' => 'Nosey neighbor'])->assertStatus(403);

        // Society Admin posts internal note, sees it in show(), customer does NOT see internal note
        Sanctum::actingAs($this->residentAdminA);
        $this->getJson('/api/v1/admin/tickets')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/tickets/{$ticketId}/reply", ['message' => 'Internal technician warning', 'is_internal' => true])->assertStatus(201);
        $this->postJson("/api/v1/admin/tickets/{$ticketId}/assign", ['assigned_to' => $this->staffB->id])->assertStatus(422);
        $this->postJson("/api/v1/admin/tickets/{$ticketId}/assign", ['assigned_to' => $this->staffA->id])->assertOk();
        $this->patchJson("/api/v1/admin/tickets/{$ticketId}/status", ['status' => 'in_progress'])->assertOk();
        $this->getJson("/api/v1/tickets/{$ticketId}")->assertOk()->assertJsonCount(2, 'data.replies');

        Sanctum::actingAs($this->customerA);
        $custTicketView = $this->getJson("/api/v1/tickets/{$ticketId}")->assertOk();
        $custTicketView->assertJsonCount(1, 'data.replies');
        $this->assertSame('Owner note', $custTicketView->json('data.replies.0.message'));

        // Facility APIs: checklists/{assetId}, checklists/submit + logs, PM list + complete + idempotency, WO link ticket_id + API verify
        Sanctum::actingAs($this->staffA);
        $this->getJson("/api/v1/facility/checklists/{$this->assetA->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/facility/checklists/submit', [
            'asset_id' => $this->assetA->id, 'checklist_id' => $checklist->id,
            'responses' => ['pressure' => 'yes'], 'overall_status' => 'ok',
        ])->assertStatus(201);
        $this->getJson('/api/v1/facility/checklists/logs')->assertOk()->assertJsonCount(1, 'data');

        // LIKE wildcard % in search does not dump everything
        $this->getJson('/api/v1/facility/assets?search=Booster%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/facility/assets?search=Booster')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->residentAdminA);
        $this->getJson('/api/v1/facility/preventive-maintenance')->assertOk()->assertJsonCount(1, 'data');
        $this->withHeader('Idempotency-Key', 'pm-complete-1')
            ->postJson("/api/v1/facility/preventive-maintenance/{$pm->id}/complete", ['actual_cost' => 1500, 'log_work_order' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled');
        $this->withHeader('Idempotency-Key', 'pm-complete-1')
            ->postJson("/api/v1/facility/preventive-maintenance/{$pm->id}/complete", ['actual_cost' => 1500, 'log_work_order' => true])
            ->assertOk()
            ->assertHeader('Idempotency-Replayed', 'true');
        $this->withHeader('Idempotency-Key', '');

        // Create WO linked to ticket_id via API, start/complete by staff, then VERIFY via API (200 OK)
        $woResp = $this->postJson('/api/v1/facility/work-orders', [
            'title' => 'Replace pump mechanical seal',
            'asset_id' => $this->assetA->id,
            'ticket_id' => $ticketId,
            'assigned_to' => $this->staffA->id,
            'priority' => 'high',
        ])->assertStatus(201)->assertJsonPath('data.ticket_id', $ticketId);
        $woId = $woResp->json('data.id');

        Sanctum::actingAs($this->staffA);
        $this->postJson("/api/v1/facility/work-orders/{$woId}/start")->assertOk();
        $this->postJson("/api/v1/facility/work-orders/{$woId}/complete", ['labor_cost' => 500])->assertOk();

        Sanctum::actingAs($this->residentAdminA);
        $this->postJson("/api/v1/facility/work-orders/{$woId}/verify", ['resolution_notes' => 'Tested leak-free'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $this->assertSame('resolved', Ticket::findOrFail($ticketId)->status);
    }

    public function test_p0_public_scripts_traversal_auth_otp_profile_notifications_and_xss_blocks(): void
    {
        // Removed dangerous public files
        $this->assertFileDoesNotExist(public_path('update-server.php'));
        $this->assertFileDoesNotExist(public_path('Firebase_Push_Notifications_Guide.pdf'));

        // Cashfree tester locked from anonymous visitors (check BEFORE actingAs)
        $this->get('/cashfree-tester')->assertRedirect(route('login'));
        $this->postJson('/cashfree-tester/create-order', ['amount' => 10])->assertStatus(401);

        // Traversal on /storage and admin log viewer blocked (none may succeed with 200 or read .env)
        $this->assertContains($this->get('/storage/..%2F..%2F.env')->getStatusCode(), [403, 404]);
        $this->assertContains($this->get('/storage/foo/..%2F..%2F..%2Fconfig/app.php')->getStatusCode(), [403, 404]);
        $this->assertContains($this->get('/storage/../.env')->getStatusCode(), [403, 404]);
        $this->assertContains($this->get('/storage/a/b/..%2F.env')->getStatusCode(), [403, 404]);
        $this->assertContains($this->get('/storage/%2e%2e/.env')->getStatusCode(), [400, 403, 404]);
        $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.system.view-log', ['file' => '..']))
            ->assertStatus(404);
        $this->actingAs($this->superAdmin, 'web')
            ->get(route('admin.system.view-log', ['file' => 'not_a_log.php']))
            ->assertStatus(404);
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();

        // Unauthenticated API endpoints now reject with 401
        $this->getJson("/api/user/{$this->customerA->id}")->assertStatus(401);
        $this->postJson("/api/user/{$this->customerA->id}/update", ['name' => 'Hacked'])->assertStatus(401);
        $this->postJson("/api/user/{$this->customerA->id}/language-region", ['language' => 'hi', 'region' => 'IN'])->assertStatus(401);
        $this->postJson('/api/societies-create', ['name' => 'Rogue'])->assertStatus(401);
        $this->postJson('/api/societies/upsert', ['societies' => []])->assertStatus(401);
        $this->postJson('/api/notifications/device/token', ['token' => 'hijack', 'user_id' => $this->customerA->id])->assertStatus(401);
        $this->postJson('/api/notifications/push-notification/send', ['title' => 'Spam', 'user_id' => $this->customerA->id])->assertStatus(401);
        $this->getJson("/api/notifications/list/{$this->customerA->id}")->assertStatus(401);

        // SMS OTP does NOT return plaintext code; super_admin & null-phone OTP bypass blocked
        Http::fake();
        $otpResp = $this->postJson('/api/send-user-otp', ['phone' => '9876543210', 'country_code' => '+91'])->assertOk();
        $otpResp->assertJsonMissingPath('code');

        $this->postJson('/api/register-and-verify', [
            'name' => 'Hacker', 'email' => 'hacker@test.com', 'role' => 'super_admin', 'otp' => '123456',
            'experience_years' => '1', 'services' => ['plumbing'], 'work_radius_km' => 5, 'hourly_rate' => 100,
            'availability' => 'full', 'latitude' => 28.6, 'longitude' => 77.2,
        ])->assertStatus(422);

        // Authenticated Customer A: hidden fields masked, cannot modify other users or create societies
        Sanctum::actingAs($this->customerA);
        $selfResp = $this->getJson("/api/user/{$this->customerA->id}")->assertOk();
        $this->assertArrayNotHasKey('aadhaar_number', $selfResp->json('data'));
        $this->assertArrayNotHasKey('fcm_token', $selfResp->json('data'));
        $this->postJson("/api/user/{$this->customerB->id}/update", ['name' => 'Tamper'])->assertStatus(403);
        $this->postJson('/api/societies-create', ['name' => 'Rogue'])->assertStatus(403);
        $this->getJson("/api/notifications/list/{$this->customerB->id}")->assertStatus(403);

        // SuperAdmin base64 SVG/PHP upload in NotificationController blocked with 422
        Sanctum::actingAs($this->superAdmin);
        $this->postJson('/api/notifications/push-notification/send', [
            'title' => 'Test',
            'user_id' => $this->customerA->id,
            'image' => 'data:image/svg+xml;base64,' . base64_encode('<svg><script>alert(1)</script></svg>'),
        ])->assertStatus(422);

        // TrackUserActivity ignores unauthenticated ?user_id spoofing
        $this->app['auth']->forgetGuards();
        Cache::forget('user_online_' . $this->superAdmin->id);
        $this->withHeader('X-User-Id', (string) $this->superAdmin->id)->get('/api/societies?user_id=' . $this->superAdmin->id)->assertOk();
        $this->assertFalse(Cache::has('user_online_' . $this->superAdmin->id));

        // HtmlSanitizer neutralizes scripts while keeping safe tags
        $cleaned = HtmlSanitizer::clean('<p>Hello <strong>World</strong></p><script>alert(1)</script><a href="javascript:alert(2)" onclick="evil()">Click</a>');
        $this->assertStringNotContainsString('<script>', $cleaned);
        $this->assertStringNotContainsString('javascript:', $cleaned);
        $this->assertStringNotContainsString('onclick', $cleaned);
        $this->assertStringContainsString('<strong>World</strong>', $cleaned);
    }

    public function test_p0_web_cross_society_isolation_settings_secrets_and_money_flows(): void
    {
        // Cross-society web isolation for GuardController & UserController
        $this->actingAs($this->residentAdminA, 'web')
            ->get(route('member.guards.edit', $this->guardB->id))
            ->assertStatus(404);
        $this->actingAs($this->residentAdminA, 'web')
            ->delete(route('member.guards.destroy', $this->guardB->id))
            ->assertStatus(404);
        $this->actingAs($this->residentAdminA, 'web')
            ->patch(route('member.toggle-ban', $this->superAdmin->id))
            ->assertStatus(403);
        $this->actingAs($this->residentAdminA, 'web')
            ->patch(route('member.toggle-ban', $this->customerB->id))
            ->assertStatus(403);
        $this->assertTrue((bool) $this->superAdmin->fresh()->is_active);
        $this->assertTrue((bool) $this->customerB->fresh()->is_active);

        // Settings view never leaks secret values into HTML; blank secret submit preserves existing secret; SVG blocked
        $settingsHtml = $this->actingAs($this->superAdmin, 'web')->get(route('settings'))->assertOk()->getContent();
        $this->assertStringNotContainsString('super-secret-rzp-value', $settingsHtml);
        $this->assertStringNotContainsString('cfsk_secret_keep_me', $settingsHtml);

        $this->actingAs($this->superAdmin, 'web')
            ->post(route('admin.settings.update'), ['site_name' => 'Legacy Carry Updated', 'razorpay_secret' => ''])
            ->assertRedirect();
        $this->assertSame('Legacy Carry Updated', Setting::getValue('site_name'));
        $this->assertSame('super-secret-rzp-value', Setting::getValue('razorpay_secret'));

        $svgLogo = UploadedFile::fake()->createWithContent('logo.svg', '<svg><script>alert(1)</script></svg>', 'image/svg+xml');
        $this->actingAs($this->superAdmin, 'web')
            ->post(route('admin.settings.update'), ['site_logo' => $svgLogo])
            ->assertSessionHasErrors('site_logo');

        // Withdrawal balance accounts for 'hold' funds + Cashfree claimPendingWithdrawal is atomic & deterministic
        UserPaymentMethod::create(['user_id' => $this->staffA->id, 'method_type' => 'upi', 'details' => ['upi_id' => 'staff@upi'], 'is_primary' => true]);
        Payment::create(['payment_id' => 'PAY_EARN_1', 'payee_id' => $this->staffA->id, 'payer_id' => $this->customerA->id, 'amount' => 1000, 'payment_type' => 'final', 'status' => 'success']);
        $wdHold = Withdrawal::create(['withdrawal_id' => 'WD_HOLD_1', 'user_id' => $this->staffA->id, 'amount' => 800, 'payout_type' => 'upi', 'status' => 'hold']);

        Sanctum::actingAs($this->staffA);
        $this->postJson('/api/withdrawals/request', ['amount' => 300])->assertStatus(422);
        $okWdResp = $this->postJson('/api/withdrawals/request', ['amount' => 200])->assertStatus(201);
        $okWdId = $okWdResp->json('withdrawal.id');

        $payoutSvc = app(CashfreePayoutService::class);
        $firstClaim = $payoutSvc->claimPendingWithdrawal((int) $okWdId, $this->superAdmin->id);
        $secondClaim = $payoutSvc->claimPendingWithdrawal((int) $okWdId, $this->superAdmin->id);
        $this->assertNotNull($firstClaim);
        $this->assertSame('processing', $firstClaim->status);
        $this->assertSame('WD_' . $okWdId, $firstClaim->cf_transfer_id);
        $this->assertNull($secondClaim);
        $this->assertNull($payoutSvc->claimPendingWithdrawal($wdHold->id, $this->superAdmin->id));

        // Payment ownership & type guards
        $job = JobPost::create(['user_id' => $this->customerA->id, 'job_title' => 'Fan Fix']);
        $app = JobApplication::create(['job_id' => $job->id, 'user_id' => $this->staffA->id, 'status' => 'hired']);
        Sanctum::actingAs($this->customerB);
        $this->postJson("/api/jobs/{$job->id}/applications/{$app->id}/pay", [
            'payment_type' => 'advance', 'amount' => 100, 'payment_method' => 'UPI',
        ])->assertStatus(403);
        $this->getJson('/api/payments/PAY_EARN_1')->assertStatus(403);

        $appt = Appointment::create([
            'society_id' => $this->societyA->id, 'resident_id' => $this->customerA->id, 'employer_id' => $this->staffA->id,
            'total_amount' => 1000, 'advance_percentage' => 20, 'advance_amount' => 200, 'final_amount' => 800, 'advance_paid' => false,
        ]);
        Sanctum::actingAs($this->customerA);
        $this->postJson("/api/appointments/{$appt->id}/pay/final", ['payment_reference' => 'PAY_EARN_1'])->assertStatus(422);
    }
}
