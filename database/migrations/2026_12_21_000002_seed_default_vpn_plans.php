<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('vpn_plans')) {
            return;
        }

        if (DB::table('vpn_plans')->count() > 0) {
            return;
        }

        $now = now();

        DB::table('vpn_plans')->insert([
            [
                'ulid' => (string) Str::ulid(),
                'name' => 'PureVPN 1 Month',
                'slug' => 'purevpn-1-month-provider',
                'brand' => 'purevpn',
                'duration_label' => '1 Month',
                'duration_months' => 1,
                'fulfillment_type' => 'provider',
                'provider_plan_code' => '1',
                'price_kobo' => 350000,
                'cost_kobo' => 250000,
                'description' => 'Automated 1-month PureVPN subscription delivered directly to your email.',
                'features' => json_encode(['Multi-device support', 'Instant automated delivery', 'High-speed global servers']),
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'ulid' => (string) Str::ulid(),
                'name' => 'PureVPN 3 Months',
                'slug' => 'purevpn-3-months-provider',
                'brand' => 'purevpn',
                'duration_label' => '3 Months',
                'duration_months' => 3,
                'fulfillment_type' => 'provider',
                'provider_plan_code' => '3',
                'price_kobo' => 850000,
                'cost_kobo' => 650000,
                'description' => 'Automated 3-month PureVPN subscription delivered directly to your email.',
                'features' => json_encode(['Multi-device support', 'Instant automated delivery', 'High-speed global servers']),
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'ulid' => (string) Str::ulid(),
                'name' => 'PureVPN 6 Months',
                'slug' => 'purevpn-6-months-provider',
                'brand' => 'purevpn',
                'duration_label' => '6 Months',
                'duration_months' => 6,
                'fulfillment_type' => 'provider',
                'provider_plan_code' => '6',
                'price_kobo' => 1500000,
                'cost_kobo' => 1200000,
                'description' => 'Automated 6-month PureVPN subscription delivered directly to your email.',
                'features' => json_encode(['Multi-device support', 'Instant automated delivery', 'High-speed global servers']),
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'ulid' => (string) Str::ulid(),
                'name' => 'PureVPN 12 Months',
                'slug' => 'purevpn-12-months-provider',
                'brand' => 'purevpn',
                'duration_label' => '12 Months',
                'duration_months' => 12,
                'fulfillment_type' => 'provider',
                'provider_plan_code' => '12',
                'price_kobo' => 2600000,
                'cost_kobo' => 2000000,
                'description' => 'Automated 12-month PureVPN subscription delivered directly to your email.',
                'features' => json_encode(['Multi-device support', 'Instant automated delivery', 'High-speed global servers']),
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'ulid' => (string) Str::ulid(),
                'name' => 'ExpressVPN 1 Month',
                'slug' => 'expressvpn-1-month-stock',
                'brand' => 'expressvpn',
                'duration_label' => '1 Month',
                'duration_months' => 1,
                'fulfillment_type' => 'stock',
                'provider_plan_code' => null,
                'price_kobo' => 750000,
                'cost_kobo' => 600000,
                'description' => 'ExpressVPN 1-month account log with instant encrypted credential reveal.',
                'features' => json_encode(['Instant credential reveal', 'AES-256 encrypted vault', 'High-speed streaming']),
                'is_active' => true,
                'sort_order' => 5,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'ulid' => (string) Str::ulid(),
                'name' => 'Surfshark VPN 1 Month',
                'slug' => 'surfshark-1-month-stock',
                'brand' => 'surfshark',
                'duration_label' => '1 Month',
                'duration_months' => 1,
                'fulfillment_type' => 'stock',
                'provider_plan_code' => null,
                'price_kobo' => 750000,
                'cost_kobo' => 600000,
                'description' => 'Surfshark VPN 1-month multi-device account log with instant encrypted reveal.',
                'features' => json_encode(['Multiple devices', 'Instant credential reveal', 'AES-256 encrypted vault']),
                'is_active' => true,
                'sort_order' => 6,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('vpn_plans')) {
            return;
        }

        DB::table('vpn_plans')->whereIn('slug', [
            'purevpn-1-month-provider',
            'purevpn-3-months-provider',
            'purevpn-6-months-provider',
            'purevpn-12-months-provider',
            'expressvpn-1-month-stock',
            'surfshark-1-month-stock',
        ])->delete();
    }
};
