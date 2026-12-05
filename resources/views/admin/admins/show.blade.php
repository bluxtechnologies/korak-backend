@extends('layouts.admin')

@section('title', 'Admin - @' . $adminUser->username)

@section('styles')
    <link rel="stylesheet" href="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.css') }}" />
@endsection

@section('content')
@php
    $currentActor = auth('admin')->user();
    $isSelf = $currentActor && $adminUser->is($currentActor);
@endphp

<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Administrator: @' . $adminUser->username,
        'subtitle' => 'Account profile, role access level, security controls, and audit activity.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'Admins' => route('admin.admins.index'),
            '@' . $adminUser->username => null,
        ],
        'actions' => [
            [
                'label' => 'Edit Admin',
                'icon' => 'ti ti-edit',
                'class' => 'btn btn-primary',
                'url' => route('admin.admins.edit', $adminUser),
            ],
            [
                'label' => 'Back to Admins',
                'icon' => 'ti ti-arrow-left',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.admins.index'),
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

    {{-- Admin Identity Hero Card --}}
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="avatar-lg">
                        <span class="avatar-title bg-light-primary text-primary rounded-circle fw-bold fs-24">
                            {{ strtoupper(substr($adminUser->first_name ?? $adminUser->username, 0, 1)) }}
                        </span>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h4 class="fs-18 fw-bold text-dark mb-0">{{ $adminUser->full_name }}</h4>
                            <span class="badge {{ $adminUser->role->badgeClass() }} fs-11">{{ $adminUser->role->label() }}</span>
                            @if($adminUser->is_active)
                                <span class="badge bg-success-subtle text-success fs-11">
                                    <i class="ti ti-circle-check me-1"></i> Active
                                </span>
                            @else
                                <span class="badge bg-danger-subtle text-danger fs-11">
                                    <i class="ti ti-lock me-1"></i> Inactive
                                </span>
                            @endif
                            @if($isSelf)
                                <span class="badge bg-primary-subtle text-primary fs-10">Your Account</span>
                            @endif
                        </div>
                        <div class="text-muted fs-13 mt-1">
                            <span class="me-3">@<span>{{ $adminUser->username }}</span></span>
                            <span><i class="ti ti-mail me-1"></i>{{ $adminUser->email }}</span>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    @if($adminUser->is_active)
                        <form method="POST" action="{{ route('admin.admins.send-password-reset', $adminUser) }}" class="d-inline form-confirm-action" data-confirm-text="Send a password reset link to {{ $adminUser->email }}?">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-soft-info">
                                <i class="ti ti-mail-forward me-1"></i> Send Password Reset
                            </button>
                        </form>
                    @endif

                    @unless($isSelf || $isLastActiveSuperAdmin)
                        <form method="POST" action="{{ route('admin.admins.toggle-status', $adminUser) }}" class="d-inline form-confirm-action" data-confirm-text="{{ $adminUser->is_active ? 'Deactivate @' . $adminUser->username . '? They will lose admin access.' : 'Reactivate @' . $adminUser->username . '?' }}">
                            @csrf
                            <button type="submit" class="btn btn-sm {{ $adminUser->is_active ? 'btn-soft-warning' : 'btn-soft-success' }}">
                                <i class="ti {{ $adminUser->is_active ? 'ti-lock' : 'ti-lock-open' }} me-1"></i>
                                {{ $adminUser->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>

                        <button type="button"
                                class="btn btn-sm btn-soft-danger btn-delete-admin"
                                data-action="{{ route('admin.admins.destroy', $adminUser) }}"
                                data-username="{{ $adminUser->username }}">
                            <i class="ti ti-trash me-1"></i> Delete
                        </button>
                    @endunless
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        {{-- Left Column: Account Details --}}
        <div class="col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-transparent border-bottom py-3">
                    <h5 class="card-title fs-14 fw-bold mb-0">
                        <i class="ti ti-id text-primary me-1"></i> Account Details
                    </h5>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled mb-0 fs-13">
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">First Name:</span>
                            <span class="fw-semibold text-dark">{{ $adminUser->first_name ?: '—' }}</span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Last Name:</span>
                            <span class="fw-semibold text-dark">{{ $adminUser->last_name ?: '—' }}</span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Username:</span>
                            <span class="font-monospace text-dark">@<span>{{ $adminUser->username }}</span></span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Email:</span>
                            <span class="fw-medium text-dark">{{ $adminUser->email }}</span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Email Verified:</span>
                            @if($adminUser->email_verified_at)
                                <span class="text-success"><i class="ti ti-circle-check me-1"></i> {{ $adminUser->email_verified_at->format('M d, Y') }}</span>
                            @else
                                <span class="badge bg-warning-subtle text-warning">Unverified</span>
                            @endif
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Phone:</span>
                            <span class="fw-medium text-dark">{{ $adminUser->phone ?: 'Not provided' }}</span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Role:</span>
                            <span class="badge {{ $adminUser->role->badgeClass() }}">{{ $adminUser->role->label() }}</span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Public ULID:</span>
                            <span class="font-monospace text-dark fs-11">{{ $adminUser->ulid }}</span>
                        </li>
                        <li class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="text-muted">Created On:</span>
                            <span class="text-dark">{{ $adminUser->created_at ? $adminUser->created_at->format('M d, Y H:i') : '—' }}</span>
                        </li>
                        <li class="d-flex justify-content-between align-items-center">
                            <span class="text-muted">Last Updated:</span>
                            <span class="text-dark">{{ $adminUser->updated_at ? $adminUser->updated_at->format('M d, Y H:i') : '—' }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        {{-- Right Column: Recent Audit Activity --}}
        <div class="col-lg-8">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
                    <h5 class="card-title fs-14 fw-bold mb-0">
                        <i class="ti ti-history text-primary me-1"></i> Recent Audit Activity
                    </h5>
                    <span class="text-muted fs-12">Latest 25 events</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Event</th>
                                    <th>Relation</th>
                                    <th>IP Address</th>
                                    <th>Details</th>
                                    <th>Occurred</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentEvents as $event)
                                    @php
                                        $isActor = $event->actor_type === $adminUser->getMorphClass() && (int) $event->actor_id === $adminUser->id;
                                    @endphp
                                    <tr>
                                        <td>
                                            <code class="text-primary bg-light px-2 py-1 rounded fs-11">
                                                {{ $event->event instanceof \BackedEnum ? $event->event->value : $event->event }}
                                            </code>
                                        </td>
                                        <td>
                                            <span class="badge {{ $isActor ? 'bg-info-subtle text-info' : 'bg-secondary-subtle text-secondary' }} fs-10">
                                                {{ $isActor ? 'Performed By' : 'Target' }}
                                            </span>
                                        </td>
                                        <td class="font-monospace fs-12 text-muted">{{ $event->ip_address ?: '—' }}</td>
                                        <td class="fs-12 text-muted">
                                            @if(is_array($event->metadata) && count($event->metadata) > 0)
                                                {{ collect($event->metadata)->map(fn ($v, $k) => "{$k}: " . (is_bool($v) ? ($v ? 'true' : 'false') : (is_scalar($v) ? $v : json_encode($v))))->implode(' | ') }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="fs-12 text-muted">
                                            {{ $event->occurred_at ? $event->occurred_at->format('M d, Y H:i') : '—' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-5 text-muted">
                                            <i class="ti ti-clipboard-off fs-28 d-block mb-2 text-secondary"></i>
                                            <span class="fs-13">No audit activity recorded for this administrator yet.</span>
                                        </td>
                                    </tr>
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

@section('scripts')
<script src="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.js') }}"></script>
<script>
    $(document).ready(function () {
        $(document).on('submit', '.form-confirm-action', function (e) {
            e.preventDefault();
            const form = this;
            const text = $(form).data('confirm-text') || 'Are you sure you want to continue?';

            Swal.fire({
                title: 'Confirm Action',
                text: text,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#7266ed',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, proceed',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });

        $(document).on('click', '.btn-delete-admin', function () {
            const btn = $(this);
            const actionUrl = btn.data('action');
            const username = btn.data('username');

            Swal.fire({
                title: `Delete @${username}?`,
                text: 'This permanently removes the administrator account. Audit records are retained.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, delete admin',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = $('<form>', { action: actionUrl, method: 'POST' }).append(
                        $('<input>', { type: 'hidden', name: '_token', value: $('meta[name="csrf-token"]').attr('content') }),
                        $('<input>', { type: 'hidden', name: '_method', value: 'DELETE' })
                    );
                    $('body').append(form);
                    form.submit();
                }
            });
        });
    });
</script>
@endsection
