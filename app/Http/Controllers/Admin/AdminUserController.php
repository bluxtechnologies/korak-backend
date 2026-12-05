<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminRole;
use App\Enums\AuditEventName;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditEvent;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    /**
     * Create a new AdminUserController instance.
     */
    public function __construct(
        protected AuditLogger $auditLogger,
    ) {}

    /**
     * Display a paginated directory of admin users with KPI metrics and filters.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = trim((string) $request->query('role', ''));
        $status = trim((string) $request->query('status', ''));

        $query = Admin::query()->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('ulid', 'like', "%{$search}%");
            });
        }

        if ($role !== '' && AdminRole::tryFrom($role) !== null) {
            $query->where('role', $role);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $admins = $query->paginate(15)->withQueryString();

        return view('admin.admins.index', [
            'admins' => $admins,
            'roles' => AdminRole::cases(),
            'search' => $search,
            'roleFilter' => $role,
            'statusFilter' => $status,
            'totalAdmins' => Admin::count(),
            'activeAdmins' => Admin::where('is_active', true)->count(),
            'superAdmins' => Admin::where('role', AdminRole::SuperAdmin->value)->count(),
            'inactiveAdmins' => Admin::where('is_active', false)->count(),
        ]);
    }

    /**
     * Show the standalone page for creating a new admin user.
     */
    public function create(): View
    {
        return view('admin.admins.create', [
            'roles' => AdminRole::cases(),
        ]);
    }

    /**
     * Store a newly created admin user in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash', 'unique:admins,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:admins,email'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['required', Rule::enum(AdminRole::class)],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
            'is_active' => ['nullable', 'boolean'],
            'verify_email' => ['nullable', 'boolean'],
        ]);

        /** @var Admin $actor */
        $actor = $request->user('admin');

        $admin = Admin::create([
            'username' => Str::lower(trim($validated['username'])),
            'email' => Str::lower(trim($validated['email'])),
            'first_name' => $this->nullableTrim($validated['first_name'] ?? null),
            'last_name' => $this->nullableTrim($validated['last_name'] ?? null),
            'phone' => $this->nullableTrim($validated['phone'] ?? null),
            'role' => AdminRole::from($validated['role']),
            'password' => $validated['password'],
            'is_active' => $request->boolean('is_active', true),
            'email_verified_at' => $request->boolean('verify_email', true) ? now() : null,
        ]);

        $this->auditLogger->log(
            event: AuditEventName::ADMIN_CREATED,
            actor: $actor,
            subject: $admin,
            metadata: [
                'target_username' => $admin->username,
                'role' => $admin->role->value,
                'is_active' => $admin->is_active,
            ],
        );

        return redirect()
            ->route('admin.admins.show', $admin)
            ->with('success', "Administrator @{$admin->username} was created successfully.");
    }

    /**
     * Display the standalone admin user detail and audit activity view.
     */
    public function show(Admin $admin): View
    {
        $recentEvents = AuditEvent::query()
            ->where(function ($q) use ($admin): void {
                $q->where(function ($sub) use ($admin): void {
                    $sub->where('actor_type', $admin->getMorphClass())
                        ->where('actor_id', $admin->id);
                })->orWhere(function ($sub) use ($admin): void {
                    $sub->where('subject_type', $admin->getMorphClass())
                        ->where('subject_id', $admin->id);
                });
            })
            ->latest('occurred_at')
            ->latest('id')
            ->limit(25)
            ->get();

        $activeSuperAdminCount = Admin::where('role', AdminRole::SuperAdmin->value)
            ->where('is_active', true)
            ->count();

        return view('admin.admins.show', [
            'adminUser' => $admin,
            'recentEvents' => $recentEvents,
            'isLastActiveSuperAdmin' => $admin->isSuperAdmin() && $admin->is_active && $activeSuperAdminCount <= 1,
        ]);
    }

    /**
     * Show the standalone page for editing an existing admin user.
     */
    public function edit(Admin $admin): View
    {
        $activeSuperAdminCount = Admin::where('role', AdminRole::SuperAdmin->value)
            ->where('is_active', true)
            ->count();

        return view('admin.admins.edit', [
            'adminUser' => $admin,
            'roles' => AdminRole::cases(),
            'isLastActiveSuperAdmin' => $admin->isSuperAdmin() && $admin->is_active && $activeSuperAdminCount <= 1,
        ]);
    }

    /**
     * Update an existing admin user in storage.
     */
    public function update(Request $request, Admin $admin): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash', Rule::unique('admins', 'username')->ignore($admin->id)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('admins', 'email')->ignore($admin->id)],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['required', Rule::enum(AdminRole::class)],
            'password' => ['nullable', 'string', 'confirmed', PasswordRule::min(8)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        /** @var Admin $actor */
        $actor = $request->user('admin');
        $newRole = AdminRole::from($validated['role']);
        $newIsActive = $request->boolean('is_active');

        // Self-protection guardrails
        if ($admin->is($actor)) {
            if (! $newIsActive) {
                return back()
                    ->withInput()
                    ->withErrors(['is_active' => 'You cannot deactivate your own administrator account.']);
            }

            if ($newRole !== AdminRole::SuperAdmin) {
                return back()
                    ->withInput()
                    ->withErrors(['role' => 'You cannot demote your own Super Admin role.']);
            }
        }

        // Last active Super Admin protection
        if ($this->wouldEliminateLastActiveSuperAdmin($admin, $newRole, $newIsActive)) {
            return back()
                ->withInput()
                ->withErrors(['role' => 'Cannot demote or deactivate the last remaining active Super Admin account.']);
        }

        $previousRole = $admin->role->value;
        $previousActive = $admin->is_active;

        $updatePayload = [
            'username' => Str::lower(trim($validated['username'])),
            'email' => Str::lower(trim($validated['email'])),
            'first_name' => $this->nullableTrim($validated['first_name'] ?? null),
            'last_name' => $this->nullableTrim($validated['last_name'] ?? null),
            'phone' => $this->nullableTrim($validated['phone'] ?? null),
            'role' => $newRole,
            'is_active' => $newIsActive,
        ];

        $passwordChanged = filled($validated['password'] ?? null);
        if ($passwordChanged) {
            $updatePayload['password'] = $validated['password'];
        }

        $admin->update($updatePayload);

        $this->auditLogger->log(
            event: AuditEventName::ADMIN_UPDATED,
            actor: $actor,
            subject: $admin,
            metadata: [
                'target_username' => $admin->username,
                'previous_role' => $previousRole,
                'new_role' => $newRole->value,
                'previous_active' => $previousActive,
                'new_active' => $newIsActive,
                'password_changed' => $passwordChanged,
            ],
        );

        return redirect()
            ->route('admin.admins.show', $admin)
            ->with('success', "Administrator @{$admin->username} updated successfully.");
    }

    /**
     * Toggle active/inactive state of an admin user.
     */
    public function toggleStatus(Admin $admin, Request $request): JsonResponse|RedirectResponse
    {
        /** @var Admin $actor */
        $actor = $request->user('admin');
        $targetState = ! $admin->is_active;

        if ($admin->is($actor) && ! $targetState) {
            return $this->guardrailError($request, 'You cannot deactivate your own administrator account.');
        }

        if ($this->wouldEliminateLastActiveSuperAdmin($admin, $admin->role, $targetState)) {
            return $this->guardrailError($request, 'Cannot deactivate the last remaining active Super Admin account.');
        }

        $admin->is_active = $targetState;
        $admin->save();

        $this->auditLogger->log(
            event: AuditEventName::ADMIN_STATUS_TOGGLED,
            actor: $actor,
            subject: $admin,
            metadata: [
                'target_username' => $admin->username,
                'is_active' => $admin->is_active,
            ],
        );

        $verb = $admin->is_active ? 'activated' : 'deactivated';
        $message = "Administrator @{$admin->username} has been {$verb}.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'is_active' => $admin->is_active,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Dispatch a password reset email to the target admin account.
     */
    public function sendPasswordReset(Admin $admin, Request $request): JsonResponse|RedirectResponse
    {
        /** @var Admin $actor */
        $actor = $request->user('admin');

        if (! $admin->is_active) {
            return $this->guardrailError($request, 'Cannot send a password reset link to a deactivated admin account.');
        }

        Password::broker('admins')->sendResetLink(['email' => $admin->email]);

        $this->auditLogger->log(
            event: AuditEventName::ADMIN_PASSWORD_RESET_SENT,
            actor: $actor,
            subject: $admin,
            metadata: [
                'target_username' => $admin->username,
                'target_email' => $admin->email,
            ],
        );

        $message = "Password reset link dispatched to {$admin->email}.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Permanently delete an admin user account.
     */
    public function destroy(Admin $admin, Request $request): JsonResponse|RedirectResponse
    {
        /** @var Admin $actor */
        $actor = $request->user('admin');

        if ($admin->is($actor)) {
            return $this->guardrailError($request, 'You cannot delete your own administrator account.');
        }

        if ($this->wouldEliminateLastActiveSuperAdmin($admin, $admin->role, false)) {
            return $this->guardrailError($request, 'Cannot delete the last remaining active Super Admin account.');
        }

        $username = $admin->username;
        $role = $admin->role->value;

        DB::transaction(function () use ($actor, $admin, $username, $role): void {
            $this->auditLogger->log(
                event: AuditEventName::ADMIN_DELETED,
                actor: $actor,
                subject: $admin,
                metadata: [
                    'deleted_username' => $username,
                    'deleted_email' => $admin->email,
                    'deleted_role' => $role,
                ],
            );

            $admin->delete();
        });

        $message = "Administrator @{$username} has been deleted.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'redirect_url' => route('admin.admins.index'),
            ]);
        }

        return redirect()->route('admin.admins.index')->with('success', $message);
    }

    /**
     * Determine whether an update, deactivation, or deletion would leave zero active Super Admins.
     */
    protected function wouldEliminateLastActiveSuperAdmin(Admin $target, AdminRole $resultingRole, bool $resultingActive): bool
    {
        $wasActiveSuperAdmin = $target->isSuperAdmin() && $target->is_active;
        $remainsActiveSuperAdmin = $resultingRole === AdminRole::SuperAdmin && $resultingActive;

        if (! $wasActiveSuperAdmin || $remainsActiveSuperAdmin) {
            return false;
        }

        $otherActiveSuperAdmins = Admin::where('role', AdminRole::SuperAdmin->value)
            ->where('is_active', true)
            ->where('id', '!=', $target->id)
            ->count();

        return $otherActiveSuperAdmins === 0;
    }

    /**
     * Return a standardized 422 JSON or redirect error response for guardrail violations.
     */
    protected function guardrailError(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
            ], 422);
        }

        return back()->with('error', $message);
    }

    /**
     * Trim a nullable string and convert empty strings to null.
     */
    protected function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
