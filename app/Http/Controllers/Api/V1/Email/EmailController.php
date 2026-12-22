<?php

namespace App\Http\Controllers\Api\V1\Email;

use App\Exceptions\EmailActivationException;
use App\Exceptions\InsufficientBalanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Email\PurchaseEmailActivationRequest;
use App\Http\Requests\Api\V1\Email\PurchaseEmailBatchRequest;
use App\Http\Resources\Api\V1\EmailActivationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Customer;
use App\Models\EmailActivation;
use App\Services\Email\EmailActivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailController extends Controller
{
    /**
     * Create a new EmailController instance.
     */
    public function __construct(
        protected EmailActivationService $emailService,
    ) {}

    /**
     * Fetch available disposable email domains & NGN pricing for a target site.
     * GET /api/v1/emails/domains?site=telegram.com
     */
    public function domains(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'site' => ['required', 'string', 'max:120'],
        ]);

        $result = $this->emailService->getPricedDomains($validated['site']);

        if (($result['status'] ?? 'error') !== 'success') {
            return ApiResponse::error(
                message: (string) ($result['message'] ?? 'Unable to retrieve email domains.'),
                code: (string) ($result['code'] ?? 'email_domains_failed'),
                status: 502,
            );
        }

        return ApiResponse::success($result['data'] ?? []);
    }

    /**
     * Purchase a single disposable email activation.
     * POST /api/v1/emails/activations
     */
    public function store(PurchaseEmailActivationRequest $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');
        $validated = $request->validated();

        try {
            $activation = $this->emailService->purchase(
                customer: $customer,
                site: (string) $validated['site'],
                domain: (string) $validated['domain'],
                maxPriceUsd: isset($validated['max_price_usd']) ? (float) $validated['max_price_usd'] : null,
            );

            return ApiResponse::success(
                data: new EmailActivationResource($activation),
                meta: ['message' => 'Disposable email allocated successfully.'],
                status: 201,
            );
        } catch (InsufficientBalanceException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: 'insufficient_balance',
                status: 422,
            );
        } catch (EmailActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }

    /**
     * Purchase multiple disposable email activations in bulk (1 to 10).
     * POST /api/v1/emails/activations/batch
     */
    public function storeBatch(PurchaseEmailBatchRequest $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');
        $validated = $request->validated();

        try {
            $activations = $this->emailService->purchaseBatch(
                customer: $customer,
                site: (string) $validated['site'],
                domain: (string) $validated['domain'],
                count: (int) $validated['count'],
                maxPriceUsd: isset($validated['max_price_usd']) ? (float) $validated['max_price_usd'] : null,
            );

            return ApiResponse::success(
                data: [
                    'batch_reference' => $activations->first()?->batch_reference,
                    'count' => $activations->count(),
                    'activations' => EmailActivationResource::collection($activations),
                ],
                meta: ['message' => "{$activations->count()} disposable email(s) allocated successfully."],
                status: 201,
            );
        } catch (InsufficientBalanceException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: 'insufficient_balance',
                status: 422,
            );
        } catch (EmailActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }

    /**
     * List the authenticated customer's disposable email activations.
     * GET /api/v1/emails/activations
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $query = EmailActivation::where('customer_id', $customer->id)->latest();

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('batch_reference')) {
            $query->where('batch_reference', (string) $request->query('batch_reference'));
        }

        $activations = $query->paginate(min((int) $request->query('per_page', 15), 50));
        $activations->setCollection(
            $activations->getCollection()->map(fn (EmailActivation $item): EmailActivationResource => new EmailActivationResource($item))
        );

        return ApiResponse::paginated($activations);
    }

    /**
     * Show a single disposable email activation (auto-syncs status if still waiting).
     * GET /api/v1/emails/activations/{reference}
     */
    public function show(Request $request, string $reference): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $activation = EmailActivation::where('customer_id', $customer->id)
            ->where('reference', $reference)
            ->first();

        if (! $activation) {
            return ApiResponse::error(
                message: 'Email activation not found.',
                code: 'email_activation_not_found',
                status: 404,
            );
        }

        if ($activation->status->isOpen()) {
            $activation = $this->emailService->syncStatus($activation);
        }

        return ApiResponse::success(new EmailActivationResource($activation));
    }

    /**
     * Reorder an existing disposable email activation.
     * POST /api/v1/emails/activations/{reference}/reorder
     */
    public function reorder(Request $request, string $reference): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $activation = EmailActivation::where('customer_id', $customer->id)
            ->where('reference', $reference)
            ->first();

        if (! $activation) {
            return ApiResponse::error(
                message: 'Email activation not found.',
                code: 'email_activation_not_found',
                status: 404,
            );
        }

        try {
            $reordered = $this->emailService->reorder($customer, $activation);

            return ApiResponse::success(
                data: new EmailActivationResource($reordered),
                meta: ['message' => 'Email activation reordered successfully.'],
                status: 201,
            );
        } catch (InsufficientBalanceException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: 'insufficient_balance',
                status: 422,
            );
        } catch (EmailActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }

    /**
     * Cancel a waiting disposable email activation and refund the customer's wallet.
     * POST /api/v1/emails/activations/{reference}/cancel
     */
    public function cancel(Request $request, string $reference): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $activation = EmailActivation::where('customer_id', $customer->id)
            ->where('reference', $reference)
            ->first();

        if (! $activation) {
            return ApiResponse::error(
                message: 'Email activation not found.',
                code: 'email_activation_not_found',
                status: 404,
            );
        }

        try {
            $cancelled = $this->emailService->cancel($customer, $activation);

            return ApiResponse::success(
                data: new EmailActivationResource($cancelled),
                meta: ['message' => 'Email activation cancelled and wallet refunded.'],
            );
        } catch (EmailActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }
}
