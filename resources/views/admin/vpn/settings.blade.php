@extends('layouts.admin')

@section('title', 'VPN Provider Settings')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Dynamic VPN Provider Settings',
        'subtitle' => 'Configure the active VPN provider driver, environment, encrypted API credentials, and webhook URL.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'VPN & Logs' => route('admin.vpn.index'),
            'Provider Settings' => null,
        ],
        'actions' => [
            [
                'label' => 'Back to Orders',
                'icon' => 'ti ti-arrow-left',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.vpn.index'),
            ],
        ],
    ])

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Provider Driver &amp; Credentials</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.vpn.settings.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Active Provider Driver</label>
                                <select name="driver" class="form-select" required>
                                    @foreach($drivers as $key => $label)
                                        <option value="{{ $key }}" {{ $driver === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Environment</label>
                                <select name="environment" class="form-select" required>
                                    <option value="sandbox" {{ $environment === 'sandbox' ? 'selected' : '' }}>Sandbox (Test Money)</option>
                                    <option value="live" {{ $environment === 'live' ? 'selected' : '' }}>Live (Production)</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-8 mb-3">
                                <label class="form-label">API Base URL</label>
                                <input type="url" name="base_url" value="{{ $baseUrl }}" class="form-control" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Timeout (seconds)</label>
                                <input type="number" name="timeout" value="{{ $timeout }}" min="5" max="60" class="form-control" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                API Key
                                <span class="badge {{ $hasApiKey ? 'bg-success' : 'bg-warning text-dark' }}">{{ $hasApiKey ? 'Configured' : 'Not Set' }}</span>
                            </label>
                            <input type="password" name="api_key" class="form-control" placeholder="Leave blank to keep current key">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Request Signing Secret
                                <span class="badge {{ $hasSigningSecret ? 'bg-success' : 'bg-secondary' }}">{{ $hasSigningSecret ? 'Configured' : 'Optional' }}</span>
                            </label>
                            <input type="password" name="signing_secret" class="form-control" placeholder="Leave blank to keep current secret">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Webhook Signing Secret
                                <span class="badge {{ $hasWebhookSecret ? 'bg-success' : 'bg-warning text-dark' }}">{{ $hasWebhookSecret ? 'Configured' : 'Not Set' }}</span>
                            </label>
                            <input type="password" name="webhook_secret" class="form-control" placeholder="Leave blank to keep current webhook secret">
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save Settings</button>
                            <button type="button" id="btnTestVpnConnection" class="btn btn-outline-success">Test Connection &amp; Balance</button>
                        </div>
                    </form>

                    <div id="vpnTestResult" class="mt-3 d-none"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Webhook Endpoint</h5></div>
                <div class="card-body">
                    <p class="text-muted fs-13">Register this HTTPS URL in your VPN provider's dashboard to receive instant order completions and automatic refund notifications:</p>
                    <div class="input-group mb-2">
                        <input type="text" class="form-control font-monospace fs-12" value="{{ $webhookUrl }}" readonly>
                    </div>
                    <small class="text-muted">Events supported: <code>order.completed</code>, <code>order.failed</code>, <code>order.refunded</code>, <code>ping</code>.</small>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
document.getElementById('btnTestVpnConnection')?.addEventListener('click', async function () {
    const out = document.getElementById('vpnTestResult');
    out.className = 'mt-3 alert alert-info';
    out.textContent = 'Testing connection...';
    try {
        const res = await fetch('{{ route('admin.vpn.test-connection') }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        });
        const data = await res.json();
        if (res.ok && data.status === 'success') {
            out.className = 'mt-3 alert alert-success';
            out.textContent = `${data.message} | Balance: ${data.data?.balance ?? 'N/A'} ${data.data?.currency ?? ''}`;
        } else {
            out.className = 'mt-3 alert alert-danger';
            out.textContent = data.message || 'Connection test failed.';
        }
    } catch (e) {
        out.className = 'mt-3 alert alert-danger';
        out.textContent = 'Network error while testing connection.';
    }
});
</script>
@endsection
