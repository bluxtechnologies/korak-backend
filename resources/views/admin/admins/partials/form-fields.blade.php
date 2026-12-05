@php
    $isEdit = isset($adminUser);
    $currentAdmin = auth('admin')->user();
    $isSelf = $isEdit && $currentAdmin && $adminUser->is($currentAdmin);
    $isProtectedSuperAdmin = $isEdit && ($isLastActiveSuperAdmin ?? false);
@endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-transparent border-bottom py-3">
                <h5 class="card-title fs-15 fw-bold mb-0">
                    <i class="ti ti-id text-primary me-1"></i> Identity &amp; Profile Details
                </h5>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="first_name" class="form-label fs-13 fw-semibold">First Name</label>
                        <input type="text"
                               id="first_name"
                               name="first_name"
                               class="form-control @error('first_name') is-invalid @enderror"
                               value="{{ old('first_name', $adminUser->first_name ?? '') }}"
                               placeholder="e.g. Collins"
                               maxlength="80">
                        @error('first_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="last_name" class="form-label fs-13 fw-semibold">Last Name</label>
                        <input type="text"
                               id="last_name"
                               name="last_name"
                               class="form-control @error('last_name') is-invalid @enderror"
                               value="{{ old('last_name', $adminUser->last_name ?? '') }}"
                               placeholder="e.g. Obaseki"
                               maxlength="80">
                        @error('last_name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="username" class="form-label fs-13 fw-semibold">
                            Username <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text">@</span>
                            <input type="text"
                                   id="username"
                                   name="username"
                                   class="form-control @error('username') is-invalid @enderror"
                                   value="{{ old('username', $adminUser->username ?? '') }}"
                                   placeholder="e.g. john_ops"
                                   required
                                   maxlength="50">
                            @error('username')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <span class="text-muted fs-11">Letters, numbers, dashes, and underscores only.</span>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label fs-13 fw-semibold">
                            Email Address <span class="text-danger">*</span>
                        </label>
                        <input type="email"
                               id="email"
                               name="email"
                               class="form-control @error('email') is-invalid @enderror"
                               value="{{ old('email', $adminUser->email ?? '') }}"
                               placeholder="admin@korakdigital.com"
                               required
                               maxlength="255">
                        @error('email')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="phone" class="form-label fs-13 fw-semibold">Phone Number</label>
                        <input type="text"
                               id="phone"
                               name="phone"
                               class="form-control @error('phone') is-invalid @enderror"
                               value="{{ old('phone', $adminUser->phone ?? '') }}"
                               placeholder="e.g. +2348012345678"
                               maxlength="32">
                        @error('phone')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title fs-15 fw-bold mb-0">
                        <i class="ti ti-key text-primary me-1"></i> {{ $isEdit ? 'Change Password (Optional)' : 'Initial Password Setup' }}
                    </h5>
                    <span class="text-muted fs-12">
                        {{ $isEdit ? 'Leave both fields blank to keep the current password unchanged.' : 'Set a strong initial password (minimum 8 characters).' }}
                    </span>
                </div>
                <button type="button" class="btn btn-sm btn-soft-primary" id="btn-generate-password">
                    <i class="ti ti-wand me-1"></i> Generate Strong Password
                </button>
            </div>
            <div class="card-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="password" class="form-label fs-13 fw-semibold">
                            {{ $isEdit ? 'New Password' : 'Password' }}
                            @unless($isEdit)
                                <span class="text-danger">*</span>
                            @endunless
                        </label>
                        <div class="input-group">
                            <input type="password"
                                   id="password"
                                   name="password"
                                   class="form-control @error('password') is-invalid @enderror"
                                   placeholder="{{ $isEdit ? 'Leave blank to keep existing' : 'Minimum 8 characters' }}"
                                   autocomplete="new-password"
                                   @unless($isEdit) required @endunless>
                            <button class="btn btn-outline-secondary btn-toggle-pwd" type="button" data-target="#password" title="Show/Hide Password">
                                <i class="ti ti-eye"></i>
                            </button>
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="password_confirmation" class="form-label fs-13 fw-semibold">
                            Confirm {{ $isEdit ? 'New Password' : 'Password' }}
                            @unless($isEdit)
                                <span class="text-danger">*</span>
                            @endunless
                        </label>
                        <div class="input-group">
                            <input type="password"
                                   id="password_confirmation"
                                   name="password_confirmation"
                                   class="form-control"
                                   placeholder="Re-enter password"
                                   autocomplete="new-password"
                                   @unless($isEdit) required @endunless>
                            <button class="btn btn-outline-secondary btn-toggle-pwd" type="button" data-target="#password_confirmation" title="Show/Hide Password">
                                <i class="ti ti-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header bg-transparent border-bottom py-3">
                <h5 class="card-title fs-15 fw-bold mb-0">
                    <i class="ti ti-shield-lock text-primary me-1"></i> Role &amp; Access Status
                </h5>
            </div>
            <div class="card-body p-4">
                <div class="mb-3">
                    <label for="role" class="form-label fs-13 fw-semibold">
                        Admin Role <span class="text-danger">*</span>
                    </label>
                    <select id="role"
                            name="role"
                            class="form-select @error('role') is-invalid @enderror"
                            required>
                        @php
                            $selectedRole = old('role', $isEdit ? $adminUser->role->value : \App\Enums\AdminRole::Admin->value);
                        @endphp
                        @foreach($roles as $roleOption)
                            <option value="{{ $roleOption->value }}" {{ $selectedRole === $roleOption->value ? 'selected' : '' }}>
                                {{ $roleOption->label() }}
                            </option>
                        @endforeach
                    </select>
                    @error('role')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="mt-2 p-2 rounded bg-light fs-11 text-muted">
                        <div><strong>Super Admin:</strong> Full platform &amp; admin user control.</div>
                        <div><strong>Admin:</strong> Customers, services, operations.</div>
                        <div><strong>Support:</strong> Customer inquiries &amp; support triage.</div>
                    </div>
                </div>

                @if($isSelf || $isProtectedSuperAdmin)
                    <div class="alert alert-warning py-2 px-3 fs-12 mb-3">
                        <i class="ti ti-shield-check me-1"></i>
                        @if($isSelf)
                            You are editing your own account. Self-demotion and self-deactivation are blocked.
                        @else
                            This is the last active Super Admin. Demotion and deactivation are blocked.
                        @endif
                    </div>
                @endif

                <div class="form-check form-switch mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input @error('is_active') is-invalid @enderror"
                           type="checkbox"
                           role="switch"
                           id="is_active"
                           name="is_active"
                           value="1"
                           {{ old('is_active', $isEdit ? ($adminUser->is_active ? '1' : '0') : '1') == '1' ? 'checked' : '' }}>
                    <label class="form-check-label fs-13 fw-semibold" for="is_active">
                        Account Active
                    </label>
                    <div class="text-muted fs-11">Inactive admins are blocked from signing in.</div>
                    @error('is_active')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                @unless($isEdit)
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="verify_email" value="0">
                        <input class="form-check-input"
                               type="checkbox"
                               role="switch"
                               id="verify_email"
                               name="verify_email"
                               value="1"
                               {{ old('verify_email', '1') == '1' ? 'checked' : '' }}>
                        <label class="form-check-label fs-13 fw-semibold" for="verify_email">
                            Mark Email Verified Immediately
                        </label>
                    </div>
                @endunless

                <hr class="my-3">

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i> {{ $isEdit ? 'Save Changes' : 'Create Admin User' }}
                    </button>
                    <a href="{{ $isEdit ? route('admin.admins.show', $adminUser) : route('admin.admins.index') }}" class="btn btn-light">
                        Cancel
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

@section('scripts')
<script>
    $(document).ready(function () {
        $('.btn-toggle-pwd').on('click', function () {
            const target = $($(this).data('target'));
            const icon = $(this).find('i');
            if (target.attr('type') === 'password') {
                target.attr('type', 'text');
                icon.removeClass('ti-eye').addClass('ti-eye-off');
            } else {
                target.attr('type', 'password');
                icon.removeClass('ti-eye-off').addClass('ti-eye');
            }
        });

        $('#btn-generate-password').on('click', function () {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*';
            let pwd = '';
            for (let i = 0; i < 14; i++) {
                pwd += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            $('#password').val(pwd).attr('type', 'text');
            $('#password_confirmation').val(pwd).attr('type', 'text');
            $('.btn-toggle-pwd i').removeClass('ti-eye').addClass('ti-eye-off');
        });
    });
</script>
@endsection
