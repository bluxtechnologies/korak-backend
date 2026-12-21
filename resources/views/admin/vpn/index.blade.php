@extends('layouts.admin')

@section('title', 'VPN & Encrypted Logs')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'VPN & Encrypted Logs',
        'subtitle' => 'Manage automated provider VPN orders, encrypted manual stock (ExpressVPN/Surfshark), and provider settings.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'VPN & Logs' => null,
        ],
        'actions' => [
            [
                'label' => 'Encrypted Stock',
                'icon' => 'ti ti-key',
                'class' => 'btn btn-primary',
                'url' => route('admin.vpn.stock'),
            ],
            [
                'label' => 'VPN Plans',
                'icon' => 'ti ti-list-details',
                'class' => 'btn btn-outline-primary',
                'url' => route('admin.vpn.plans'),
            ],
            [
                'label' => 'Provider Settings',
                'icon' => 'ti ti-settings',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.vpn.settings'),
            ],
        ],
    ])

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ti ti-circle-check fs-18 me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="ti ti-alert-circle fs-18 me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(! $hasApiKey)
        <div class="alert alert-warning d-flex align-items-center justify-content-between" role="alert">
            <div>
                <i class="ti ti-plug-off fs-18 me-2"></i>
                <strong>Provider API Key Not Configured:</strong> Automated provider VPN plans require an API key in Provider Settings. Manual encrypted stock plans work immediately.
            </div>
            <a href="{{ route('admin.vpn.settings') }}" class="btn btn-sm btn-warning">Configure Provider</a>
        </div>
    @endif

    <div class="row row-cols-xxl-4 row-cols-md-2 row-cols-1 mb-3">
        <div class="col">
            <div class="card">
                <div class="card-body">
                    <span class="text-muted fs-13">Total VPN Orders</span>
                    <h3 class="mt-1 mb-0">{{ number_format($totalCount) }}</h3>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card">
                <div class="card-body">
                    <span class="text-muted fs-13">Active / Renewed</span>
                    <h3 class="mt-1 mb-0 text-success">{{ number_format($activeCount) }}</h3>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card">
                <div class="card-body">
                    <span class="text-muted fs-13">Available Encrypted Stock</span>
                    <h3 class="mt-1 mb-0 text-primary">{{ number_format($availableStockCount) }}</h3>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card">
                <div class="card-body">
                    <span class="text-muted fs-13">Active Revenue</span>
                    <h3 class="mt-1 mb-0">₦{{ number_format($revenueKobo / 100, 2) }}</h3>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="card-title mb-0">VPN Orders</h5>
            <form method="GET" action="{{ route('admin.vpn.index') }}" class="d-flex flex-wrap gap-2">
                <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Ref, email, customer..." style="width: 220px;">
                <select name="status" class="form-select form-select-sm" style="width: 150px;">
                    <option value="">All Statuses</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st->value }}" {{ $statusFilter === $st->value ? 'selected' : '' }}>{{ ucfirst($st->value) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-centered mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Reference</th>
                            <th>Customer</th>
                            <th>Plan</th>
                            <th>Type</th>
                            <th>Delivery Email</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Reveals</th>
                            <th>Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                            <tr>
                                <td><code>{{ $order->reference }}</code></td>
                                <td>
                                    @if($order->customer)
                                        <a href="{{ route('admin.customers.show', $order->customer) }}">{{ $order->customer->username }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $order->plan?->name ?? '—' }}</td>
                                <td><span class="badge bg-light text-dark">{{ strtoupper($order->fulfillment_type->value) }}</span></td>
                                <td>{{ $order->delivery_email ?? '—' }}</td>
                                <td>₦{{ number_format($order->amount_kobo / 100, 2) }}</td>
                                <td><span class="badge bg-secondary">{{ strtoupper($order->status->value) }}</span></td>
                                <td>{{ $order->reveal_count }}</td>
                                <td>{{ $order->created_at->format('Y-m-d H:i') }}</td>
                                <td class="text-end">
                                    @if($order->fulfillment_type->value === 'provider' && $order->provider_order_id)
                                        <form method="POST" action="{{ route('admin.vpn.orders.sync', $order) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-outline-primary">Sync</button>
                                        </form>
                                    @endif
                                    @if($order->refunded_amount_kobo === 0 && ! $order->status->isRefundableFailure())
                                        <form method="POST" action="{{ route('admin.vpn.orders.refund', $order) }}" class="d-inline" onsubmit="return confirm('Refund this VPN order to customer wallet?');">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-outline-danger">Refund</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">No VPN orders found yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($orders->hasPages())
            <div class="card-footer">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
