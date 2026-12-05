@extends('layouts.admin')

@section('title', 'Edit Admin - @' . $adminUser->username)

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Edit Admin: @' . $adminUser->username,
        'subtitle' => 'Update administrator profile, role permissions, or password.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'Admins' => route('admin.admins.index'),
            '@' . $adminUser->username => route('admin.admins.show', $adminUser),
            'Edit' => null,
        ],
        'actions' => [
            [
                'label' => 'View Profile',
                'icon' => 'ti ti-eye',
                'class' => 'btn btn-soft-primary',
                'url' => route('admin.admins.show', $adminUser),
            ],
            [
                'label' => 'Back to Admins',
                'icon' => 'ti ti-arrow-left',
                'class' => 'btn btn-outline-secondary',
                'url' => route('admin.admins.index'),
            ],
        ],
    ])

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Please review the form errors below:</strong>
            <ul class="mb-0 mt-1 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.admins.update', $adminUser) }}">
        @csrf
        @method('PUT')
        @include('admin.admins.partials.form-fields', [
            'adminUser' => $adminUser,
            'isLastActiveSuperAdmin' => $isLastActiveSuperAdmin,
        ])
    </form>
</div>
@endsection
