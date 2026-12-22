<?php

use App\Enums\AdminRole;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('allows only superadmins to view system and webhook debug logs', function (): void {
    $standardAdmin = Admin::factory()->create(['role' => AdminRole::Admin]);
    $superAdmin = Admin::factory()->create(['role' => AdminRole::SuperAdmin]);

    $this->actingAs($standardAdmin, 'admin')
        ->get(route('admin.system.logs'))
        ->assertForbidden();

    $marker = 'Webhook Trace Smoke Test '.uniqid();
    Log::info($marker);

    $this->actingAs($superAdmin, 'admin')
        ->get(route('admin.system.logs', ['filter' => $marker]))
        ->assertOk()
        ->assertViewIs('admin.system.logs')
        ->assertSee($marker)
        ->assertSee('POST');
});
