<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\VendorProfile;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendorReviewController extends Controller
{
    public function approve(Request $request, VendorProfile $vendor): RedirectResponse
    {
        DB::transaction(function () use ($request, $vendor): void {
            $vendor->update(['verification_status' => 'approved']);

            $vendor->stores()->firstOrCreate(
                ['vendor_profile_id' => $vendor->id],
                [
                    'name' => $vendor->business_name,
                    'slug' => (Str::slug($vendor->business_name) ?: 'store').'-'.$vendor->id,
                    'status' => 'active',
                ]
            );

            $role = Role::query()->where('slug', 'vendor')->firstOrFail();
            $vendor->user->roles()->syncWithoutDetaching([
                $role->id => ['assigned_at' => now()],
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'action' => 'vendor.approved',
                'subject_type' => VendorProfile::class,
                'subject_id' => $vendor->id,
                'metadata' => ['business_name' => $vendor->business_name],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Vendor application approved.');
    }

    public function reject(Request $request, VendorProfile $vendor): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $vendor, $validated): void {
            $vendor->update([
                'verification_status' => 'rejected',
                'verification_notes' => $validated['reason'],
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'action' => 'vendor.rejected',
                'subject_type' => VendorProfile::class,
                'subject_id' => $vendor->id,
                'metadata' => ['reason' => $validated['reason']],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Vendor application rejected.');
    }
}
