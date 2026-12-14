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
        Schema::create('sms_activations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('reference', 64)->unique();
            $table->string('provider', 50)->index();
            $table->string('provider_activation_id', 100)->nullable()->index();
            $table->string('service_code', 32)->index();
            $table->string('service_name', 120);
            $table->unsignedInteger('country_id')->index();
            $table->string('country_name', 120);
            $table->string('country_phone_code', 16)->nullable();
            $table->string('operator', 64)->nullable();
            $table->string('phone_number', 32)->index();
            $table->string('sms_code', 64)->nullable();
            $table->text('sms_text')->nullable();
            $table->decimal('provider_cost_usd', 12, 6)->default(0);
            $table->decimal('fx_rate', 12, 4)->default(1600);
            $table->decimal('markup_percent', 8, 2)->default(25);
            $table->unsignedBigInteger('amount_kobo');
            $table->string('currency', 3)->default('NGN');
            $table->string('status', 32)->default('waiting_sms')->index();
            $table->boolean('can_resend_sms')->default(false);
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        // Register Instant SMS Verification under Korak Services (website_services)
        $now = now();
        $exists = DB::table('website_services')->where('code', 'sms')->exists();

        if (! $exists) {
            DB::table('website_services')->insert([
                'name' => 'Virtual SMS Numbers',
                'code' => 'sms',
                'category' => 'telecom',
                'description' => 'Instant virtual phone numbers for one-time SMS OTP verification across global platforms.',
                'icon' => 'ti ti-message-code',
                'is_active' => true,
                'unavailable_headline' => 'SMS Verification Service Unavailable',
                'maintenance_message' => 'Instant SMS number activation is currently undergoing maintenance. Please check back shortly.',
                'sort_order' => 7,
                'metadata' => json_encode(['channel' => 'instant_sms_activation']),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sms_activations');
    }
};
