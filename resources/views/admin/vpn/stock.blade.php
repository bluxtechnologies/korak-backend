@extends('layouts.admin')

@section('title', 'Encrypted VPN Stock')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Encrypted VPN Stock Inventory',
        'subtitle' => 'Upload ExpressVPN, Surfshark, or other manual VPN credentials/codes. Stored with AES-256 encryption at rest.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'VPN & Logs' => route('admin.vpn.index'),
            'Encrypted Stock' => null,
        ],
        'actions' => [
            [
                'label' => 'Manage Plans',
                'icon' => 'ti ti-list-details',
                'class' => 'btn btn-outline-primary',
                'url' => route('admin.vpn.plans'),
            ],
        ],
    ])

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif

    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Add Encrypted Stock</h5></div>
                <div class="card-body">
                    @if($stockPlans->isEmpty())
                        <div class="alert alert-warning mb-0">
                            Create a VPN plan with Fulfillment Type <strong>Stock</strong> first on the <a href="{{ route('admin.vpn.plans') }}">VPN Plans</a> page.
                        </div>
                    @else
                        <form method="POST" action="{{ route('admin.vpn.stock.store') }}">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label">Target Stock Plan</label>
                                <select name="vpn_plan_id" class="form-select" required>
                                    @foreach($stockPlans as $sp)
                                        <option value="{{ $sp->id }}">{{ $sp->name }} ({{ strtoupper($sp->brand) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Batch Reference (optional)</label>
                                <input type="text" name="batch_reference" class="form-control" placeholder="e.g. SURF-DEC-01">
                            </div>
                            <hr>
                            <p class="text-muted fs-12 mb-2"><strong>Option A — Bulk Paste</strong> (one per line: <code>email:password</code> or <code>activation_code</code>)</p>
                            <div class="mb-3">
                                <textarea name="bulk_lines" class="form-control font-monospace" rows="5" placeholder="user1@example.com:SecretPass1&#10;user2@example.com:SecretPass2"></textarea>
                            </div>
                            <hr>
                            <p class="text-muted fs-12 mb-2"><strong>Option B — Single Entry</strong></p>
                            <div class="row">
                                <div class="col-6 mb-2">
                                    <input type="text" name="username" class="form-control" placeholder="Email / Username">
                                </div>
                                <div class="col-6 mb-2">
                                    <input type="text" name="password" class="form-control" placeholder="Password">
                                </div>
                            </div>
                            <div class="mb-2">
                                <input type="text" name="activation_code" class="form-control" placeholder="Activation / License Code (optional)">
                            </div>
                            <div class="mb-3">
                                <input type="text" name="notes" class="form-control" placeholder="Customer instructions / notes (optional)">
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Encrypt &amp; Add to Stock</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Stock Items (Masked)</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>Plan</th>
                                    <th>Batch</th>
                                    <th>Status</th>
                                    <th>Sold At</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($stockItems as $item)
                                    <tr>
                                        <td><code>{{ substr($item->ulid, 0, 10) }}...</code></td>
                                        <td>{{ $item->plan?->name ?? '—' }}</td>
                                        <td>{{ $item->batch_reference ?? '—' }}</td>
                                        <td>
                                            <span class="badge {{ $item->status->value === 'available' ? 'bg-success' : ($item->status->value === 'sold' ? 'bg-primary' : 'bg-secondary') }}">
                                                {{ strtoupper($item->status->value) }}
                                            </span>
                                        </td>
                                        <td>{{ $item->sold_at ? $item->sold_at->format('Y-m-d H:i') : '—' }}</td>
                                        <td class="text-end">
                                            @if($item->status->value === 'available')
                                                <form method="POST" action="{{ route('admin.vpn.stock.disable', $item) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-xs btn-outline-warning">Disable</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-4">No stock items uploaded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if($stockItems->hasPages())
                    <div class="card-footer">{{ $stockItems->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
