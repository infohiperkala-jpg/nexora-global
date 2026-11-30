<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.dashboard', [
            'userCount' => User::query()->count(),
            'vendorCount' => VendorProfile::query()->count(),
            'pendingVendors' => VendorProfile::query()
                ->where('verification_status', 'pending')
                ->with('user')
                ->latest()
                ->limit(10)
                ->get(),
            'recentActivity' => AuditLog::query()
                ->with('actor')
                ->latest('created_at')
                ->limit(10)
                ->get(),
        ]);
    }
}
