<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminProfilePasswordUpdateTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('withdrawals');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('role')->default('super_admin');
            $table->string('password');
            $table->string('avatar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_active_endpoint')->nullable();
            $table->rememberToken();
            $table->timestamps();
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

        Setting::create([
            'key' => 'site_name',
            'value' => 'Legacy Carry',
            'group' => 'general',
            'label' => 'Site Name',
            'type' => 'text',
        ]);

        Setting::create([
            'key' => 'payment_gateway',
            'value' => 'cashfree',
            'group' => 'payment',
            'label' => 'Payment Gateway',
            'type' => 'text',
        ]);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@gmail.com',
            'phone' => '9876543210',
            'role' => 'super_admin',
            'password' => Hash::make('OldPass@123'),
            'is_active' => true,
        ]);
    }

    public function test_admin_can_update_profile_without_changing_password(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.settings.profile'), [
                'name' => 'Updated Admin',
                'email' => 'admin@gmail.com',
                'phone' => '9876543211',
                'current_password' => '',
                'new_password' => '',
                'new_password_confirmation' => '',
            ]);

        $response->assertRedirect(route('settings', ['tab' => 'admin']));
        $response->assertSessionHas('success', 'Profile updated successfully!');

        $this->admin->refresh();
        $this->assertSame('Updated Admin', $this->admin->name);
        $this->assertTrue(Hash::check('OldPass@123', $this->admin->password));
    }

    public function test_wrong_current_password_returns_error_on_admin_tab_and_does_not_flash_passwords(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.settings.profile'), [
                'name' => 'Super Admin',
                'email' => 'admin@gmail.com',
                'phone' => '9876543210',
                'current_password' => 'WrongPass@1',
                'new_password' => 'NewPass#123',
                'new_password_confirmation' => 'NewPass#123',
            ]);

        $response->assertRedirect(route('settings', ['tab' => 'admin']));
        $response->assertSessionHasErrors(['current_password' => 'Current password is incorrect']);

        $oldInput = session()->getOldInput();
        $this->assertArrayNotHasKey('current_password', $oldInput);
        $this->assertArrayNotHasKey('new_password', $oldInput);
        $this->assertArrayNotHasKey('new_password_confirmation', $oldInput);

        $this->admin->refresh();
        $this->assertTrue(Hash::check('OldPass@123', $this->admin->password));
    }

    public function test_right_current_password_updates_password_with_any_special_character(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.settings.profile'), [
                'name' => 'Super Admin',
                'email' => 'admin@gmail.com',
                'phone' => '9876543210',
                'current_password' => 'OldPass@123',
                'new_password' => 'NewPass#123',
                'new_password_confirmation' => 'NewPass#123',
            ]);

        $response->assertRedirect(route('settings', ['tab' => 'admin']));
        $response->assertSessionHas('success', 'Profile updated successfully!');
        $response->assertSessionHasNoErrors();

        $this->admin->refresh();
        $this->assertTrue(Hash::check('NewPass#123', $this->admin->password));
        $this->assertFalse(Hash::check('OldPass@123', $this->admin->password));
    }

    public function test_settings_view_renders_password_fields_with_autofill_protection_and_toggle_buttons(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('settings', ['tab' => 'admin']));

        $response->assertStatus(200);
        $response->assertSee('id="profile-form"', false);
        $response->assertSee('autocomplete="new-password"', false);
        $response->assertSee('no-autofill-password', false);
        $response->assertSee('toggle-password-btn', false);
        $response->assertSee('id="new_password_confirmation"', false);
    }

    public function test_incorrect_current_password_redirect_keeps_admin_tab_active_and_renders_error(): void
    {
        $response = $this->actingAs($this->admin)
            ->followingRedirects()
            ->post(route('admin.settings.profile'), [
                'name' => 'Super Admin',
                'email' => 'admin@gmail.com',
                'phone' => '9876543210',
                'current_password' => 'WrongPass@1',
                'new_password' => 'NewPass@123',
                'new_password_confirmation' => 'NewPass@123',
            ]);

        $response->assertStatus(200);
        $response->assertSee('Current password is incorrect');
        $response->assertSee('let activeTab = "admin";', false);
    }
}
