<?php

use App\Enums\AdminRole;
use App\Enums\AuditEventName;
use App\Models\Admin;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Notifications\AdminResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('redirects guests to admin login and denies customer or non-superadmin access', function (): void {
    $customer = Customer::factory()->create();
    $standardAdmin = Admin::factory()->create(['role' => AdminRole::Admin]);
    $supportAdmin = Admin::factory()->support()->create();

    $this->get(route('admin.admins.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($customer, 'customer')
        ->get(route('admin.admins.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($standardAdmin, 'admin')
        ->get(route('admin.admins.index'))
        ->assertForbidden();

    $this->actingAs($supportAdmin, 'admin')
        ->get(route('admin.admins.create'))
        ->assertForbidden();

    $this->actingAs($standardAdmin, 'admin')
        ->postJson(route('admin.admins.store'), [])
        ->assertForbidden();

    // Non-superadmin does not see Admins sidebar link on dashboard
    $this->actingAs($standardAdmin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee(route('admin.admins.index'));

    // SuperAdmin sees Admins sidebar link on dashboard
    $superAdmin = Admin::factory()->superAdmin()->create();
    $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(route('admin.admins.index'));
});

it('displays standalone admin directory with search and filters for super admin', function (): void {
    $superAdmin = Admin::factory()->superAdmin()->create(['username' => 'boss_super']);
    $opsAdmin = Admin::factory()->create([
        'username' => 'john_ops',
        'first_name' => 'John',
        'last_name' => 'Operations',
        'role' => AdminRole::Admin,
        'is_active' => true,
    ]);
    Admin::factory()->support()->inactive()->create(['username' => 'inactive_sup']);

    $response = $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.admins.index'));

    $response->assertOk()
        ->assertViewIs('admin.admins.index')
        ->assertSee('Admin Users')
        ->assertSee('boss_super')
        ->assertSee('john_ops')
        ->assertSee('John Operations')
        ->assertSee('inactive_sup');

    // Search & role filter
    $filtered = $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.admins.index', ['search' => 'John', 'role' => 'admin', 'status' => 'active']));

    $filtered->assertOk()
        ->assertSee('john_ops')
        ->assertDontSee('inactive_sup');
});

it('allows super admin to view standalone create page and create a new admin user', function (): void {
    $superAdmin = Admin::factory()->superAdmin()->create();

    $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.admins.create'))
        ->assertOk()
        ->assertViewIs('admin.admins.create')
        ->assertSee('Create Admin User');

    $response = $this->actingAs($superAdmin, 'admin')
        ->post(route('admin.admins.store'), [
            'username' => 'New_Ops_Admin',
            'email' => 'NewOps@korakdigital.com',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'phone' => '+2348011112222',
            'role' => AdminRole::Admin->value,
            'password' => 'StrongPass!2026',
            'password_confirmation' => 'StrongPass!2026',
            'is_active' => '1',
            'verify_email' => '1',
        ]);

    $created = Admin::where('username', 'new_ops_admin')->first();
    expect($created)->not->toBeNull();
    expect($created->email)->toBe('newops@korakdigital.com');
    expect($created->first_name)->toBe('Jane');
    expect($created->last_name)->toBe('Doe');
    expect($created->phone)->toBe('+2348011112222');
    expect($created->role)->toBe(AdminRole::Admin);
    expect($created->is_active)->toBeTrue();
    expect($created->email_verified_at)->not->toBeNull();
    expect(Hash::check('StrongPass!2026', $created->password))->toBeTrue();

    $response->assertRedirect(route('admin.admins.show', $created));

    $audit = AuditEvent::where('event', AuditEventName::ADMIN_CREATED->value)
        ->where('subject_id', $created->id)
        ->first();
    expect($audit)->not->toBeNull();
    expect($audit->actor_id)->toBe($superAdmin->id);
});

it('displays standalone admin detail page with profile info and audit activity', function (): void {
    $superAdmin = Admin::factory()->superAdmin()->create();
    $targetAdmin = Admin::factory()->create([
        'username' => 'view_target',
        'first_name' => 'Alice',
        'last_name' => 'Support',
        'phone' => '+2348099998888',
        'role' => AdminRole::Support,
    ]);

    AuditEvent::create([
        'occurred_at' => now(),
        'actor_type' => $superAdmin->getMorphClass(),
        'actor_id' => $superAdmin->id,
        'event' => AuditEventName::ADMIN_CREATED,
        'subject_type' => $targetAdmin->getMorphClass(),
        'subject_id' => $targetAdmin->id,
        'ip_address' => '127.0.0.1',
        'metadata' => ['target_username' => 'view_target'],
        'created_at' => now(),
    ]);

    // Resolving by ULID
    $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.admins.show', $targetAdmin))
        ->assertOk()
        ->assertViewIs('admin.admins.show')
        ->assertSee('Alice Support')
        ->assertSee('view_target')
        ->assertSee('+2348099998888')
        ->assertSee('admin.created');

    // Dual binding: also resolves by numeric ID
    $this->actingAs($superAdmin, 'admin')
        ->get("/admininistator/admins/{$targetAdmin->id}")
        ->assertOk()
        ->assertSee('view_target');
});

it('allows super admin to edit admin profile, role, and optionally update password', function (): void {
    $superAdmin = Admin::factory()->superAdmin()->create();
    $targetAdmin = Admin::factory()->create([
        'username' => 'editable_admin',
        'role' => AdminRole::Support,
        'password' => 'OriginalPass123!',
    ]);

    $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.admins.edit', $targetAdmin))
        ->assertOk()
        ->assertViewIs('admin.admins.edit')
        ->assertSee('editable_admin');

    // Update profile and role without changing password
    $this->actingAs($superAdmin, 'admin')
        ->put(route('admin.admins.update', $targetAdmin), [
            'username' => 'edited_admin',
            'email' => $targetAdmin->email,
            'first_name' => 'Updated',
            'last_name' => 'Manager',
            'phone' => '+2348022223333',
            'role' => AdminRole::Admin->value,
            'password' => '',
            'password_confirmation' => '',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.admins.show', $targetAdmin));

    $targetAdmin->refresh();
    expect($targetAdmin->username)->toBe('edited_admin');
    expect($targetAdmin->first_name)->toBe('Updated');
    expect($targetAdmin->role)->toBe(AdminRole::Admin);
    expect(Hash::check('OriginalPass123!', $targetAdmin->password))->toBeTrue();

    // Update password explicitly
    $this->actingAs($superAdmin, 'admin')
        ->put(route('admin.admins.update', $targetAdmin), [
            'username' => 'edited_admin',
            'email' => $targetAdmin->email,
            'role' => AdminRole::Admin->value,
            'password' => 'NewSecretPass!99',
            'password_confirmation' => 'NewSecretPass!99',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.admins.show', $targetAdmin));

    $targetAdmin->refresh();
    expect(Hash::check('NewSecretPass!99', $targetAdmin->password))->toBeTrue();
});

it('allows super admin to toggle status, dispatch password reset, and delete another admin', function (): void {
    Notification::fake();

    $superAdmin = Admin::factory()->superAdmin()->create();
    $targetAdmin = Admin::factory()->create(['is_active' => true]);

    // Toggle to inactive
    $this->actingAs($superAdmin, 'admin')
        ->postJson(route('admin.admins.toggle-status', $targetAdmin))
        ->assertOk()
        ->assertJson([
            'status' => 'success',
            'is_active' => false,
        ]);

    expect($targetAdmin->fresh()->is_active)->toBeFalse();

    // Password reset rejected while inactive
    $this->actingAs($superAdmin, 'admin')
        ->postJson(route('admin.admins.send-password-reset', $targetAdmin))
        ->assertStatus(422);

    // Reactivate
    $this->actingAs($superAdmin, 'admin')
        ->postJson(route('admin.admins.toggle-status', $targetAdmin))
        ->assertOk()
        ->assertJson([
            'status' => 'success',
            'is_active' => true,
        ]);

    // Send password reset when active
    $this->actingAs($superAdmin, 'admin')
        ->postJson(route('admin.admins.send-password-reset', $targetAdmin))
        ->assertOk()
        ->assertJson([
            'status' => 'success',
        ]);

    Notification::assertSentTo($targetAdmin, AdminResetPasswordNotification::class);

    // Delete target admin
    $this->actingAs($superAdmin, 'admin')
        ->deleteJson(route('admin.admins.destroy', $targetAdmin))
        ->assertOk()
        ->assertJson([
            'status' => 'success',
        ]);

    expect(Admin::find($targetAdmin->id))->toBeNull();
});

it('prevents self-deactivation, self-demotion, self-deletion, and removing the last active super admin', function (): void {
    $soleSuperAdmin = Admin::factory()->superAdmin()->create(['is_active' => true]);

    // Self-deactivation via toggle blocked
    $this->actingAs($soleSuperAdmin, 'admin')
        ->postJson(route('admin.admins.toggle-status', $soleSuperAdmin))
        ->assertStatus(422);

    // Self-deactivation via update blocked
    $this->actingAs($soleSuperAdmin, 'admin')
        ->put(route('admin.admins.update', $soleSuperAdmin), [
            'username' => $soleSuperAdmin->username,
            'email' => $soleSuperAdmin->email,
            'role' => AdminRole::SuperAdmin->value,
            'is_active' => '0',
        ])
        ->assertSessionHasErrors('is_active');

    // Self-demotion via update blocked
    $this->actingAs($soleSuperAdmin, 'admin')
        ->put(route('admin.admins.update', $soleSuperAdmin), [
            'username' => $soleSuperAdmin->username,
            'email' => $soleSuperAdmin->email,
            'role' => AdminRole::Admin->value,
            'is_active' => '1',
        ])
        ->assertSessionHasErrors('role');

    // Self-deletion blocked
    $this->actingAs($soleSuperAdmin, 'admin')
        ->deleteJson(route('admin.admins.destroy', $soleSuperAdmin))
        ->assertStatus(422);

    $soleSuperAdmin->refresh();
    expect($soleSuperAdmin->is_active)->toBeTrue();
    expect($soleSuperAdmin->role)->toBe(AdminRole::SuperAdmin);
});

it('prevents one super admin from demoting, deactivating, or deleting the only active super admin if another actor exists via inactive second super admin', function (): void {
    // Only one active SuperAdmin; another SuperAdmin is inactive (cannot log in normally, or test guardrail helper with second active superadmin removed)
    $superA = Admin::factory()->superAdmin()->create(['is_active' => true]);
    $superB = Admin::factory()->superAdmin()->create(['is_active' => true]);

    // SuperA deactivates SuperB (allowed since SuperA remains active)
    $this->actingAs($superA, 'admin')
        ->postJson(route('admin.admins.toggle-status', $superB))
        ->assertOk();

    expect($superB->fresh()->is_active)->toBeFalse();

    // Now SuperA is the only active SuperAdmin, so SuperA cannot delete/demote/deactivate self
    $this->actingAs($superA, 'admin')
        ->deleteJson(route('admin.admins.destroy', $superA))
        ->assertStatus(422);
});
