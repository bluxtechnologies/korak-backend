<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vpn_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('ulid', 26)->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('brand')->index();
            $table->string('duration_label');
            $table->unsignedInteger('duration_months')->nullable();
            $table->string('fulfillment_type', 20)->default('provider')->index();
            $table->string('provider_plan_code')->nullable();
            $table->unsignedBigInteger('price_kobo');
            $table->unsignedBigInteger('cost_kobo')->nullable();
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('vpn_stock_items', function (Blueprint $table): void {
            $table->id();
            $table->string('ulid', 26)->unique();
            $table->foreignId('vpn_plan_id')
                ->constrained('vpn_plans')
                ->cascadeOnDelete();
            $table->string('status', 20)->default('available')->index();
            $table->text('encrypted_payload');
            $table->string('batch_reference')->nullable()->index();
            $table->unsignedBigInteger('vpn_order_id')->nullable()->index();
            $table->foreignId('created_by_admin_id')
                ->nullable()
                ->constrained('admins')
                ->nullOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vpn_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('ulid', 26)->unique();
            $table->string('reference')->unique();
            $table->foreignId('customer_id')
                ->constrained('customers')
                ->cascadeOnDelete();
            $table->foreignId('vpn_plan_id')
                ->constrained('vpn_plans')
                ->restrictOnDelete();
            $table->foreignId('vpn_stock_item_id')
                ->nullable()
                ->constrained('vpn_stock_items')
                ->nullOnDelete();
            $table->string('fulfillment_type', 20)->index();
            $table->string('provider_driver')->nullable()->index();
            $table->string('provider_order_id')->nullable()->index();
            $table->string('provider_environment', 20)->nullable();
            $table->string('client_reference', 80)->unique();
            $table->string('delivery_email')->nullable();
            $table->unsignedBigInteger('amount_kobo');
            $table->unsignedBigInteger('refunded_amount_kobo')->default(0);
            $table->string('currency', 3)->default('NGN');
            $table->string('status', 20)->default('pending')->index();
            $table->text('encrypted_deliverables')->nullable();
            $table->json('provider_metadata')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('revealed_at')->nullable();
            $table->unsignedInteger('reveal_count')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('vpn_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_driver', 50);
            $table->string('event_id', 120);
            $table->string('event_type', 60);
            $table->string('provider_order_id', 120)->nullable()->index();
            $table->string('payload_hash', 64);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider_driver', 'event_id']);
        });

        if (Schema::hasTable('website_services') && ! DB::table('website_services')->where('code', 'vpn')->exists()) {
            DB::table('website_services')->insert([
                'name' => 'VPN & Logs',
                'code' => 'vpn',
                'category' => 'digital',
                'description' => 'Automated VPN subscriptions and encrypted VPN account logs.',
                'icon' => 'ti ti-shield-lock',
                'is_active' => true,
                'unavailable_headline' => 'VPN Service Unavailable',
                'maintenance_message' => 'VPN purchases are temporarily unavailable due to maintenance. Please check back shortly.',
                'sort_order' => 6,
                'metadata' => json_encode(['dynamic_provider' => true]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vpn_webhook_events');
        Schema::dropIfExists('vpn_orders');
        Schema::dropIfExists('vpn_stock_items');
        Schema::dropIfExists('vpn_plans');
    }
};
