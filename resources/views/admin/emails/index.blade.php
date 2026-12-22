@extends('layouts.admin')

@section('title', 'Disposable Email Activations')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Disposable Email Activations',
        'subtitle' => 'Monitor temporary email allocations, incoming verification codes, and customer refunds.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'Disposable Emails' => null,
        ],
        'actions' => [
            [
                'label' => 'Provider & Pricing Settings',
                'icon' => 'ti ti-settings',
                'class' => 'btn btn-primary',
                'url' => route('admin.emails.settings'),
            ],
            [
                'label' => 'Korak Services Toggle',
                'icon' => 'ti ti-apps',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.services.index'),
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

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small text-uppercase fw-semibold">Total Activations</span>
                    <h3 class="mt-2 mb-0 fw-bold">{{ number_format($totalCount) }}</h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small text-uppercase fw-semibold">Waiting Email</span>
                    <h3 class="mt-2 mb-0 fw-bold text-warning">{{ number_format($waitingCount) }}</h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small text-uppercase fw-semibold">Completed</span>
                    <h3 class="mt-2 mb-0 fw-bold text-success">{{ number_format($completedCount) }}</h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <span class="text-muted small text-uppercase fw-semibold">Completed Revenue</span>
                    <h3 class="mt-2 mb-0 fw-bold">₦{{ number_format($completedRevenueKobo / 100, 2) }}</h3>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="card-title mb-0">Email Activations</h5>
            <form method="GET" action="{{ route('admin.emails.index') }}" class="row g-2 align-items-center">
                <div class="col-auto">
                    <input type="text" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search email, site, ref...">
                </div>
                <div class="col-auto">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st->value }}" @selected($statusFilter === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                    <a href="{{ route('admin.emails.index') }}" class="btn btn-sm btn-light">Reset</a>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Reference</th>
                        <th>Customer</th>
                        <th>Site / Domain</th>
                        <th>Email Address</th>
                        <th>Code</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($activations as $activation)
                        <tr>
                            <td>
                                <span class="fw-semibold">{{ $activation->reference }}</span>
                                @if ($activation->batch_reference)
                                    <div class="small text-muted">Batch: {{ $activation->batch_reference }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($activation->customer)
                                    <a href="{{ route('admin.customers.show', $activation->customer) }}" class="text-decoration-none fw-medium">
                                        {{ $activation->customer->username ?? $activation->customer->email }}
                                    </a>
                                @else
                                    <span class="text-muted">N/A</span>
                                @endif
                            </td>
                            <td>
                                <div class="fw-medium">{{ $activation->site }}</div>
                                <div class="small text-muted">{{ $activation->domain }}</div>
                            </td>
                            <td><code>{{ $activation->email_address }}</code></td>
                            <td>
                                @if ($activation->verification_code)
                                    <span class="badge bg-success-subtle text-success">{{ $activation->verification_code }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>₦{{ number_format($activation->amountNaira(), 2) }}</td>
                            <td>
                                <span class="badge {{ $activation->status->badgeClass() }}">{{ $activation->status->label() }}</span>
                            </td>
                            <td class="small text-muted">{{ $activation->created_at?->format('M d, Y H:i') }}</td>
                            <td class="text-end">
                                @if ($activation->status->isOpen())
                                    <form method="POST" action="{{ route('admin.emails.sync', $activation) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Sync</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.emails.cancel', $activation) }}" class="d-inline" onsubmit="return confirm('Cancel and refund this email activation?');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                    </form>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-4 text-muted">No disposable email activations found yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($activations->hasPages())
            <div class="card-footer bg-transparent">
                {{ $activations->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
