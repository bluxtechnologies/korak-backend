<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerVirtualAccount;
use App\Models\Wallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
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
}
