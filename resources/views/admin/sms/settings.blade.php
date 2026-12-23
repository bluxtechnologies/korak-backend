@extends('layouts.admin')

@section('title', 'SMS Provider & Pricing Settings')

@section('styles')
    <link rel="stylesheet" href="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.css') }}" />
@endsection

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'SMS Verification Settings',
        'subtitle' => 'Configure the upstream SMS provider driver, encrypted API key, incoming webhook IPs, and NGN pricing margin.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'SMS Activations' => route('admin.sms.index'),
            'Settings' => null,
        ],
        'actions' => [
            [
                'label' => 'Back to Activations',
                'icon' => 'ti ti-arrow-left',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.sms.index'),
            ],
        ],
    ])

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ti ti-circle-check fs-18 me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Please review the errors below:</strong>
            <ul class="mb-0 mt-1 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.sms.settings.update') }}">
        @csrf
        @method('PUT')

        <div class="row g-3">
            {{-- Left Column: Provider Credentials & Endpoints --}}
            <div class="col-lg-7">
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
                        <h5 class="card-title fs-15 fw-bold mb-0">
                            <i class="ti ti-plug text-primary me-1"></i> Upstream Provider Gateway
                        </h5>
                        <button type="button" class="btn btn-sm btn-soft-success" id="btn-test-sms-connection">
                            <i class="ti ti-activity me-1"></i> Test Connection &amp; Check Balance
                        </button>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label for="driver" class="form-label fs-13 fw-semibold">Provider Adapter Driver <span class="text-danger">*</span></label>
                            <select name="driver" id="driver" class="form-select" required>
                                @foreach($drivers as $key => $label)
                                    <option value="{{ $key }}" {{ old('driver', $config['driver']) === $key ? 'selected' : '' }}>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            <span class="text-muted fs-11">Provider-agnostic adapter driver — future providers can be added without rewriting endpoints.</span>
                        </div>

                        <div class="mb-3">
                            <label for="base_url" class="form-label fs-13 fw-semibold">REST API Base URL <span class="text-danger">*</span></label>
                            <input type="url"
                                   id="base_url"
                                   name="base_url"
                                   class="form-control"
                                   value="{{ old('base_url', $config['base_url']) }}"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label for="legacy_url" class="form-label fs-13 fw-semibold">Compatible Stub Endpoint URL <span class="text-danger">*</span></label>
                            <input type="url"
                                   id="legacy_url"
                                   name="legacy_url"
                                   class="form-control"
                                   value="{{ old('legacy_url', $config['legacy_url']) }}"
                                   required>
                            <span class="text-muted fs-11">Used for countries catalog, services directory, balance check, and resend requests.</span>
                        </div>

                        <div class="mb-3">
                            <label for="api_key" class="form-label fs-13 fw-semibold">
                                Provider API Key
                                @if($config['has_api_key'])
                                    <span class="badge bg-success-subtle text-success ms-1">Configured ({{ $config['masked_api_key'] }})</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning ms-1">Not Set</span>
                                @endif
                            </label>
                            <input type="password"
                                   id="api_key"
                                   name="api_key"
                                   class="form-control"
                                   placeholder="{{ $config['has_api_key'] ? 'Leave blank to keep existing encrypted key' : 'Paste your provider API key here' }}"
                                   autocomplete="new-password">
                            <span class="text-muted fs-11">Stored encrypted in the database and never exposed in client APIs.</span>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="webhook_ips" class="form-label fs-13 fw-semibold">Allowed Incoming Webhook IPs</label>
                                <input type="text"
                                       id="webhook_ips"
                                       name="webhook_ips"
                                       class="form-control"
                                       value="{{ old('webhook_ips', $config['webhook_ips']) }}"
                                       placeholder="84.32.223.53, 185.138.88.87">
                                <span class="text-muted fs-11">Comma-separated whitelist IPs for direct webhook calls.</span>
                            </div>
                            <div class="col-md-4">
                                <label for="timeout" class="form-label fs-13 fw-semibold">Timeout (Seconds)</label>
                                <input type="number"
                                       id="timeout"
                                       name="timeout"
                                       class="form-control"
                                       min="5"
                                       max="120"
                                       value="{{ old('timeout', $config['timeout']) }}">
                            </div>
                        </div>

                        <div class="mt-3">
                            <label for="webhook_secret" class="form-label fs-13 fw-semibold">
                                Webhook Relay Secret (Cloudflare Worker)
                                @if(!empty($config['has_webhook_secret']))
                                    <span class="badge bg-success-subtle text-success ms-1">Configured</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">Optional</span>
                                @endif
                            </label>
                            <input type="password"
                                   id="webhook_secret"
                                   name="webhook_secret"
                                   class="form-control"
                                   placeholder="{{ !empty($config['has_webhook_secret']) ? 'Leave blank to keep existing relay secret' : 'Optional shared secret sent via X-Webhook-Relay-Secret' }}"
                                   autocomplete="new-password">
                            @if(!empty($config['has_webhook_secret']))
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="clear_webhook_secret" value="1" id="clear_webhook_secret">
                                    <label class="form-check-label fs-11 text-muted" for="clear_webhook_secret">Clear relay secret</label>
                                </div>
                            @endif
                            <span class="text-muted fs-11">Requests with a matching <code>X-Webhook-Relay-Secret</code> header bypass the IP check cleanly for Cloudflare Worker relays.</span>
                        </div>

                        <hr class="my-3">

                        <div class="bg-light p-3 rounded mb-3">
                            <div class="fs-12 fw-semibold text-dark mb-1">Your Direct SMS Webhook URL:</div>
                            <code class="fs-12 text-primary user-select-all">{{ $webhookUrl }}</code>
                            <div class="text-muted fs-11 mt-1">If your hosting WAF drops <code>Go-http-client/1.1</code>, deploy the Cloudflare Worker script from <code>infra/cloudflare/sms-webhook-relay.js</code> and paste the Worker URL into HeroSMS instead.</div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right Column: Pricing, Margin & Korak Services Link --}}
            <div class="col-lg-5">
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header bg-transparent border-bottom py-3">
                        <h5 class="card-title fs-15 fw-bold mb-0">
                            <i class="ti ti-currency-naira text-primary me-1"></i> FX Rate &amp; Selling Margin
                        </h5>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <label for="fx_rate" class="form-label fs-13 fw-semibold">USD to NGN Exchange Rate <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">₦ / $1</span>
                                <input type="number"
                                       step="0.01"
                                       min="1"
                                       id="fx_rate"
                                       name="fx_rate"
                                       class="form-control calc-trigger"
                                       value="{{ old('fx_rate', $config['fx_rate']) }}"
                                       required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="markup_percent" class="form-label fs-13 fw-semibold">Profit Markup (%) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number"
                                       step="0.1"
                                       min="0"
                                       id="markup_percent"
                                       name="markup_percent"
                                       class="form-control calc-trigger"
                                       value="{{ old('markup_percent', $config['markup_percent']) }}"
                                       required>
                                <span class="input-group-text">%</span>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label for="flat_fee_ngn" class="form-label fs-13 fw-semibold">Flat Extra Fee (₦)</label>
                                <input type="number"
                                       step="1"
                                       min="0"
                                       id="flat_fee_ngn"
                                       name="flat_fee_ngn"
                                       class="form-control calc-trigger"
                                       value="{{ old('flat_fee_ngn', $config['flat_fee_ngn']) }}">
                            </div>
                            <div class="col-md-6">
                                <label for="min_price_ngn" class="form-label fs-13 fw-semibold">Minimum Price (₦)</label>
                                <input type="number"
                                       step="1"
                                       min="0"
                                       id="min_price_ngn"
                                       name="min_price_ngn"
                                       class="form-control calc-trigger"
                                       value="{{ old('min_price_ngn', $config['min_price_ngn']) }}">
                            </div>
                        </div>

                        {{-- Live Price Simulator --}}
                        <div class="bg-light-primary border border-primary-subtle rounded p-3 mb-3">
                            <div class="fs-12 fw-bold text-primary mb-2">Live Customer Price Simulator</div>
                            <div class="d-flex justify-content-between fs-12 mb-1">
                                <span>Sample $0.05 number:</span>
                                <strong id="sim-005">—</strong>
                            </div>
                            <div class="d-flex justify-content-between fs-12 mb-1">
                                <span>Sample $0.25 number:</span>
                                <strong id="sim-025">—</strong>
                            </div>
                            <div class="d-flex justify-content-between fs-12">
                                <span>Sample $1.00 number:</span>
                                <strong id="sim-100">—</strong>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="ti ti-device-floppy me-1"></i> Save SMS Configuration
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Korak Services Registration Status --}}
                <div class="card shadow-sm border-0">
                    <div class="card-body p-3 d-flex align-items-center justify-content-between">
                        <div>
                            <div class="fs-12 text-muted fw-semibold">Korak Services Registration</div>
                            <div class="fs-14 fw-bold text-dark mt-1">
                                Virtual SMS Numbers (<code>sms</code>)
                            </div>
                            @if($korakSmsService?->is_active)
                                <span class="badge bg-success-subtle text-success fs-11 mt-1">Active on Frontend</span>
                            @else
                                <span class="badge bg-danger-subtle text-danger fs-11 mt-1">Unavailable / Maintenance</span>
                            @endif
                        </div>
                        <a href="{{ route('admin.services.index') }}" class="btn btn-sm btn-soft-primary">
                            Manage Toggle
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script src="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.js') }}"></script>
<script>
    $(document).ready(function () {
        function simulatePrice(usd) {
            const fx = parseFloat($('#fx_rate').val()) || 0;
            const markup = parseFloat($('#markup_percent').val()) || 0;
            const flat = parseFloat($('#flat_fee_ngn').val()) || 0;
            const minPrice = parseFloat($('#min_price_ngn').val()) || 0;

            const raw = (usd * fx) * (1 + (markup / 100)) + flat;
            const finalNgn = Math.max(1, Math.ceil(Math.max(raw, minPrice)));
            return `₦${finalNgn.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }

        function refreshSimulator() {
            $('#sim-005').text(simulatePrice(0.05));
            $('#sim-025').text(simulatePrice(0.25));
            $('#sim-100').text(simulatePrice(1.00));
        }

        $('.calc-trigger').on('input change', refreshSimulator);
        refreshSimulator();

        $('#btn-test-sms-connection').on('click', function () {
            const btn = $(this);
            btn.prop('disabled', true);

            $.ajax({
                url: "{{ route('admin.sms.test-connection') }}",
                type: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                },
                success: function (res) {
                    btn.prop('disabled', false);
                    Swal.fire({
                        icon: 'success',
                        title: 'Connection Successful',
                        text: res.message,
                        confirmButtonColor: '#7266ed'
                    });
                },
                error: function (xhr) {
                    btn.prop('disabled', false);
                    Swal.fire({
                        icon: 'error',
                        title: 'Connection Failed',
                        text: xhr.responseJSON?.message || 'Unable to verify provider connection.',
                        confirmButtonColor: '#7266ed'
                    });
                }
            });
        });
    });
</script>
@endsection
