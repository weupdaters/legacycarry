<?php

namespace Tests\Feature;

use App\Models\AssetChecklist;
use App\Models\FacilityAsset;
use App\Models\FacilityAssetCategory;
use App\Models\Payment;
use App\Models\Society;
use App\Models\User;
use App\Services\FacilityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacilityEnhancementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        foreach ([
            'payments', 'work_order_logs', 'work_orders', 'asset_checklists',
            'facility_asset_categories', 'facility_assets', 'users', 'societies',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('societies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('role')->default('resident');
            $table->unsignedBigInteger('user_society_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('facility_asset_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('society_id')->nullable();
            $table->string('slug', 60);
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('facility_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('society_id');
            $table->unsignedBigInteger('building_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('asset_code', 60)->unique();
            $table->string('qr_token', 100)->unique();
            $table->string('name', 200);
            $table->string('category', 60)->default('other');
            $table->string('status', 40)->default('active');
            $table->timestamps();
        });

        Schema::create('asset_checklists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('society_id');
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->string('category', 60)->nullable();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('frequency', 20)->default('daily');
            $table->text('items')->nullable();
            $table->boolean('requires_photo')->default(true);
            $table->boolean('requires_qr_scan')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamps();
        });

        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->string('wo_number', 60)->unique();
            $table->unsignedBigInteger('society_id');
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->unsignedBigInteger('building_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->unsignedBigInteger('checklist_log_id')->nullable();
            $table->unsignedBigInteger('preventive_maintenance_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('vendor_name', 150)->nullable();
            $table->string('vendor_phone', 40)->nullable();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('priority', 20)->default('medium');
            $table->string('work_type', 30)->default('breakdown');
            $table->string('status', 30)->default('open');
            $table->string('before_photo')->nullable();
            $table->string('after_photo')->nullable();
            $table->text('spare_parts_used')->nullable();
            $table->decimal('labor_cost', 12, 2)->default(0);
            $table->decimal('parts_cost', 12, 2)->default(0);
            $table->decimal('total_cost', 12, 2)->default(0);
            $table->boolean('is_payable')->default(false);
            $table->decimal('payout_amount', 12, 2)->nullable();
            $table->unsignedBigInteger('payout_payment_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('work_order_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('work_order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 60);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->text('notes')->nullable();
            $table->text('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payer_id')->nullable();
            $table->unsignedBigInteger('payee_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('currency', 10)->default('INR');
            $table->string('payment_method', 40)->nullable();
            $table->string('payment_type', 40)->nullable();
            $table->string('target_account', 60)->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function test_custom_asset_categories_are_merged(): void
    {
        $society = Society::create(['name' => 'Green Valley']);

        $cat = FacilityAssetCategory::create([
            'society_id' => $society->id,
            'slug'       => 'ev_charger',
            'name'       => 'EV Charging Station',
            'is_active'  => true,
        ]);

        $categories = FacilityAsset::allCategories($society->id);
        $this->assertArrayHasKey('ev_charger', $categories);
        $this->assertSame('EV Charging Station', $categories['ev_charger']);
        $this->assertTrue($cat->is_active);
    }

    public function test_payable_work_order_credits_employee_wallet_once_on_verify(): void
    {
        $society = Society::create(['name' => 'Green Valley']);
        $admin = User::create([
            'name'      => 'Super Admin',
            'phone'     => '9000000001',
            'password'  => Hash::make('secret'),
            'role'      => 'super_admin',
            'is_active' => true,
        ]);
        $tech = User::create([
            'name'            => 'Ramesh Tech',
            'phone'           => '9000000002',
            'password'        => Hash::make('secret'),
            'role'            => 'labor',
            'user_society_id' => $society->id,
            'is_active'       => true,
        ]);

        /** @var FacilityService $service */
        $service = app(FacilityService::class);

        $wo = $service->createWorkOrder($admin, [
            'society_id'    => $society->id,
            'assigned_to'   => $tech->id,
            'title'         => 'Replace Lift Fan',
            'priority'      => 'high',
            'work_type'     => 'breakdown',
            'is_payable'    => true,
            'payout_amount' => 750.00,
        ]);

        $this->assertTrue($wo->is_payable);
        $this->assertSame('750.00', (string) $wo->payout_amount);
        $this->assertNull($wo->payout_payment_id);

        $verified = $service->verifyWorkOrder($wo, $admin, 'Approved payout');
        $this->assertSame('completed', $verified->status);
        $this->assertNotNull($verified->payout_payment_id);

        $payment = Payment::find($verified->payout_payment_id);
        $this->assertNotNull($payment);
        $this->assertSame($tech->id, $payment->payee_id);
        $this->assertSame('final', $payment->payment_type);
        $this->assertSame('success', $payment->status);
        $this->assertSame('750.00', (string) $payment->amount);
    }

    public function test_checklist_supports_optional_assigned_staff(): void
    {
        $society = Society::create(['name' => 'Green Valley']);
        $tech = User::create([
            'name'            => 'Suresh Tech',
            'phone'           => '9000000003',
            'password'        => Hash::make('secret'),
            'role'            => 'labor',
            'user_society_id' => $society->id,
            'is_active'       => true,
        ]);

        $checklist = AssetChecklist::create([
            'society_id'  => $society->id,
            'category'    => 'lift',
            'title'       => 'Daily Lift Check',
            'frequency'   => 'daily',
            'items'       => [['key' => 'door', 'label' => 'Door Sensor', 'type' => 'boolean', 'required' => true]],
            'assigned_to' => $tech->id,
        ]);

        $this->assertSame($tech->id, $checklist->assigned_to);
        $this->assertSame($tech->id, $checklist->assignee->id);
    }
}
