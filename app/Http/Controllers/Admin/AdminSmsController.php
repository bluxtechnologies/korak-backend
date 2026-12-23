<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEventName;
use App\Enums\SmsActivationStatus;
use App\Exceptions\SmsActivationException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\SmsActivation;
use App\Models\WebsiteService;
use App\Services\Audit\AuditLogger;
use App\Services\Sms\SmsActivationService;
use App\Services\Sms\SmsProviderManager;
use App\Services\Sms\SmsSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminSmsController extends Controller
{
    /**
     * Create a new AdminSmsController instance.
     */
    public function __construct(
        protected SmsActivationService $smsService,
        protected SmsSettingsService $settings,
        protected SmsProviderManager $providerManager,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Display the instant SMS activations console and KPI overview.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = SmsActivation::with('customer')->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('ulid', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('service_code', 'like', "%{$search}%")
                    ->orWhere('service_name', 'like', "%{$search}%")
                    ->orWhere('country_name', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search): void {
                        $cq->where('username', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '' && SmsActivationStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $activations = $query->paginate(20)->withQueryString();

        $totalCount = SmsActivation::count();
        $waitingCount = SmsActivation::where('status', SmsActivationStatus::WAITING_SMS->value)->count();
        $completedCount = SmsActivation::where('status', SmsActivationStatus::COMPLETED->value)->count();
        $cancelledCount = SmsActivation::where('status', SmsActivationStatus::CANCELLED->value)->count();
        $completedRevenueKobo = (int) SmsActivation::where('status', SmsActivationStatus::COMPLETED->value)->sum('amount_kobo');

        return view('admin.sms.index', [
            'activations' => $activations,
            'statuses' => SmsActivationStatus::cases(),
            'search' => $search,
            'statusFilter' => $status,
            'totalCount' => $totalCount,
            'waitingCount' => $waitingCount,
            'completedCount' => $completedCount,
            'cancelledCount' => $cancelledCount,
            'completedRevenueKobo' => $completedRevenueKobo,
            'korakSmsService' => WebsiteService::findByCode('sms'),
            'hasApiKey' => $this->settings->hasApiKey(),
        ]);
    }

    /**
     * Show the SMS provider & pricing configuration page.
     */
    public function settings(): View
    {
        return view('admin.sms.settings', [
            'config' => $this->settings->summary(),
            'drivers' => $this->providerManager->availableDrivers(),
            'korakSmsService' => WebsiteService::findByCode('sms'),
            'webhookUrl' => url('/api/v1/webhooks/sms'),
        ]);
    }

    /**
     * Persist updated SMS provider credentials, URLs, and NGN pricing rules.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $drivers = array_keys($this->providerManager->availableDrivers());

        $validated = $request->validate([
            'driver' => ['required', 'string', Rule::in($drivers)],
            'base_url' => ['required', 'url', 'max:255'],
            'legacy_url' => ['required', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'webhook_ips' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'clear_webhook_secret' => ['nullable', 'boolean'],
            'fx_rate' => ['required', 'numeric', 'min:1', 'max:100000'],
            'markup_percent' => ['required', 'numeric', 'min:0', 'max:1000'],
            'flat_fee_ngn' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'min_price_ngn' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'timeout' => ['nullable', 'integer', 'min:5', 'max:120'],
        ]);

        $this->settings->updateFromAdmin($validated);

        /** @var Admin $actor */
        $actor = $request->user('admin');

        $this->auditLogger->log(
            event: AuditEventName::SMS_SETTINGS_UPDATED,
            actor: $actor,
            metadata: [
                'driver' => $validated['driver'],
                'base_url' => $validated['base_url'],
                'fx_rate' => (float) $validated['fx_rate'],
                'markup_percent' => (float) $validated['markup_percent'],
                'api_key_updated' => ! empty($validated['api_key']),
            ],
        );

        return redirect()
            ->route('admin.sms.settings')
            ->with('success', 'SMS verification provider and pricing settings updated successfully.');
    }

    /**
     * Test provider connectivity and return live merchant USD balance.
     */
    public function testConnection(): JsonResponse
    {
        $result = $this->providerManager->driver()->getBalance();

        if (($result['status'] ?? 'error') !== 'success') {
            return response()->json([
                'status' => 'error',
                'message' => $result['message'] ?? 'Connection test failed.',
            ], 422);
        }

        $balance = (float) ($result['balance'] ?? 0);

        return response()->json([
            'status' => 'success',
            'balance' => $balance,
            'balance_formatted' => '$'.number_format($balance, 2),
            'currency' => $result['currency'] ?? 'USD',
            'message' => 'Connected successfully. Live float: $'.number_format($balance, 2),
        ]);
    }

    /**
     * Manually poll upstream provider for OTP on an open activation.
     */
    public function sync(SmsActivation $activation): RedirectResponse
    {
        $this->smsService->syncOtp($activation);

        return back()->with('success', "Synchronized OTP status for {$activation->reference}.");
    }

    /**
     * Force-cancel an open activation and refund the customer wallet.
     */
    public function cancel(SmsActivation $activation): RedirectResponse
    {
        try {
            $this->smsService->cancelAndRefund($activation, forceAdmin: true);

            return back()->with('success', "Activation {$activation->reference} cancelled and customer wallet refunded.");
        } catch (SmsActivationException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
