<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Api\V1\Webhooks\SmsWebhookController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerVirtualAccount;
use App\Models\Wallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    /**
     * Display the admin dashboard.
     */
    public function index(Request $request): View
    {
        return view('admin.dashboard', [
            'admin' => $request->user('admin'),
            'totalCustomers' => Customer::count(),
            'totalVirtualAccounts' => CustomerVirtualAccount::count(),
            'totalWallets' => Wallet::count(),
        ]);
    }

    /**
     * Run pending database migrations from the Admin Panel (SuperAdmin only).
     */
    public function migrate(): RedirectResponse
    {
        Artisan::call('migrate', ['--force' => true]);
        $output = trim(Artisan::output());

        return back()->with('success', 'Migrations executed: '.($output !== '' ? $output : 'Nothing to migrate.'));
    }

    /**
     * Clear application config, route, and view caches (SuperAdmin only).
     */
    public function optimizeClear(): RedirectResponse
    {
        Artisan::call('optimize:clear');

        return back()->with('success', 'Application caches cleared successfully.');
    }

    /**
     * View recent application and webhook debug logs in the browser (SuperAdmin only).
     */
    public function logs(Request $request): View
    {
        $logPath = storage_path('logs/laravel.log');
        $filter = trim((string) $request->query('filter', ''));
        $lines = [];
        $fileSizeKb = 0.0;

        if (File::exists($logPath)) {
            $size = File::size($logPath);
            $fileSizeKb = round($size / 1024, 2);
            $maxBytes = 131072; // Read at most the last 128 KB

            $handle = fopen($logPath, 'rb');
            if ($handle !== false) {
                if ($size > $maxBytes) {
                    fseek($handle, -$maxBytes, SEEK_END);
                }

                $content = fread($handle, $maxBytes) ?: '';
                fclose($handle);

                $rawLines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];

                if ($filter !== '') {
                    $rawLines = array_values(array_filter(
                        $rawLines,
                        fn (string $line): bool => stripos($line, $filter) !== false,
                    ));
                }

                $lines = array_slice($rawLines, -250);
            }
        }

        $smsWebhookRoute = Route::getRoutes()->getByName('api.v1.webhooks.sms');
        $recentWebhooks = Cache::get(SmsWebhookController::RECENT_WEBHOOKS_CACHE_KEY, []);

        return view('admin.system.logs', [
            'lines' => array_reverse($lines),
            'recentWebhooks' => is_array($recentWebhooks) ? $recentWebhooks : [],
            'filter' => $filter,
            'fileSizeKb' => $fileSizeKb,
            'appEnv' => (string) config('app.env'),
            'appDebug' => (bool) config('app.debug'),
            'logLevel' => (string) config('logging.channels.single.level', env('LOG_LEVEL', 'debug')),
            'routesCached' => File::exists(base_path('bootstrap/cache/routes-v7.php')),
            'smsWebhookMethods' => $smsWebhookRoute?->methods() ?? [],
            'smsWebhookUri' => $smsWebhookRoute ? url($smsWebhookRoute->uri()) : url('/api/v1/webhooks/sms'),
        ]);
    }

    /**
     * Truncate the Laravel log file cleanly from the browser (SuperAdmin only).
     */
    public function clearLogs(): RedirectResponse
    {
        $logPath = storage_path('logs/laravel.log');

        if (File::exists($logPath)) {
            File::put($logPath, '');
        }

        return redirect()
            ->route('admin.system.logs')
            ->with('success', 'Application log file cleared.');
    }
}
