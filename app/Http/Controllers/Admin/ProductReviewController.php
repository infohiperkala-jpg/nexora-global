<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductReviewController extends Controller
{
    public function index(): View
    {
        return view('admin.products.index', [
            'products' => Product::query()
                ->where('status', 'pending_review')
                ->with(['store.vendorProfile.user', 'category', 'prices', 'images'])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function approve(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->status === 'pending_review', 409);

        DB::transaction(function () use ($request, $product): void {
            $product->update([
                'status' => 'active',
                'published_at' => now(),
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'action' => 'product.approved',
                'subject_type' => Product::class,
                'subject_id' => $product->id,
                'metadata' => ['name' => $product->name],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Product approved and published.');
    }

    public function reject(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->status === 'pending_review', 409);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $product, $data): void {
            $product->update(['status' => 'rejected']);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'action' => 'product.rejected',
                'subject_type' => Product::class,
                'subject_id' => $product->id,
                'metadata' => ['reason' => $data['reason']],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Product rejected.');
    }
}
