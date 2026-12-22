<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEventName;
use App\Enums\EmailActivationStatus;
use App\Exceptions\EmailActivationException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\EmailActivation;
use App\Models\WebsiteService;
use App\Services\Audit\AuditLogger;
use App\Services\Email\EmailActivationService;
use App\Services\Email\EmailProviderManager;
use App\Services\Email\EmailSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminEmailController extends Controller
{
    /**
     * Create a new AdminEmailController instance.
     */
    public function __construct(
        protected EmailActivationService $emailService,
        protected EmailSettingsService $settings,
        protected EmailProviderManager $providerManager,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Display the disposable email activations console and KPI overview.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = EmailActivation::with('customer')->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('batch_reference', 'like', "%{$search}%")
                    ->orWhere('email_address', 'like', "%{$search}%")
                    ->orWhere('site', 'like', "%{$search}%")
                    ->orWhere('domain', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search): void {
                        $cq->where('username', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '' && EmailActivationStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $activations = $query->paginate(20)->withQueryString();

        return view('admin.emails.index', [
            'activations' => $activations,
            'statuses' => EmailActivationStatus::cases(),
            'search' => $search,
            'statusFilter' => $status,
            'totalCount' => EmailActivation::count(),
            'waitingCount' => EmailActivation::where('status', EmailActivationStatus::WAITING_EMAIL->value)->count(),
            'completedCount' => EmailActivation::where('status', EmailActivationStatus::COMPLETED->value)->count(),
            'cancelledCount' => EmailActivation::where('status', EmailActivationStatus::CANCELLED->value)->count(),
            'completedRevenueKobo' => (int) EmailActivation::where('status', EmailActivationStatus::COMPLETED->value)->sum('amount_kobo'),
            'korakEmailService' => WebsiteService::findByCode('disposable_emails'),
            'hasApiKey' => $this->settings->hasApiKey(),
        ]);
    }

    /**
     * Show the disposable email provider & pricing configuration page.
     */
    public function settings(): View
    {
        return view('admin.emails.settings', [
            'config' => $this->settings->summary(),
            'drivers' => $this->providerManager->availableDrivers(),
            'korakEmailService' => WebsiteService::findByCode('disposable_emails'),
        ]);
    }

    /**
     * Persist updated disposable email provider settings and NGN pricing rules.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $drivers = array_keys($this->providerManager->availableDrivers());

        $validated = $request->validate([
            'driver' => ['required', 'string', Rule::in($drivers)],
            'base_url' => ['nullable', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'clear_api_key' => ['nullable', 'boolean'],
            'fx_rate' => ['required', 'numeric', 'min:100', 'max:100000'],
            'markup_percent' => ['required', 'numeric', 'min:0', 'max:500'],
            'flat_fee_ngn' => ['required', 'numeric', 'min:0', 'max:50000'],
            'min_price_ngn' => ['required', 'numeric', 'min:0', 'max:50000'],
            'timeout' => ['required', 'integer', 'min:5', 'max:60'],
        ]);

        $this->settings->updateSettings($validated);

        /** @var Admin $admin */
        $admin = $request->user('admin');
        $this->auditLogger->log(
            event: AuditEventName::EMAIL_SETTINGS_UPDATED,
            actor: $admin,
            metadata: [
                'driver' => $validated['driver'],
                'fx_rate' => (float) $validated['fx_rate'],
                'markup_percent' => (float) $validated['markup_percent'],
                'flat_fee_ngn' => (float) $validated['flat_fee_ngn'],
                'min_price_ngn' => (float) $validated['min_price_ngn'],
                'api_key_updated' => ! empty($validated['api_key']),
            ],
        );

        return redirect()
            ->route('admin.emails.settings')
            ->with('status', 'Disposable email provider and pricing settings saved.');
    }

    /**
     * Live-test the email activation provider connection using a sample domain query.
     */
    public function testConnection(Request $request): JsonResponse
    {
        $site = trim((string) $request->input('site', 'telegram.com')) ?: 'telegram.com';
        $result = $this->providerManager->driver()->getDomains($site);

        if (($result['status'] ?? 'error') !== 'success') {
            return response()->json([
                'status' => 'error',
                'message' => (string) ($result['message'] ?? 'Connection test failed.'),
            ], 422);
        }

        $domains = $result['data'] ?? [];

        return response()->json([
            'status' => 'success',
            'message' => 'Connected! Found '.count($domains)." available email domain(s) for {$site}.",
            'domains_count' => count($domains),
        ]);
    }

    /**
     * Force-sync a waiting email activation against the upstream provider.
     */
    public function sync(EmailActivation $activation): RedirectResponse
    {
        $updated = $this->emailService->syncStatus($activation);

        return back()->with('status', "Synced {$updated->reference}: {$updated->status->label()}.");
    }

    /**
     * Force-cancel a waiting email activation and refund the customer.
     */
    public function cancel(EmailActivation $activation): RedirectResponse
    {
        if (! $activation->customer) {
            return back()->withErrors(['email' => 'Customer record not found for this activation.']);
        }

        try {
            $cancelled = $this->emailService->cancel($activation->customer, $activation, 'Cancelled by administrator');

            return back()->with('status', "Cancelled {$cancelled->reference} and refunded ₦".number_format($cancelled->amountNaira(), 2).'.');
        } catch (EmailActivationException $e) {
            return back()->withErrors(['email' => $e->getMessage()]);
        }
    }
}
