@extends('layouts.admin')

@section('title', 'Disposable Email Provider & Pricing Settings')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Disposable Email Provider & Pricing',
        'subtitle' => 'Configure provider overrides (shares your REST v1 key by default) and NGN markup pricing.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'Disposable Emails' => route('admin.emails.index'),
            'Settings' => null,
        ],
        'actions' => [
            [
                'label' => 'Back to Activations',
                'icon' => 'ti ti-arrow-left',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.emails.index'),
            ],
        ],
    ])

    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.emails.settings.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Provider Driver</label>
                                <select name="driver" class="form-select">
                                    @foreach ($drivers as $key => $label)
                                        <option value="{{ $key }}" @selected($config['driver'] === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">HTTP Timeout (seconds)</label>
                                <input type="number" name="timeout" class="form-control" min="5" max="60" value="{{ old('timeout', $config['timeout']) }}" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Custom REST Base URL (Optional Override)</label>
                                <input type="url" name="base_url" class="form-control" placeholder="Leave blank to share SMS REST v1 URL ({{ $config['base_url'] }})" value="{{ old('base_url') }}">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Custom API Key (Optional Override)</label>
                                <input type="password" name="api_key" class="form-control" placeholder="{{ $config['has_dedicated_api_key'] ? 'Dedicated API key saved (enter new key to replace)' : 'Sharing SMS REST v1 API key — enter only to override' }}">
                                @if ($config['has_dedicated_api_key'])
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" name="clear_api_key" value="1" id="clearApiKey">
                                        <label class="form-check-label small text-muted" for="clearApiKey">Clear dedicated key and revert to shared REST v1 key</label>
                                    </div>
                                @endif
                            </div>

                            <hr class="my-2">

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">FX Rate (₦ / $1)</label>
                                <input type="number" step="0.01" name="fx_rate" class="form-control" value="{{ old('fx_rate', $config['fx_rate']) }}" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Markup (%)</label>
                                <input type="number" step="0.01" name="markup_percent" class="form-control" value="{{ old('markup_percent', $config['markup_percent']) }}" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Flat Fee (₦)</label>
                                <input type="number" step="0.01" name="flat_fee_ngn" class="form-control" value="{{ old('flat_fee_ngn', $config['flat_fee_ngn']) }}" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Min Price (₦)</label>
                                <input type="number" step="0.01" name="min_price_ngn" class="form-control" value="{{ old('min_price_ngn', $config['min_price_ngn']) }}" required>
                            </div>
                        </div>

                        <div class="mt-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save Settings</button>
                            <button type="button" id="testEmailConnectionBtn" class="btn btn-outline-secondary">Test Connection</button>
                        </div>
                    </form>

                    <div id="testConnectionResult" class="mt-3 d-none"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Status Summary</h6>
                    <ul class="list-unstyled mb-0 small">
                        <li class="mb-2 d-flex justify-content-between">
                            <span class="text-muted">API Key Status:</span>
                            <span class="badge {{ $config['has_api_key'] ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                                {{ $config['has_api_key'] ? ($config['has_dedicated_api_key'] ? 'Dedicated Key' : 'Shared REST Key') : 'Not Configured' }}
                            </span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between">
                            <span class="text-muted">Korak Service:</span>
                            <span class="badge {{ ($korakEmailService?->is_active ?? false) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }}">
                                {{ ($korakEmailService?->is_active ?? false) ? 'Online' : 'Offline' }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
document.getElementById('testEmailConnectionBtn')?.addEventListener('click', async function () {
    const btn = this;
    const box = document.getElementById('testConnectionResult');
    btn.disabled = true;
    box.className = 'mt-3 alert alert-info';
    box.textContent = 'Testing provider connection...';

    try {
        const res = await fetch('{{ route('admin.emails.test-connection') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
            },
            body: JSON.stringify({ site: 'telegram.com' }),
        });
        const data = await res.json();
        box.className = 'mt-3 alert ' + (res.ok && data.status === 'success' ? 'alert-success' : 'alert-danger');
        box.textContent = data.message || 'Connection test finished.';
    } catch (e) {
        box.className = 'mt-3 alert alert-danger';
        box.textContent = 'Network error while testing connection.';
    } finally {
        btn.disabled = false;
    }
});
</script>
@endsection
