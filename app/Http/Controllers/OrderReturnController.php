<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\OrderReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderReturnController extends Controller
{
    public function store(Request $request, Order $order, OrderReturnService $service): RedirectResponse
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 404);
        $data = $request->validate([
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:10000000000', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'reason_code' => ['required', 'in:damaged,not_as_described,wrong_item,missing_parts,other'],
            'buyer_note' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);
        $item = OrderItem::query()->whereKey($data['order_item_id'])->where('order_id', $order->id)->firstOrFail();
        $path = null;
        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('documents/returns/'.date('Y/m'), 'local');
            abort_unless($path, 500, __('Return evidence storage failed.'));
        }
        try {
            $return = DB::transaction(function () use ($service, $order, $item, $request, $data, $path) {
                $return = $service->create($order, $item, $request->user(), (string) $data['quantity'], $data['reason_code'], $data['buyer_note'] ?? null);
                if ($path !== null) {
                    $file = $request->file('file');
                    Document::query()->create([
                        'documentable_type' => 'return_request', 'documentable_id' => $return->id,
                        'uploaded_by' => $request->user()->id, 'title' => __('Return request evidence'),
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'storage_disk' => 'local', 'storage_path' => $path,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'extension' => strtolower($file->getClientOriginalExtension()),
                        'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                        'category' => 'return_evidence', 'visibility' => 'customer_shared',
                    ]);
                }
                return $return;
            });
        } catch (\Throwable $exception) {
            if ($path !== null) Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', __('Return request ').$return->request_number.__(' has been submitted for review.'));
    }
}
