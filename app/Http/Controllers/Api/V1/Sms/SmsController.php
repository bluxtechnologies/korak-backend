<?php

namespace App\Http\Controllers\Api\V1\Sms;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\SmsActivationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Sms\PurchaseSmsActivationRequest;
use App\Http\Resources\Api\V1\SmsActivationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Customer;
use App\Models\SmsActivation;
use App\Services\Sms\SmsActivationService;
use App\Services\Sms\SmsProviderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmsController extends Controller
{
    /**
     * Create a new SmsController instance.
     */
    public function __construct(
        protected SmsActivationService $smsService,
        protected SmsProviderManager $providerManager,
    ) {}

    /**
     * Retrieve supported countries for instant SMS activations.
     * GET /api/v1/sms/countries
     */
    public function countries(): JsonResponse
    {
        $result = $this->smsService->getCountries();

        if (($result['status'] ?? 'error') !== 'success') {
            return ApiResponse::error(
                message: (string) ($result['message'] ?? 'Unable to retrieve countries.'),
                code: (string) ($result['code'] ?? 'sms_countries_failed'),
                status: 502,
            );
        }

        return ApiResponse::success($result['data'] ?? []);
    }

    /**
     * Retrieve supported target platforms/services for instant SMS activations.
     * GET /api/v1/sms/services
     */
    public function services(Request $request): JsonResponse
    {
        $countryId = $request->query('country_id');
        $result = $this->smsService->getServices(is_numeric($countryId) ? (int) $countryId : null);

        if (($result['status'] ?? 'error') !== 'success') {
            return ApiResponse::error(
                message: (string) ($result['message'] ?? 'Unable to retrieve SMS services.'),
                code: (string) ($result['code'] ?? 'sms_services_failed'),
                status: 502,
            );
        }

        return ApiResponse::success($result['data'] ?? []);
    }

    /**
     * Retrieve live instant SMS offers priced in NGN.
     * GET /api/v1/sms/offers?services=wa,tg&countries=6,48
     */
    public function offers(Request $request): JsonResponse
    {
        $servicesParam = (string) $request->query('services', '');
        $countriesParam = (string) $request->query('countries', '');

        $services = array_values(array_filter(array_map('trim', explode(',', $servicesParam))));
        $countries = array_values(array_map(
            'intval',
            array_filter(explode(',', $countriesParam), fn (string $val): bool => is_numeric(trim($val)))
        ));

        $result = $this->smsService->getPricedOffers($services, $countries);

        if (($result['status'] ?? 'error') !== 'success') {
            return ApiResponse::error(
                message: (string) ($result['message'] ?? 'Unable to retrieve live SMS offers.'),
                code: (string) ($result['code'] ?? 'sms_offers_failed'),
                status: 502,
            );
        }

        return ApiResponse::success($result['data'] ?? []);
    }

    /**
     * Retrieve available telecom operators for a service and country.
     * GET /api/v1/sms/operators?service_code=wa&country_id=6
     */
    public function operators(Request $request): JsonResponse
    {
        $serviceCode = trim((string) $request->query('service_code', ''));
        $countryId = $request->query('country_id');

        if ($serviceCode === '' || ! is_numeric($countryId)) {
            return ApiResponse::error(
                message: 'Both service_code and country_id query parameters are required.',
                code: 'validation_failed',
                status: 422,
            );
        }

        $result = $this->providerManager->driver()->getOperators($serviceCode, (int) $countryId);

        if (($result['status'] ?? 'error') !== 'success') {
            return ApiResponse::error(
                message: (string) ($result['message'] ?? 'Unable to retrieve operators.'),
                code: (string) ($result['code'] ?? 'sms_operators_failed'),
                status: 502,
            );
        }

        return ApiResponse::success($result['data'] ?? []);
    }

    /**
     * Purchase an instant SMS verification number.
     * POST /api/v1/sms/activations
     */
    public function store(PurchaseSmsActivationRequest $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');
        $idempotencyKey = $request->header('Idempotency-Key');

        try {
            $activation = $this->smsService->purchase(
                customer: $customer,
                data: $request->validated(),
                idempotencyKey: is_string($idempotencyKey) ? $idempotencyKey : null,
            );

            return (new SmsActivationResource($activation))
                ->response()
                ->setStatusCode(201);
        } catch (InsufficientBalanceException) {
            return ApiResponse::error(
                message: 'Insufficient wallet balance for this SMS activation.',
                code: 'insufficient_balance',
                status: 422,
            );
        } catch (SmsActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
                errors: $e->details,
            );
        }
    }

    /**
     * List the authenticated customer's SMS activations.
     * GET /api/v1/sms/activations
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        $query = SmsActivation::where('customer_id', $customer->id)->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('service_code')) {
            $query->where('service_code', (string) $request->query('service_code'));
        }

        $perPage = min(max(1, (int) $request->query('per_page', 15)), 100);
        $paginator = $query->paginate($perPage);

        $transformed = $paginator->through(
            fn (SmsActivation $activation): array => (new SmsActivationResource($activation))->resolve($request)
        );

        return ApiResponse::paginated($transformed);
    }

    /**
     * Fetch a single SMS activation and sync latest OTP if still waiting.
     * GET /api/v1/sms/activations/{reference}
     */
    public function show(string $reference, Request $request): JsonResponse
    {
        $activation = $this->findOwnedActivation($request, $reference);

        if (! $activation) {
            return ApiResponse::error(
                message: 'SMS activation not found.',
                code: 'sms_activation_not_found',
                status: 404,
            );
        }

        if ($activation->status->isOpen()) {
            $activation = $this->smsService->syncOtp($activation);
        }

        return (new SmsActivationResource($activation))->response();
    }

    /**
     * Request another SMS OTP on the same number.
     * POST /api/v1/sms/activations/{reference}/resend
     */
    public function resend(string $reference, Request $request): JsonResponse
    {
        $activation = $this->findOwnedActivation($request, $reference);

        if (! $activation) {
            return ApiResponse::error(
                message: 'SMS activation not found.',
                code: 'sms_activation_not_found',
                status: 404,
            );
        }

        try {
            $updated = $this->smsService->requestResend($activation);

            return (new SmsActivationResource($updated))->response();
        } catch (SmsActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }

    /**
     * Replace the assigned phone number before an OTP arrives.
     * POST /api/v1/sms/activations/{reference}/replace
     */
    public function replace(string $reference, Request $request): JsonResponse
    {
        $activation = $this->findOwnedActivation($request, $reference);

        if (! $activation) {
            return ApiResponse::error(
                message: 'SMS activation not found.',
                code: 'sms_activation_not_found',
                status: 404,
            );
        }

        try {
            $updated = $this->smsService->replaceNumber($activation);

            return (new SmsActivationResource($updated))->response();
        } catch (SmsActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }

    /**
     * Mark an SMS activation as finished/completed.
     * POST /api/v1/sms/activations/{reference}/finish
     */
    public function finish(string $reference, Request $request): JsonResponse
    {
        $activation = $this->findOwnedActivation($request, $reference);

        if (! $activation) {
            return ApiResponse::error(
                message: 'SMS activation not found.',
                code: 'sms_activation_not_found',
                status: 404,
            );
        }

        try {
            $updated = $this->smsService->finish($activation);

            return (new SmsActivationResource($updated))->response();
        } catch (SmsActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
            );
        }
    }

    /**
     * Cancel an SMS activation and refund the customer's wallet if no OTP was received.
     * POST /api/v1/sms/activations/{reference}/cancel
     */
    public function cancel(string $reference, Request $request): JsonResponse
    {
        $activation = $this->findOwnedActivation($request, $reference);

        if (! $activation) {
            return ApiResponse::error(
                message: 'SMS activation not found.',
                code: 'sms_activation_not_found',
                status: 404,
            );
        }

        try {
            $updated = $this->smsService->cancelAndRefund($activation);

            return (new SmsActivationResource($updated))->response();
        } catch (SmsActivationException $e) {
            return ApiResponse::error(
                message: $e->getMessage(),
                code: $e->errorCode,
                status: $e->statusCode,
                errors: $e->details,
            );
        }
    }

    /**
     * Scope lookup to the authenticated customer using reference or ULID.
     */
    protected function findOwnedActivation(Request $request, string $reference): ?SmsActivation
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        return SmsActivation::where('customer_id', $customer->id)
            ->where(function ($q) use ($reference): void {
                $q->where('reference', $reference)
                    ->orWhere('ulid', $reference);
            })
            ->first();
    }
}
