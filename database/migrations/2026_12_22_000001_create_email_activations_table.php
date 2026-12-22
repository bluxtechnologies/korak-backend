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
        Schema::create('email_activations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('reference', 64)->unique();
            $table->string('batch_reference', 64)->nullable()->index();
            $table->string('provider', 50)->index();
            $table->string('provider_email_id', 100)->nullable()->index();
            $table->string('site', 120)->index();
            $table->string('domain', 120)->index();
            $table->string('email_address', 255)->index();
            $table->string('verification_code', 128)->nullable();
            $table->longText('email_message')->nullable();
            $table->decimal('provider_cost_usd', 12, 6)->default(0);
            $table->decimal('fx_rate', 12, 4)->default(1600);
            $table->decimal('markup_percent', 8, 2)->default(25);
            $table->unsignedBigInteger('amount_kobo');
            $table->string('currency', 3)->default('NGN');
            $table->string('status', 32)->default('waiting_email')->index();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        // Register Disposable Emails under Korak Services (website_services)
        $now = now();
        $exists = DB::table('website_services')->where('code', 'disposable_emails')->exists();

        if (! $exists) {
            DB::table('website_services')->insert([
                'name' => 'Disposable Emails',
                'code' => 'disposable_emails',
                'category' => 'digital',
                'description' => 'Instant temporary email addresses for receiving one-time verification codes and activation messages.',
                'icon' => 'ti ti-mail-bolt',
                'is_active' => true,
                'unavailable_headline' => 'Disposable Emails Service Unavailable',
                'maintenance_message' => 'Disposable email activations are currently undergoing maintenance. Please check back shortly.',
                'sort_order' => 8,
                'metadata' => json_encode(['channel' => 'instant_email_activation']),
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
        Schema::dropIfExists('email_activations');
    }
};
