<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditEventName;
use App\Enums\VpnFulfillmentType;
use App\Enums\VpnOrderStatus;
use App\Enums\VpnStockStatus;
use App\Exceptions\VpnOrderException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\VpnOrder;
use App\Models\VpnPlan;
use App\Models\VpnStockItem;
use App\Models\WebsiteService;
use App\Services\Audit\AuditLogger;
use App\Services\Vpn\VpnOrderService;
use App\Services\Vpn\VpnProviderManager;
use App\Services\Vpn\VpnSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminVpnController extends Controller
{
    /**
     * Create a new AdminVpnController instance.
     */
    public function __construct(
        protected VpnOrderService $vpnOrderService,
        protected VpnSettingsService $settings,
        protected VpnProviderManager $providerManager,
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Display the VPN orders console & KPI overview.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $query = VpnOrder::with(['customer', 'plan'])->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('ulid', 'like', "%{$search}%")
                    ->orWhere('delivery_email', 'like', "%{$search}%")
                    ->orWhere('provider_order_id', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search): void {
                        $cq->where('username', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status !== '' && VpnOrderStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        $orders = $query->paginate(20)->withQueryString();

        return view('admin.vpn.index', [
            'orders' => $orders,
            'statuses' => VpnOrderStatus::cases(),
            'search' => $search,
            'statusFilter' => $status,
            'totalCount' => VpnOrder::count(),
            'activeCount' => VpnOrder::whereIn('status', [VpnOrderStatus::ACTIVE->value, VpnOrderStatus::RENEWED->value])->count(),
            'pendingCount' => VpnOrder::where('status', VpnOrderStatus::PENDING->value)->count(),
            'availableStockCount' => VpnStockItem::where('status', VpnStockStatus::AVAILABLE->value)->count(),
            'revenueKobo' => (int) VpnOrder::whereIn('status', [VpnOrderStatus::ACTIVE->value, VpnOrderStatus::RENEWED->value])->sum('amount_kobo'),
            'korakVpnService' => WebsiteService::findByCode('vpn'),
            'hasApiKey' => $this->settings->hasApiKey(),
        ]);
    }

    /**
     * Sync a provider-fulfilled VPN order status.
     */
    public function sync(VpnOrder $order): RedirectResponse
    {
        try {
            $updated = $this->vpnOrderService->syncOrderStatus($order);

            return back()->with('success', "Order {$updated->reference} synced (Status: {$updated->status->value}).");
        } catch (VpnOrderException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Manually refund a VPN order to the customer's wallet.
     */
    public function refund(VpnOrder $order): RedirectResponse
    {
        $updated = $this->vpnOrderService->refundOrder($order, 'Manual admin refund');

        return back()->with('success', "Order {$updated->reference} refunded.");
    }

    /**
     * Display VPN plans management page.
     */
    public function plans(): View
    {
        $plans = VpnPlan::withCount([
            'stockItems as available_stock_count' => fn ($q) => $q->where('status', VpnStockStatus::AVAILABLE->value),
            'stockItems as sold_stock_count' => fn ($q) => $q->where('status', VpnStockStatus::SOLD->value),
        ])->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.vpn.plans', [
            'plans' => $plans,
            'fulfillmentTypes' => VpnFulfillmentType::cases(),
        ]);
    }

    /**
     * Store a new VPN plan.
     */
    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:80'],
            'duration_label' => ['required', 'string', 'max:80'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'fulfillment_type' => ['required', Rule::in(array_column(VpnFulfillmentType::cases(), 'value'))],
            'provider_plan_code' => ['nullable', 'string', 'max:80'],
            'price_ngn' => ['required', 'numeric', 'min:50'],
            'cost_ngn' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $slugBase = Str::slug($validated['brand'].'-'.$validated['duration_label'].'-'.$validated['fulfillment_type']);
        $slug = $slugBase;
        $counter = 1;
        while (VpnPlan::where('slug', $slug)->exists()) {
            $slug = $slugBase.'-'.$counter++;
        }

        VpnPlan::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'brand' => strtolower(trim($validated['brand'])),
            'duration_label' => $validated['duration_label'],
            'duration_months' => $validated['duration_months'] ?? null,
            'fulfillment_type' => $validated['fulfillment_type'],
            'provider_plan_code' => $validated['provider_plan_code'] ?? null,
            'price_kobo' => (int) round((float) $validated['price_ngn'] * 100),
            'cost_kobo' => isset($validated['cost_ngn']) ? (int) round((float) $validated['cost_ngn'] * 100) : null,
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return back()->with('success', 'VPN plan created successfully.');
    }

    /**
     * Toggle a VPN plan active/inactive status.
     */
    public function togglePlan(VpnPlan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('success', "Plan {$plan->name} updated.");
    }

    /**
     * Display the encrypted VPN stock inventory page.
     */
    public function stock(Request $request): View
    {
        $planFilter = $request->query('plan_id');
        $statusFilter = $request->query('status');

        $query = VpnStockItem::with('plan')->latest('id');

        if (is_numeric($planFilter)) {
            $query->where('vpn_plan_id', (int) $planFilter);
        }

        if (is_string($statusFilter) && VpnStockStatus::tryFrom($statusFilter) !== null) {
            $query->where('status', $statusFilter);
        }

        return view('admin.vpn.stock', [
            'stockItems' => $query->paginate(25)->withQueryString(),
            'stockPlans' => VpnPlan::where('fulfillment_type', VpnFulfillmentType::STOCK->value)->orderBy('name')->get(),
            'statuses' => VpnStockStatus::cases(),
            'planFilter' => $planFilter,
            'statusFilter' => $statusFilter,
        ]);
    }

    /**
     * Store single or bulk encrypted VPN stock items.
     */
    public function storeStock(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vpn_plan_id' => ['required', 'integer', 'exists:vpn_plans,id'],
            'bulk_lines' => ['nullable', 'string', 'max:50000'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'activation_code' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'batch_reference' => ['nullable', 'string', 'max:80'],
        ]);

        /** @var Admin|null $admin */
        $admin = $request->user('admin');
        $batchRef = $validated['batch_reference'] ?: 'BATCH-'.strtoupper(Str::random(6));
        $added = 0;

        if (! empty($validated['bulk_lines'])) {
            $lines = preg_split('/\r\n|\r|\n/', trim((string) $validated['bulk_lines'])) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                $payload = ['delivery_method' => 'credentials'];
                if (str_contains($line, ':')) {
                    [$user, $pass] = array_pad(explode(':', $line, 3), 2, '');
                    $payload['username'] = trim($user);
                    $payload['password'] = trim($pass);
                } else {
                    $payload['activation_code'] = $line;
                }

                VpnStockItem::create([
                    'vpn_plan_id' => (int) $validated['vpn_plan_id'],
                    'status' => VpnStockStatus::AVAILABLE,
                    'encrypted_payload' => $payload,
                    'batch_reference' => $batchRef,
                    'created_by_admin_id' => $admin?->id,
                ]);
                $added++;
            }
        } elseif (! empty($validated['username']) || ! empty($validated['activation_code'])) {
            $payload = array_filter([
                'delivery_method' => 'credentials',
                'username' => $validated['username'] ?? null,
                'password' => $validated['password'] ?? null,
                'activation_code' => $validated['activation_code'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ], fn ($v): bool => $v !== null && $v !== '');

            VpnStockItem::create([
                'vpn_plan_id' => (int) $validated['vpn_plan_id'],
                'status' => VpnStockStatus::AVAILABLE,
                'encrypted_payload' => $payload,
                'batch_reference' => $batchRef,
                'created_by_admin_id' => $admin?->id,
            ]);
            $added = 1;
        } else {
            return back()->with('error', 'Provide either single credential fields or bulk lines.');
        }

        if ($added > 0) {
            $this->auditLogger->log(
                event: AuditEventName::VPN_STOCK_ADDED,
                actor: $admin,
                metadata: [
                    'vpn_plan_id' => (int) $validated['vpn_plan_id'],
                    'count' => $added,
                    'batch_reference' => $batchRef,
                ],
            );
        }

        return back()->with('success', "Encrypted and added {$added} VPN stock item(s).");
    }

    /**
     * Disable an available VPN stock item.
     */
    public function disableStock(VpnStockItem $stockItem): RedirectResponse
    {
        if ($stockItem->status === VpnStockStatus::SOLD) {
            return back()->with('error', 'Sold stock items cannot be disabled.');
        }

        $stockItem->update(['status' => VpnStockStatus::DISABLED]);

        return back()->with('success', 'Stock item disabled.');
    }

    /**
     * Display the dynamic VPN provider settings page.
     */
    public function settings(): View
    {
        return view('admin.vpn.settings', [
            'drivers' => $this->providerManager->availableDrivers(),
            'driver' => $this->settings->getDriver(),
            'environment' => $this->settings->getEnvironment(),
            'baseUrl' => $this->settings->getBaseUrl(),
            'timeout' => $this->settings->getTimeout(),
            'hasApiKey' => $this->settings->hasApiKey(),
            'hasSigningSecret' => $this->settings->hasSigningSecret(),
            'hasWebhookSecret' => $this->settings->hasWebhookSecret(),
            'webhookUrl' => url('/api/v1/webhooks/vpn'),
        ]);
    }

    /**
     * Update dynamic VPN provider settings.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'driver' => ['required', Rule::in(array_keys($this->providerManager->availableDrivers()))],
            'environment' => ['required', Rule::in(['sandbox', 'live'])],
            'base_url' => ['required', 'url', 'max:255'],
            'timeout' => ['required', 'integer', 'min:5', 'max:60'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'signing_secret' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $this->settings->updateSettings($validated);

        /** @var Admin|null $admin */
        $admin = $request->user('admin');

        $this->auditLogger->log(
            event: AuditEventName::VPN_SETTINGS_UPDATED,
            actor: $admin,
            metadata: [
                'driver' => $validated['driver'],
                'environment' => $validated['environment'],
                'base_url' => $validated['base_url'],
            ],
        );

        return back()->with('success', 'VPN provider settings saved successfully.');
    }

    /**
     * Test connectivity & balance against the active VPN provider.
     */
    public function testConnection(): JsonResponse
    {
        $driver = $this->providerManager->driver();
        $ping = $driver->ping();

        if (! ($ping['ok'] ?? false)) {
            return response()->json([
                'status' => 'error',
                'message' => $ping['message'] ?? 'Provider ping failed.',
            ], 502);
        }

        $balance = $driver->getBalance();

        return response()->json([
            'status' => 'success',
            'message' => 'Connected to VPN provider ('.($ping['environment'] ?? 'unknown').').',
            'data' => [
                'environment' => $ping['environment'] ?? null,
                'maintenance' => $ping['maintenance'] ?? false,
                'balance' => $balance['balance'] ?? null,
                'currency' => $balance['currency'] ?? 'NGN',
            ],
        ]);
    }
}
