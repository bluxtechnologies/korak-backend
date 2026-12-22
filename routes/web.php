<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminCustomerController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminEmailController;
use App\Http\Controllers\Admin\AdminServiceController;
use App\Http\Controllers\Admin\AdminSmsController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminVpnController;
use App\Http\Controllers\Api\V1\Webhooks\FinityPayWebhookController;
use App\Http\Controllers\ServiceController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\Customer;
use App\Notifications\DeviceVerificationOtpNotification;
use App\Notifications\DeviceVerifiedNotification;
use App\Notifications\LockoutNotification;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\WelcomeNotification;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'status' => 'ok',
        'message' => 'Korak API is running.',
    ]);
});

// Public Website Service Availability Page
Route::get('services/{code}', [ServiceController::class, 'show'])->name('services.show');

// FinityPay / CoFinance Webhook endpoints at root (matching dashboard configuration)
Route::post('webhooks/cofinance', FinityPayWebhookController::class)->name('webhooks.cofinance.root');
Route::post('webhooks/finitypay', FinityPayWebhookController::class)->name('webhooks.finitypay.root');
Route::get('webhooks/cofinance', [FinityPayWebhookController::class, 'ping'])->name('webhooks.cofinance.ping');
Route::get('webhooks/finitypay', [FinityPayWebhookController::class, 'ping'])->name('webhooks.finitypay.ping');

// Developer local mail previews (Visually inspect templates in browser)
if (app()->environment('local')) {
    Route::prefix('dev/mail')->group(function (): void {
        Route::get('verify-device', function () {
            $customer = new Customer(['username' => 'alice', 'email' => 'alice@example.com']);
            $notification = new DeviceVerificationOtpNotification(
                code: '849201',
                deviceName: 'Chrome on macOS Sonoma',
                ipAddress: '192.168.1.42'
            );

            return $notification->toMail($customer)->render();
        });

        Route::get('reset-password', function () {
            $customer = new Customer(['username' => 'alice', 'email' => 'alice@example.com']);
            $notification = new ResetPasswordNotification(token: 'demo-sample-token-64-characters');

            return $notification->toMail($customer)->render();
        });

        Route::get('lockout', function () {
            $customer = new Customer(['username' => 'alice', 'email' => 'alice@example.com']);
            $notification = new LockoutNotification(durationMinutes: 15);

            return $notification->toMail($customer)->render();
        });

        Route::get('password-changed', function () {
            $customer = new Customer(['username' => 'alice', 'email' => 'alice@example.com']);
            $notification = new PasswordChangedNotification;

            return $notification->toMail($customer)->render();
        });

        Route::get('device-verified', function () {
            $customer = new Customer(['username' => 'alice', 'email' => 'alice@example.com']);
            $notification = new DeviceVerifiedNotification(
                deviceName: 'Safari on iPhone 16 Pro',
                ipAddress: '192.168.1.88'
            );

            return $notification->toMail($customer)->render();
        });

        Route::get('welcome', function () {
            $customer = new Customer([
                'username' => 'alice',
                'first_name' => 'Alice',
                'email' => 'alice@example.com',
            ]);

            return (new WelcomeNotification)->toMail($customer)->render();
        });
    });
}

Route::prefix('admininistator')->group(function (): void {
    Route::get('/', function () {
        return redirect()->route('admin.dashboard');
    });

    Route::middleware('guest:admin')->group(function (): void {
        Route::get('login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
        Route::post('login', [AdminAuthController::class, 'login'])->name('admin.login.submit');

        Route::get('forgot-password', [AdminAuthController::class, 'showForgotPasswordForm'])->name('admin.forgot-password');
        Route::post('forgot-password', [AdminAuthController::class, 'sendResetLinkEmail'])->name('admin.forgot-password.submit');

        Route::get('reset-password/{token}', [AdminAuthController::class, 'showResetPasswordForm'])->name('admin.reset-password');
        Route::post('reset-password', [AdminAuthController::class, 'resetPassword'])->name('admin.reset-password.submit');
    });

    Route::middleware('auth:admin')->group(function (): void {
        Route::post('logout', [AdminAuthController::class, 'logout'])->name('admin.logout');
        Route::get('dashboard', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('customers', [AdminCustomerController::class, 'index'])->name('admin.customers.index');
        Route::get('customers/{customer}', [AdminCustomerController::class, 'show'])->name('admin.customers.show');
        Route::get('customers/{customer}/transactions', [AdminCustomerController::class, 'transactions'])->name('admin.customers.transactions');
        Route::get('customers/{customer}/transactions/export', [AdminCustomerController::class, 'exportTransactions'])->name('admin.customers.transactions.export');
        Route::get('customers/{customer}/orders', [AdminCustomerController::class, 'orders'])->name('admin.customers.orders');
        Route::get('customers/{customer}/orders/export', [AdminCustomerController::class, 'exportOrders'])->name('admin.customers.orders.export');
        Route::get('customers/{customer}/analytics', [AdminCustomerController::class, 'analytics'])->name('admin.customers.analytics');
        Route::get('customers/{customer}/inflows', [AdminCustomerController::class, 'inflows'])->name('admin.customers.inflows');
        Route::get('customers/{customer}/inflows/export', [AdminCustomerController::class, 'exportInflows'])->name('admin.customers.inflows.export');
        Route::post('customers/{customer}/inflows/{fundingRecord}/reconcile', [AdminCustomerController::class, 'reconcileInflow'])->name('admin.customers.inflows.reconcile');
        Route::get('customers/{customer}/audit-logs', [AdminCustomerController::class, 'auditLogs'])->name('admin.customers.audit-logs');
        Route::put('customers/{customer}/profile', [AdminCustomerController::class, 'updateProfile'])->name('admin.customers.update-profile');
        Route::post('customers/{customer}/virtual-account/generate', [AdminCustomerController::class, 'generateVirtualAccount'])->name('admin.customers.generate-virtual-account');
        Route::post('customers/{customer}/toggle-device-verification', [AdminCustomerController::class, 'toggleDeviceVerification'])->name('admin.customers.toggle-device-verification');
        Route::post('customers/{customer}/clear-lockout', [AdminCustomerController::class, 'clearLockout'])->name('admin.customers.clear-lockout');

        Route::get('customers/{customer}/tickets', [AdminCustomerController::class, 'tickets'])->name('admin.customers.tickets');
        Route::get('customers/{customer}/tickets/{ticket}', [AdminCustomerController::class, 'showTicket'])->name('admin.customers.tickets.show');
        Route::post('customers/{customer}/tickets/{ticket}/reply', [AdminCustomerController::class, 'replyTicket'])->name('admin.customers.tickets.reply');
        Route::patch('customers/{customer}/tickets/{ticket}/status', [AdminCustomerController::class, 'updateTicketStatus'])->name('admin.customers.tickets.update-status');

        Route::post('customers/{customer}/wallet/adjust', [AdminCustomerController::class, 'adjustWallet'])->name('admin.customers.wallet.adjust');
        Route::post('customers/{customer}/toggle-lock', [AdminCustomerController::class, 'toggleLock'])->name('admin.customers.toggle-lock');
        Route::post('customers/{customer}/verify-email', [AdminCustomerController::class, 'verifyEmail'])->name('admin.customers.verify-email');
        Route::post('customers/{customer}/send-password-reset', [AdminCustomerController::class, 'sendPasswordReset'])->name('admin.customers.send-password-reset');
        Route::post('customers/{customer}/terminate-sessions', [AdminCustomerController::class, 'terminateSessions'])->name('admin.customers.terminate-sessions');
        Route::delete('customers/{customer}', [AdminCustomerController::class, 'destroy'])->name('admin.customers.destroy');

        // Korak Services Management
        Route::get('services', [AdminServiceController::class, 'index'])->name('admin.services.index');
        Route::post('services', [AdminServiceController::class, 'store'])->name('admin.services.store');
        Route::post('services/{service}/toggle', [AdminServiceController::class, 'toggle'])->name('admin.services.toggle');
        Route::put('services/{service}', [AdminServiceController::class, 'update'])->name('admin.services.update');
        Route::get('services/{service}/preview', [AdminServiceController::class, 'preview'])->name('admin.services.preview');

        // Instant SMS Verification Management & Provider Configuration
        Route::prefix('sms')->name('admin.sms.')->group(function (): void {
            Route::get('/', [AdminSmsController::class, 'index'])->name('index');
            Route::get('settings', [AdminSmsController::class, 'settings'])->name('settings');
            Route::put('settings', [AdminSmsController::class, 'updateSettings'])->name('settings.update');
            Route::post('test-connection', [AdminSmsController::class, 'testConnection'])->name('test-connection');
            Route::post('{activation}/sync', [AdminSmsController::class, 'sync'])->name('sync');
            Route::post('{activation}/cancel', [AdminSmsController::class, 'cancel'])->name('cancel');
        });

        // Disposable Email Activations & Provider Configuration
        Route::prefix('emails')->name('admin.emails.')->group(function (): void {
            Route::get('/', [AdminEmailController::class, 'index'])->name('index');
            Route::get('settings', [AdminEmailController::class, 'settings'])->name('settings');
            Route::put('settings', [AdminEmailController::class, 'updateSettings'])->name('settings.update');
            Route::post('test-connection', [AdminEmailController::class, 'testConnection'])->name('test-connection');
            Route::post('{activation}/sync', [AdminEmailController::class, 'sync'])->name('sync');
            Route::post('{activation}/cancel', [AdminEmailController::class, 'cancel'])->name('cancel');
        });

        // VPN & Encrypted Stock Management
        Route::prefix('vpn')->name('admin.vpn.')->group(function (): void {
            Route::get('/', [AdminVpnController::class, 'index'])->name('index');
            Route::post('orders/{order}/sync', [AdminVpnController::class, 'sync'])->name('orders.sync');
            Route::post('orders/{order}/refund', [AdminVpnController::class, 'refund'])->name('orders.refund');

            Route::get('plans', [AdminVpnController::class, 'plans'])->name('plans');
            Route::post('plans', [AdminVpnController::class, 'storePlan'])->name('plans.store');
            Route::post('plans/{plan}/toggle', [AdminVpnController::class, 'togglePlan'])->name('plans.toggle');

            Route::get('stock', [AdminVpnController::class, 'stock'])->name('stock');
            Route::post('stock', [AdminVpnController::class, 'storeStock'])->name('stock.store');
            Route::post('stock/{stockItem}/disable', [AdminVpnController::class, 'disableStock'])->name('stock.disable');

            Route::get('settings', [AdminVpnController::class, 'settings'])->name('settings');
            Route::put('settings', [AdminVpnController::class, 'updateSettings'])->name('settings.update');
            Route::post('test-connection', [AdminVpnController::class, 'testConnection'])->name('test-connection');
        });

        // Admin Users Management (SuperAdmin Only)
        Route::middleware(EnsureSuperAdmin::class)
            ->prefix('admins')
            ->name('admin.admins.')
            ->group(function (): void {
                Route::get('/', [AdminUserController::class, 'index'])->name('index');
                Route::get('create', [AdminUserController::class, 'create'])->name('create');
                Route::post('/', [AdminUserController::class, 'store'])->name('store');
                Route::get('{admin}', [AdminUserController::class, 'show'])->name('show');
                Route::get('{admin}/edit', [AdminUserController::class, 'edit'])->name('edit');
                Route::put('{admin}', [AdminUserController::class, 'update'])->name('update');
                Route::post('{admin}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('toggle-status');
                Route::post('{admin}/send-password-reset', [AdminUserController::class, 'sendPasswordReset'])->name('send-password-reset');
                Route::delete('{admin}', [AdminUserController::class, 'destroy'])->name('destroy');
            });

        // System Maintenance (SuperAdmin Only - useful when shell access is unavailable)
        Route::middleware(EnsureSuperAdmin::class)
            ->prefix('system')
            ->name('admin.system.')
            ->group(function (): void {
                Route::get('logs', [AdminDashboardController::class, 'logs'])->name('logs');
                Route::post('logs/clear', [AdminDashboardController::class, 'clearLogs'])->name('logs.clear');
                Route::post('migrate', [AdminDashboardController::class, 'migrate'])->name('migrate');
                Route::post('optimize-clear', [AdminDashboardController::class, 'optimizeClear'])->name('optimize-clear');
            });
    });
});
