@extends('layouts.admin')

@section('title', 'VPN Plans')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'VPN Plans & Pricing',
        'subtitle' => 'Configure automated provider plans (e.g. PureVPN) and manual encrypted stock brands (e.g. ExpressVPN, Surfshark).',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'VPN & Logs' => route('admin.vpn.index'),
            'Plans' => null,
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
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Add VPN Plan</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.vpn.plans.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">Plan Name</label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. PureVPN 3 Months" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Brand</label>
                            <input type="text" name="brand" class="form-control" placeholder="purevpn / expressvpn / surfshark" required>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <label class="form-label">Duration Label</label>
                                <input type="text" name="duration_label" class="form-control" placeholder="3 Months" required>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="form-label">Months</label>
                                <input type="number" name="duration_months" class="form-control" min="1" value="1">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Fulfillment Type</label>
                            <select name="fulfillment_type" class="form-select" required>
                                @foreach($fulfillmentTypes as $ft)
                                    <option value="{{ $ft->value }}">{{ ucfirst($ft->value) }} ({{ $ft->value === 'provider' ? 'Automated API' : 'Encrypted Stock' }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Provider Plan Code <small class="text-muted">(for Provider type, e.g. 1, 3, 6, 12)</small></label>
                            <input type="text" name="provider_plan_code" class="form-control" placeholder="3">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <label class="form-label">Retail Price (NGN)</label>
                                <input type="number" step="0.01" name="price_ngn" class="form-control" placeholder="8500" required>
                            </div>
                            <div class="col-6 mb-2">
                                <label class="form-label">Cost (NGN)</label>
                                <input type="number" step="0.01" name="cost_ngn" class="form-control" placeholder="6500">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Create Plan</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Configured VPN Plans</h5></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Name</th>
                                    <th>Brand</th>
                                    <th>Type</th>
                                    <th>Provider Code</th>
                                    <th>Retail (NGN)</th>
                                    <th>Stock</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($plans as $plan)
                                    <tr>
                                        <td><strong>{{ $plan->name }}</strong><br><small class="text-muted"><code>{{ $plan->slug }}</code></small></td>
                                        <td>{{ strtoupper($plan->brand) }}</td>
                                        <td><span class="badge bg-light text-dark">{{ strtoupper($plan->fulfillment_type->value) }}</span></td>
                                        <td>{{ $plan->provider_plan_code ?? '—' }}</td>
                                        <td>₦{{ number_format($plan->price_kobo / 100, 2) }}</td>
                                        <td>
                                            @if($plan->fulfillment_type->value === 'stock')
                                                <span class="badge bg-info">{{ $plan->available_stock_count }} avail / {{ $plan->sold_stock_count }} sold</span>
                                            @else
                                                <span class="text-muted">API</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $plan->is_active ? 'bg-success' : 'bg-danger' }}">
                                                {{ $plan->is_active ? 'Active' : 'Inactive' }}
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('admin.vpn.plans.toggle', $plan) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-xs btn-outline-secondary">Toggle</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center text-muted py-4">No VPN plans created yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
