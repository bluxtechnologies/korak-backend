@extends('layouts.admin')

@section('title', 'System & Webhook Logs')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'System & Webhook Debug Logs',
        'subtitle' => 'Inspect live application diagnostics, webhook traces, and clear caches without terminal access.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'System Logs' => null,
        ],
    ])

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <span class="text-muted small text-uppercase fw-semibold">Environment / Debug</span>
                    <div class="mt-2 d-flex gap-2 align-items-center">
                        <span class="badge {{ $appEnv === 'local' ? 'bg-warning-subtle text-warning' : 'bg-info-subtle text-info' }}">
                            APP_ENV: {{ $appEnv }}
                        </span>
                        <span class="badge {{ $appDebug ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                            DEBUG: {{ $appDebug ? 'true' : 'false' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <span class="text-muted small text-uppercase fw-semibold">SMS Webhook Route</span>
                    <div class="mt-2">
                        @if (count($smsWebhookMethods) > 0)
                            @foreach ($smsWebhookMethods as $method)
                                <span class="badge {{ $method === 'POST' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ $method }}</span>
                            @endforeach
                        @else
                            <span class="badge bg-danger-subtle text-danger">Not Found</span>
                        @endif
                        <span class="badge {{ $routesCached ? 'bg-warning-subtle text-warning' : 'bg-light text-muted' }}">
                            {{ $routesCached ? 'Route Cache Active' : 'Routes Uncached' }}
                        </span>
                    </div>
                    <div class="small text-muted mt-1 text-truncate">{{ $smsWebhookUri }}</div>
                </div>
            </div>
        </div>

        <div class="col-md-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <span class="text-muted small text-uppercase fw-semibold">Quick Actions (No SSH Needed)</span>
                        <div class="small text-muted mt-1">Log file size: {{ number_format($fileSizeKb, 2) }} KB</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.system.optimize-clear') }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary">Clear Caches</button>
                        </form>
                        <form method="POST" action="{{ route('admin.system.migrate') }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Run Migrations</button>
                        </form>
                        <form method="POST" action="{{ route('admin.system.logs.clear') }}" onsubmit="return confirm('Clear laravel.log?');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger">Clear Log</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Recent Incoming SMS Webhooks (Live Feed — Ignores LOG_LEVEL)</h5>
            <span class="badge bg-info-subtle text-info">Last {{ count($recentWebhooks ?? []) }} Deliveries</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Origin / Relay</th>
                        <th>Provider ID</th>
                        <th>Code</th>
                        <th>Outcome / Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentWebhooks ?? [] as $hook)
                        <tr>
                            <td class="small text-muted">{{ $hook['time'] ?? '—' }}</td>
                            <td>
                                <span class="badge {{ ($hook['http_status'] ?? 0) === 200 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                                    HTTP {{ $hook['http_status'] ?? '?' }}
                                </span>
                            </td>
                            <td class="small">
                                <div>IP: <code>{{ $hook['ip'] ?? '?' }}</code></div>
                                @if (!empty($hook['source_ip']))
                                    <div class="text-muted">Src: <code>{{ $hook['source_ip'] }}</code></div>
                                @endif
                                <span class="badge {{ !empty($hook['relay_authorized']) ? 'bg-success-subtle text-success' : 'bg-light text-muted' }}">
                                    {{ !empty($hook['relay_authorized']) ? 'Relay Secret OK' : 'Direct / No Secret' }}
                                </span>
                            </td>
                            <td class="small font-monospace">{{ $hook['activation_id'] ?? '—' }}</td>
                            <td class="small font-monospace">{{ $hook['code'] ?? '—' }}</td>
                            <td class="small">{{ $hook['outcome'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-3 text-muted small">No incoming SMS webhooks recorded since last cache clear.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="card-title mb-0">Recent Log Entries (Newest First)</h5>
            <form method="GET" action="{{ route('admin.system.logs') }}" class="d-flex flex-wrap gap-2 align-items-center">
                <input type="text" name="filter" value="{{ $filter }}" class="form-control form-control-sm" style="min-width: 240px;" placeholder="Filter (e.g. Webhook Trace, ERROR, 405)">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('admin.system.logs', ['filter' => 'Webhook Trace']) }}" class="btn btn-sm btn-outline-info">Webhook Traces</a>
                <a href="{{ route('admin.system.logs') }}" class="btn btn-sm btn-light">Show All</a>
            </form>
        </div>
        <div class="card-body p-0">
            @if (count($lines) === 0)
                <div class="p-4 text-center text-muted">
                    No matching log entries found in <code>storage/logs/laravel.log</code>.
                </div>
            @else
                <pre class="m-0 p-3 bg-dark text-light small" style="max-height: 620px; overflow-y: auto; white-space: pre-wrap; word-break: break-word;">@foreach ($lines as $line){{ $line }}
@endforeach</pre>
            @endif
        </div>
    </div>
</div>
@endsection
