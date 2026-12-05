@extends('layouts.admin')

@section('title', 'Create Admin User')

@section('content')
<div class="container-fluid">
    @include('layouts.partials.page-header', [
        'title' => 'Create Admin User',
        'subtitle' => 'Provision a new administrator account and assign its role.',
        'breadcrumbs' => [
            'Dashboard' => route('admin.dashboard'),
            'Admins' => route('admin.admins.index'),
            'Create' => null,
        ],
        'actions' => [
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

    <form method="POST" action="{{ route('admin.admins.store') }}">
        @csrf
        @include('admin.admins.partials.form-fields')
    </form>
</div>
@endsection
