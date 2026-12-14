<?php

namespace App\Console\Commands;

use App\Enums\SmsActivationStatus;
use App\Models\SmsActivation;
use App\Services\Sms\SmsActivationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcileSmsActivationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sms:reconcile';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize open instant SMS activations and expire/refund timed-out requests.';

    /**
     * Execute the console command.
     */
    public function handle(SmsActivationService $smsService): int
    {
        $openActivations = SmsActivation::query()
            ->where('status', SmsActivationStatus::WAITING_SMS->value)
            ->whereNotNull('provider_activation_id')
            ->limit(100)
            ->get();

        $processed = 0;

        foreach ($openActivations as $activation) {
            try {
                $smsService->syncOtp($activation);
                $processed++;
            } catch (Throwable $e) {
                Log::warning('SMS activation reconciliation failed', [
                    'reference' => $activation->reference,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Reconciled {$processed} open SMS activation(s).");

        return self::SUCCESS;
    }
}
