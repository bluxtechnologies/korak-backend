@extends('layouts.admin')

@section('title', 'Admin Users')

@section('styles')
    <link rel="stylesheet" href="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.css') }}" />
@endsection

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Admin Users',
        'subtitle' => 'Create, view, edit, and control role permissions for platform administrators.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'Admins' => null,
        ],
        'actions' => [
            [
                'label' => 'Create Admin User',
                'icon' => 'ti ti-user-plus',
                'class' => 'btn btn-primary',
                'url' => route('admin.admins.create'),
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

    {{-- KPI Stat Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body d-flex align-items-center justify-content-between p-3">
                    <div>
                        <span class="text-muted fs-12 text-uppercase fw-semibold">Total Admins</span>
                        <h3 class="fs-22 fw-bold text-dark mb-0 mt-1">{{ $totalAdmins }}</h3>
                        <span class="text-muted fs-11">Registered accounts</span>
                    </div>
                    <div class="avatar-md bg-light-primary rounded-circle d-flex align-items-center justify-content-center">
                        <i class="ti ti-shield-lock fs-24 text-primary"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body d-flex align-items-center justify-content-between p-3">
                    <div>
                        <span class="text-muted fs-12 text-uppercase fw-semibold">Active Admins</span>
                        <h3 class="fs-22 fw-bold text-success mb-0 mt-1" id="stat-active-admins">{{ $activeAdmins }}</h3>
                        <span class="text-muted fs-11">Can sign in</span>
                    </div>
                    <div class="avatar-md bg-light-success rounded-circle d-flex align-items-center justify-content-center">
                        <i class="ti ti-circle-check fs-24 text-success"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body d-flex align-items-center justify-content-between p-3">
                    <div>
                        <span class="text-muted fs-12 text-uppercase fw-semibold">Super Admins</span>
                        <h3 class="fs-22 fw-bold text-primary mb-0 mt-1">{{ $superAdmins }}</h3>
                        <span class="text-muted fs-11">Full privilege level</span>
                    </div>
                    <div class="avatar-md bg-light-info rounded-circle d-flex align-items-center justify-content-center">
                        <i class="ti ti-crown fs-24 text-info"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body d-flex align-items-center justify-content-between p-3">
                    <div>
                        <span class="text-muted fs-12 text-uppercase fw-semibold">Inactive</span>
                        <h3 class="fs-22 fw-bold text-danger mb-0 mt-1" id="stat-inactive-admins">{{ $inactiveAdmins }}</h3>
                        <span class="text-muted fs-11">Access suspended</span>
                    </div>
                    <div class="avatar-md bg-light-danger rounded-circle d-flex align-items-center justify-content-center">
                        <i class="ti ti-lock fs-24 text-danger"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Filter & Table Card --}}
    <div class="card shadow-sm border-0">
        <div class="card-header bg-transparent border-bottom py-3">
            <form method="GET" action="{{ route('admin.admins.index') }}" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="ti ti-search"></i></span>
                        <input type="text"
                               name="search"
                               class="form-control"
                               value="{{ $search }}"
                               placeholder="Search by name, username, email, phone, or ULID...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="role" class="form-select form-select-sm">
                        <option value="">All Roles</option>
                        @foreach($roles as $roleOption)
                            <option value="{{ $roleOption->value }}" {{ $roleFilter === $roleOption->value ? 'selected' : '' }}>
                                {{ $roleOption->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $statusFilter === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Filter</button>
                    @if($search !== '' || $roleFilter !== '' || $statusFilter !== '')
                        <a href="{{ route('admin.admins.index') }}" class="btn btn-sm btn-light" title="Reset filters">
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
                            <th style="width: 50px;">#</th>
                            <th>Administrator</th>
                            <th>Contact</th>
                            <th>Role</th>
                            <th style="width: 150px;">Status</th>
                            <th>Created</th>
                            <th class="text-end" style="min-width: 160px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $currentActor = auth('admin')->user(); @endphp
                        @forelse($admins as $adminItem)
                            @php $isSelf = $currentActor && $adminItem->is($currentActor); @endphp
                            <tr id="admin-row-{{ $adminItem->id }}">
                                <td class="text-muted fs-12">
                                    {{ ($admins->currentPage() - 1) * $admins->perPage() + $loop->iteration }}
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="avatar-sm">
                                            <span class="avatar-title bg-light-primary text-primary rounded-circle fw-semibold fs-14">
                                                {{ strtoupper(substr($adminItem->first_name ?? $adminItem->username, 0, 1)) }}
                                            </span>
                                        </div>
                                        <div>
                                            <h6 class="fs-14 mb-0 fw-semibold text-dark">
                                                <a href="{{ route('admin.admins.show', $adminItem) }}" class="text-dark text-decoration-none">
                                                    {{ $adminItem->full_name }}
                                                </a>
                                                @if($isSelf)
                                                    <span class="badge bg-primary-subtle text-primary fs-10 ms-1">You</span>
                                                @endif
                                            </h6>
                                            <span class="text-muted fs-12">@<span>{{ $adminItem->username }}</span></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="fs-13 text-dark">{{ $adminItem->email }}</div>
                                    <span class="text-muted fs-12">{{ $adminItem->phone ?: 'No phone' }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $adminItem->role->badgeClass() }} fs-11">
                                        {{ $adminItem->role->label() }}
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input switch-toggle-admin"
                                                   type="checkbox"
                                                   role="switch"
                                                   data-admin-id="{{ $adminItem->id }}"
                                                   data-username="{{ $adminItem->username }}"
                                                   data-action="{{ route('admin.admins.toggle-status', $adminItem) }}"
                                                   {{ $adminItem->is_active ? 'checked' : '' }}
                                                   {{ $isSelf ? 'disabled' : '' }}
                                                   title="{{ $isSelf ? 'Cannot deactivate your own account' : 'Toggle account active status' }}">
                                        </div>
                                        <span class="badge {{ $adminItem->is_active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} fs-11" id="admin-badge-{{ $adminItem->id }}">
                                            {{ $adminItem->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="fs-12 text-muted">
                                    {{ $adminItem->created_at ? $adminItem->created_at->format('M d, Y') : '—' }}
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ route('admin.admins.show', $adminItem) }}"
                                           class="btn btn-sm btn-soft-primary"
                                           title="View admin profile">
                                            <i class="ti ti-eye fs-15"></i>
                                        </a>
                                        <a href="{{ route('admin.admins.edit', $adminItem) }}"
                                           class="btn btn-sm btn-soft-info"
                                           title="Edit admin">
                                            <i class="ti ti-edit fs-15"></i>
                                        </a>
                                        @unless($isSelf)
                                            <button type="button"
                                                    class="btn btn-sm btn-soft-danger btn-delete-admin"
                                                    data-action="{{ route('admin.admins.destroy', $adminItem) }}"
                                                    data-username="{{ $adminItem->username }}"
                                                    title="Delete admin">
                                                <i class="ti ti-trash fs-15"></i>
                                            </button>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="ti ti-shield-off fs-36 d-block mb-2 text-secondary"></i>
                                    <h5>No admin users found</h5>
                                    <p class="fs-13 mb-0">Try adjusting your search criteria or create a new administrator.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($admins->hasPages())
            <div class="card-footer bg-transparent border-top py-2 px-3">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <span class="text-muted fs-12">
                        Showing {{ $admins->firstItem() }} to {{ $admins->lastItem() }} of {{ $admins->total() }} administrators
                    </span>
                    <div>{{ $admins->links() }}</div>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('admin/assets/vendor/sweetalert2/sweetalert2.min.js') }}"></script>
<script>
    $(document).ready(function () {
        $(document).on('change', '.switch-toggle-admin', function () {
            const toggle = $(this);
            const adminId = toggle.data('admin-id');
            const actionUrl = toggle.data('action');
            const isChecked = toggle.is(':checked');

            toggle.prop('disabled', true);

            $.ajax({
                url: actionUrl,
                type: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                },
                dataType: 'json',
                success: function (res) {
                    toggle.prop('disabled', false);
                    const badge = $(`#admin-badge-${adminId}`);
                    let activeCount = parseInt($('#stat-active-admins').text()) || 0;
                    let inactiveCount = parseInt($('#stat-inactive-admins').text()) || 0;

                    if (res.is_active) {
                        badge.removeClass('bg-danger-subtle text-danger').addClass('bg-success-subtle text-success').text('Active');
                        activeCount++;
                        inactiveCount = Math.max(0, inactiveCount - 1);
                    } else {
                        badge.removeClass('bg-success-subtle text-success').addClass('bg-danger-subtle text-danger').text('Inactive');
                        activeCount = Math.max(0, activeCount - 1);
                        inactiveCount++;
                    }

                    $('#stat-active-admins').text(activeCount);
                    $('#stat-inactive-admins').text(inactiveCount);

                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 2500,
                        icon: 'success',
                        title: res.message
                    });
                },
                error: function (xhr) {
                    toggle.prop('disabled', false);
                    toggle.prop('checked', !isChecked);

                    const errorMsg = (xhr.responseJSON && xhr.responseJSON.message)
                        ? xhr.responseJSON.message
                        : 'Unable to update administrator status.';

                    Swal.fire({
                        icon: 'error',
                        title: 'Action Blocked',
                        text: errorMsg,
                        confirmButtonColor: '#7266ed'
                    });
                }
            });
        });

        $(document).on('click', '.btn-delete-admin', function () {
            const btn = $(this);
            const actionUrl = btn.data('action');
            const username = btn.data('username');

            Swal.fire({
                title: `Delete @${username}?`,
                text: 'This permanently deletes the administrator account. Existing audit logs are preserved.',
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
