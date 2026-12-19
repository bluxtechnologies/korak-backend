@extends('layouts.admin')

@section('title', 'Instant SMS Activations')

@section('styles')
    <link rel="stylesheet" href="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.css') }}" />
@endsection

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Instant SMS Activations',
        'subtitle' => 'Monitor live OTP activations, provider float balance, and customer refunds.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'SMS Activations' => null,
        ],
        'actions' => [
            [
                'label' => 'Provider & Pricing Settings',
                'icon' => 'ti ti-settings',
                'class' => 'btn btn-primary',
                'url' => route('admin.sms.settings'),
            ],
            [
                'label' => 'Korak Services Control',
                'icon' => 'ti ti-apps',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.services.index'),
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

    @if(!$hasApiKey)
        <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <i class="ti ti-key-off fs-18 me-1"></i>
                <strong>Provider API key not configured yet.</strong> Configure your SMS provider key and FX margin before enabling live customer orders.
            </div>
            <a href="{{ route('admin.sms.settings') }}" class="btn btn-sm btn-warning">Configure Now</a>
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-3">
                    <span class="text-muted fs-11 text-uppercase fw-semibold">Total Orders</span>
                    <h3 class="fs-20 fw-bold text-dark mb-0 mt-1">{{ number_format($totalCount) }}</h3>
                    <span class="text-muted fs-11">All SMS activations</span>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-3">
                    <span class="text-muted fs-11 text-uppercase fw-semibold">Waiting SMS</span>
                    <h3 class="fs-20 fw-bold text-warning mb-0 mt-1">{{ number_format($waitingCount) }}</h3>
                    <span class="text-muted fs-11">Open sessions</span>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-3">
                    <span class="text-muted fs-11 text-uppercase fw-semibold">Completed</span>
                    <h3 class="fs-20 fw-bold text-success mb-0 mt-1">{{ number_format($completedCount) }}</h3>
                    <span class="text-muted fs-11">OTPs delivered</span>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-3">
                    <span class="text-muted fs-11 text-uppercase fw-semibold">Cancelled</span>
                    <h3 class="fs-20 fw-bold text-info mb-0 mt-1">{{ number_format($cancelledCount) }}</h3>
                    <span class="text-muted fs-11">Cancelled orders</span>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-3">
                    <span class="text-muted fs-11 text-uppercase fw-semibold">Revenue (NGN)</span>
                    <h3 class="fs-20 fw-bold text-primary mb-0 mt-1">₦{{ number_format($completedRevenueKobo / 100, 2) }}</h3>
                    <span class="text-muted fs-11">Completed orders</span>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted fs-11 text-uppercase fw-semibold">Provider Float</span>
                        <button type="button" class="btn btn-xs btn-soft-primary py-0 px-1" id="btn-refresh-balance" title="Check live provider USD balance">
                            <i class="ti ti-refresh fs-12"></i>
                        </button>
                    </div>
                    <h3 class="fs-20 fw-bold text-dark mb-0 mt-1" id="provider-balance-value">—</h3>
                    <span class="fs-11 {{ ($korakSmsService?->is_active ?? true) ? 'text-success' : 'text-danger' }}">
                        Korak Service: {{ ($korakSmsService?->is_active ?? true) ? 'Active' : 'Offline' }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- Activations Table --}}
    <div class="card shadow-sm border-0">
        <div class="card-header bg-transparent border-bottom py-3">
            <form method="GET" action="{{ route('admin.sms.index') }}" class="row g-2 align-items-center">
                <div class="col-md-6">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="ti ti-search"></i></span>
                        <input type="text"
                               name="search"
                               class="form-control"
                               value="{{ $search }}"
                               placeholder="Search by reference, phone number, service, country, or customer...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        @foreach($statuses as $st)
                            <option value="{{ $st->value }}" {{ $statusFilter === $st->value ? 'selected' : '' }}>
                                {{ $st->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                    @if($search !== '' || $statusFilter !== '')
                        <a href="{{ route('admin.sms.index') }}" class="btn btn-sm btn-light" title="Clear filters">
                            <i class="ti ti-x"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Reference</th>
                            <th>Customer</th>
                            <th>Service &amp; Country</th>
                            <th>Phone &amp; OTP Code</th>
                            <th>Pricing</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($activations as $act)
                            <tr>
                                <td>
                                    <code class="text-primary bg-light px-2 py-1 rounded fs-11">{{ $act->reference }}</code>
                                    <div class="text-muted fs-10 font-monospace mt-1">{{ $act->ulid }}</div>
                                </td>
                                <td>
                                    @if($act->customer)
                                        <a href="{{ route('admin.customers.show', $act->customer) }}" class="fw-semibold text-dark text-decoration-none fs-13">
                                            @<span>{{ $act->customer->username }}</span>
                                        </a>
                                        <div class="text-muted fs-11">{{ $act->customer->email }}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark fs-13">{{ $act->service_name }} <code class="fs-10">{{ $act->service_code }}</code></div>
                                    <div class="text-muted fs-11">{{ $act->country_name }} (#{{ $act->country_id }})</div>
                                </td>
                                <td>
                                    <div class="font-monospace fw-semibold text-dark fs-13">{{ $act->phone_number }}</div>
                                    @if($act->sms_code)
                                        <span class="badge bg-success-subtle text-success font-monospace fs-11">OTP: {{ $act->sms_code }}</span>
                                    @else
                                        <span class="text-muted fs-11">No OTP yet</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-bold text-dark fs-13">₦{{ number_format($act->amount_kobo / 100, 2) }}</div>
                                    <div class="text-muted fs-11">Cost: ${{ number_format((float) $act->provider_cost_usd, 4) }}</div>
                                </td>
                                <td>
                                    <span class="badge {{ $act->status->badgeClass() }} fs-11">{{ $act->status->label() }}</span>
                                </td>
                                <td class="fs-12 text-muted">
                                    {{ $act->created_at->format('M d, Y H:i') }}
                                </td>
                                <td class="text-end">
                                    @if($act->status->isOpen())
                                        <div class="d-inline-flex gap-1">
                                            <form method="POST" action="{{ route('admin.sms.sync', $act) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-soft-info" title="Sync OTP from provider">
                                                    <i class="ti ti-refresh fs-14"></i>
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.sms.cancel', $act) }}" class="d-inline form-confirm-cancel" data-ref="{{ $act->reference }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-soft-danger" title="Force Cancel & Refund Customer">
                                                    <i class="ti ti-x fs-14"></i>
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-muted fs-11">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="ti ti-message-code fs-36 d-block mb-2 text-secondary"></i>
                                    <h5>No SMS activations yet</h5>
                                    <p class="fs-13 mb-0">Instant SMS number purchases will appear here as customers verify accounts.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($activations->hasPages())
            <div class="card-footer bg-transparent border-top py-2 px-3">
                {{ $activations->links() }}
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.js') }}"></script>
<script>
    $(document).ready(function () {
        function fetchBalance(showToast = false) {
            const btn = $('#btn-refresh-balance');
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
                    $('#provider-balance-value').text(res.balance_formatted || '$0.00');
                    if (showToast) {
                        Swal.fire({ toast: true, position: 'top-end', timer: 2500, showConfirmButton: false, icon: 'success', title: res.message });
                    }
                },
                error: function (xhr) {
                    btn.prop('disabled', false);
                    $('#provider-balance-value').text('Offline');
                    if (showToast) {
                        const msg = xhr.responseJSON?.message || 'Unable to connect to SMS provider.';
                        Swal.fire({ icon: 'error', title: 'Connection Error', text: msg });
                    }
                }
            });
        }

        @if($hasApiKey)
            fetchBalance(false);
        @endif

        $('#btn-refresh-balance').on('click', function () {
            fetchBalance(true);
        });

        $(document).on('submit', '.form-confirm-cancel', function (e) {
            e.preventDefault();
            const form = this;
            const ref = $(form).data('ref');

            Swal.fire({
                title: `Cancel & Refund ${ref}?`,
                text: 'This will cancel the activation and refund the customer wallet in NGN.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, cancel & refund'
            }).then((res) => {
                if (res.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
</script>
@endsection
