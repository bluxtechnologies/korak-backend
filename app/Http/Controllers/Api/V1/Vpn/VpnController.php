<?php

namespace App\Http\Controllers\Api\V1\Vpn;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\VpnOrderException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Vpn\PurchaseVpnRequest;
use App\Http\Resources\Api\V1\VpnOrderResource;
use App\Http\Resources\Api\V1\VpnPlanResource;
use App\Http\Responses\ApiResponse;
use App\Models\Customer;
use App\Models\VpnOrder;
use App\Models\VpnPlan;
use App\Models\WebsiteService;
use App\Services\Vpn\VpnOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VpnController extends Controller
{
    /**
     * Create a new VpnController instance.
     */
    public function __construct(
        protected VpnOrderService $vpnOrderService,
    ) {}

    /**
     * List all active VPN plans.
     * GET /api/v1/vpn/plans
     */
    public function plans(Request $request): JsonResponse
    {
        if (! WebsiteService::isServiceActive('vpn')) {
            return WebsiteService::unavailableApiResponse(
                service: WebsiteService::findByCode('vpn'),
                fallbackCode: 'vpn',
                fallbackMessage: 'The VPN service is currently unavailable.',
            );
        }

        $brand = $request->query('brand');

        $query = VpnPlan::query()
            ->where('is_active', true)
            ->withCount('availableStockItems')
            ->orderBy('sort_order')
            ->orderBy('price_kobo');

        if (is_string($brand) && trim($brand) !== '') {
            $query->where('brand', strtolower(trim($brand)));
        }

        $plans = $query->get();

        return VpnPlanResource::collection($plans)->response();
    }

    /**
     * Purchase a VPN plan (provider-fulfilled or encrypted stock).
     * POST /api/v1/vpn/orders
     */
    public function store(PurchaseVpnRequest $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');
        $planIdentifier = (string) $request->input('plan_id');

        /** @var VpnPlan|null $plan */
        $plan = VpnPlan::where('ulid', $planIdentifier)
            ->orWhere('slug', $planIdentifier)
            ->first();

        if ($plan === null) {
            return ApiResponse::error(
                message: 'Selected VPN plan was not found.',
                code: 'plan_not_found',
                status: 404,
            );
        }

        $idempotencyKey = $request->input('idempotency_key')
            ?: $request->header('Idempotency-Key');

        try {
            $order = $this->vpnOrderService->purchase(
                customer: $customer,
                plan: $plan,
                deliveryEmail: $request->input('email') ? (string) $request->input('email') : null,
                idempotencyKey: is_string($idempotencyKey) ? $idempotencyKey : null,
            );
        } catch (InsufficientBalanceException $e) {
            return ApiResponse::error(
                message: $e->getMessage() !== '' ? $e->getMessage() : 'Insufficient wallet balance.',
                code: 'insufficient_balance',
                status: 422,
            );
        } catch (VpnOrderException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->status,
            );
        }

        return (new VpnOrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * List the authenticated customer's VPN orders.
     * GET /api/v1/vpn/orders
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));

        $orders = VpnOrder::with('plan')
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->paginate($perPage);

        return VpnOrderResource::collection($orders)->response();
    }

    /**
     * Show a single VPN order (deliverables remain masked).
     * GET /api/v1/vpn/orders/{reference}
     */
    public function show(Request $request, string $reference): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        /** @var VpnOrder|null $order */
        $order = VpnOrder::with('plan')
            ->where('customer_id', $customer->id)
            ->where(function ($q) use ($reference): void {
                $q->where('reference', $reference)
                    ->orWhere('ulid', $reference);
            })
            ->first();

        if ($order === null) {
            return ApiResponse::error(
                message: 'Resource not found.',
                code: 'not_found',
                status: 404,
            );
        }

        return (new VpnOrderResource($order))->response();
    }

    /**
     * Audited reveal of encrypted VPN credentials / delivery details.
     * POST /api/v1/vpn/orders/{reference}/reveal
     */
    public function reveal(Request $request, string $reference): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        /** @var VpnOrder|null $order */
        $order = VpnOrder::where('customer_id', $customer->id)
            ->where(function ($q) use ($reference): void {
                $q->where('reference', $reference)
                    ->orWhere('ulid', $reference);
            })
            ->first();

        if ($order === null) {
            return ApiResponse::error(
                message: 'Resource not found.',
                code: 'not_found',
                status: 404,
            );
        }

        try {
            $deliverables = $this->vpnOrderService->revealDeliverables($customer, $order);
        } catch (VpnOrderException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->status,
            );
        }

        return ApiResponse::success([
            'reference' => $order->reference,
            'status' => $order->status->value,
            'deliverables' => $deliverables,
            'reveal_count' => $order->fresh()->reveal_count,
        ]);
    }
}
