<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\VendorProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:180'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'country_code' => ['nullable', 'string', 'size:2'],
        ]);

        if ($request->user()->vendorProfile()->exists()) {
            return response()->json(['message' => 'A vendor application already exists.'], 409);
        }

        $profile = VendorProfile::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'verification_status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Vendor application submitted for review.',
            'application_id' => $profile->id,
            'status' => $profile->verification_status,
        ], 201);
    }
}
