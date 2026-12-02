<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformCurrency;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Services\OrderWorkflowAdapter;
use App\Services\Inventory\InventoryMovementService;
use App\Services\Inventory\WarehouseOrderAllocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CartController extends Controller
{
    private function activeCart(Request $request, ?string $currency = null): Cart
    {
        $currency ??= strtoupper((string) $request->query('currency', PlatformCurrency::query()->where('is_active', true)->where('is_default', true)->value('code') ?? 'USD'));
        abort_unless(PlatformCurrency::query()->where('code', $currency)->where('is_active', true)->exists(), 422, __('Selected currency is not active.'));

        return Cart::query()->firstOrCreate(
            ['user_id' => $request->user()->id, 'currency_code' => $currency, 'status' => 'active']
        );
    }

    public function index(Request $request): View
    {
        $request->validate(['currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/']]);
        $cart = $this->activeCart($request);
        $cart->load(['items.product.images', 'items.product.store', 'items.price', 'items.variant']);
        $checkoutKey = (string) Str::uuid();

        return view('cart.index', compact('cart', 'checkoutKey'));
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
        ]);
        $currency = strtoupper($data['currency']);

        DB::transaction(function () use ($request, $data, $currency): void {
            $product = Product::query()->with('store')->lockForUpdate()->findOrFail($data['product_id']);
            if ($product->status !== 'active' || $product->visibility !== 'public' || ! $product->published_at || $product->published_at->isFuture() || $product->store?->status !== 'active') {
                throw ValidationException::withMessages(['product_id' => __('This product is not currently available.')]);
            }
            $variant = ! empty($data['product_variant_id']) ? $product->variants()->whereKey($data['product_variant_id'])->where('is_active', true)->lockForUpdate()->first() : null;
            $hasVariants = $product->variants()->exists();
            if (($hasVariants && ! $variant) || (! empty($data['product_variant_id']) && ! $variant)) {
                throw ValidationException::withMessages(['product_variant_id' => __('Select an active variant for this product.')]);
            }
            $price = ProductPrice::query()->where('product_id', $product->id)->where('currency_code', $currency)->lockForUpdate()->first();
            if (! $price) {
                throw ValidationException::withMessages(['currency' => __('This product has no price in the selected currency.')]);
            }
            if ($variant && ((float) $price->amount + (float) $variant->price_adjustment) <= 0) {
                throw ValidationException::withMessages(['product_variant_id' => __('The resulting variant price must be greater than zero.')]);
            }
            $quantity = (float) $data['quantity'];
            $minimum = (float) $price->minimum_order_quantity;
            $step = max((float) $price->quantity_step, 0.001);
            if ($quantity < $minimum || abs((($quantity - $minimum) / $step) - round(($quantity - $minimum) / $step)) > 0.000001) {
                throw ValidationException::withMessages(['quantity' => __('Quantity must meet the minimum order and quantity step.')]);
            }
            $availableStock = $variant ? (int) $variant->stock_quantity : (int) $product->stock_quantity;
            if ($product->track_inventory && (floor($quantity) !== $quantity || $quantity > $availableStock)) {
                throw ValidationException::withMessages(['quantity' => __('Requested quantity exceeds available stock or must be a whole number.')]);
            }

            $cart = $this->activeCart($request, $currency);
            $itemQuery = CartItem::query()->where('cart_id', $cart->id)->where('product_price_id', $price->id);
            $variant ? $itemQuery->where('product_variant_id', $variant->id) : $itemQuery->whereNull('product_variant_id');
            $item = $itemQuery->lockForUpdate()->first();
            $newQuantity = $quantity + (float) ($item?->quantity ?? 0);
            if ($product->track_inventory && $newQuantity > $availableStock) {
                throw ValidationException::withMessages(['quantity' => __('The cart quantity exceeds available stock.')]);
            }
            if ($item) {
                $item->update(['quantity' => number_format($newQuantity, 3, '.', '')]);
            } else {
                $cart->items()->create(['product_id' => $product->id, 'product_variant_id' => $variant?->id, 'product_price_id' => $price->id, 'quantity' => number_format($quantity, 3, '.', '')]);
            }
        });

        return redirect()->route('cart.index', ['currency' => $currency])->with('status', __('Product added to cart.'));
    }

    public function update(Request $request, CartItem $item): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0', 'max:1000000']]);
        $cart = Cart::query()->where('user_id', $request->user()->id)->where('status', 'active')->findOrFail($item->cart_id);
        DB::transaction(function () use ($item, $cart, $data): void {
            $locked = CartItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $product = Product::query()->lockForUpdate()->findOrFail($locked->product_id);
            $variant = $locked->product_variant_id ? $product->variants()->whereKey($locked->product_variant_id)->where('is_active', true)->lockForUpdate()->firstOrFail() : null;
            $price = ProductPrice::query()->lockForUpdate()->findOrFail($locked->product_price_id);
            $quantity = (float) $data['quantity'];
            $minimum = (float) $price->minimum_order_quantity;
            $step = max((float) $price->quantity_step, 0.001);
            if ($quantity < $minimum || abs((($quantity - $minimum) / $step) - round(($quantity - $minimum) / $step)) > 0.000001) {
                throw ValidationException::withMessages(['quantity' => __('Quantity must meet the minimum order and quantity step.')]);
            }
            if ($product->track_inventory && (floor($quantity) !== $quantity || $quantity > (int) ($variant?->stock_quantity ?? $product->stock_quantity))) {
                throw ValidationException::withMessages(['quantity' => __('Requested quantity exceeds available stock.')]);
            }
            $locked->update(['quantity' => number_format($quantity, 3, '.', '')]);
        });

        return redirect()->route('cart.index', ['currency' => $cart->currency_code])->with('status', __('Cart updated.'));
    }

    public function remove(Request $request, CartItem $item): RedirectResponse
    {
        $cart = Cart::query()->where('user_id', $request->user()->id)->where('status', 'active')->findOrFail($item->cart_id);
        $item->delete();

        return redirect()->route('cart.index', ['currency' => $cart->currency_code])->with('status', __('Item removed.'));
    }

    public function checkout(Request $request, InventoryMovementService $inventory, WarehouseOrderAllocationService $warehouseAllocation): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'size:36', 'uuid']]);
        $existing = Order::query()->where('user_id', $request->user()->id)->where('idempotency_key', $data['idempotency_key'])->first();
        if ($existing) {
            return redirect()->route('orders.show', $existing);
        }

        $order = DB::transaction(function () use ($request, $data, $inventory, $warehouseAllocation): Order {
            $existingOrder = Order::query()->where('user_id', $request->user()->id)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existingOrder) {
                return $existingOrder;
            }
            $lockedCart = Cart::query()->where('user_id', $request->user()->id)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $existingOrder = Order::query()->where('user_id', $request->user()->id)->where('idempotency_key', $data['idempotency_key'])->lockForUpdate()->first();
            if ($existingOrder) {
                return $existingOrder;
            }
            $items = CartItem::query()->where('cart_id', $lockedCart->id)->orderBy('id')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
            }

            $subtotal = 0.0;
            $snapshots = [];
            foreach ($items as $item) {
                $product = Product::query()->with('store')->lockForUpdate()->findOrFail($item->product_id);
                $variant = $item->product_variant_id ? $product->variants()->whereKey($item->product_variant_id)->where('is_active', true)->lockForUpdate()->first() : null;
                $price = ProductPrice::query()->lockForUpdate()->findOrFail($item->product_price_id);
                $quantity = (float) $item->quantity;
                if ($price->product_id !== $product->id || $price->currency_code !== $lockedCart->currency_code ||
                    $product->status !== 'active' || $product->visibility !== 'public' || ! $product->published_at ||
                    $product->published_at->isFuture() || $product->store?->status !== 'active') {
                    throw ValidationException::withMessages(['cart' => __('A cart item is no longer available. Review your cart.')]);
                }
                if ($product->variants()->exists() && ! $variant) {
                    throw ValidationException::withMessages(['cart' => 'Select a valid active variant for '.$product->name.'.']);
                }
                $minimum = (float) $price->minimum_order_quantity;
                $step = max((float) $price->quantity_step, 0.001);
                if ($quantity < $minimum || abs((($quantity - $minimum) / $step) - round(($quantity - $minimum) / $step)) > 0.000001) {
                    throw ValidationException::withMessages(['cart' => __('A cart item no longer meets its minimum order quantity.')]);
                }
                if ($product->track_inventory) {
                    if (floor($quantity) !== $quantity || $quantity > (int) ($variant?->stock_quantity ?? $product->stock_quantity)) {
                        throw ValidationException::withMessages(['cart' => 'Stock changed for '.$product->name.'. Please review your cart.']);
                    }
                }
                $unitPrice = (float) $price->amount + (float) ($variant?->price_adjustment ?? 0);
                if ($unitPrice <= 0) {
                    throw ValidationException::withMessages(['cart' => 'The resulting variant price is invalid for '.$product->name.'.']);
                }
                $lineTotal = round($unitPrice * $quantity, 9);
                $subtotal += $lineTotal;
                $snapshots[] = [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'variant_name' => $variant?->name,
                    'variant_options' => $variant?->options,
                    'store_id' => $product->store_id,
                    'product_name' => $product->name,
                    'sku' => $variant?->sku ?? $product->sku,
                    'quantity' => number_format($quantity, 3, '.', ''),
                    'unit_price' => number_format($unitPrice, 6, '.', ''),
                    'line_total' => number_format($lineTotal, 9, '.', ''),
                    'currency_code' => $lockedCart->currency_code,
                    'inventory_reserved' => (bool) $product->track_inventory,
                ];
            }

            $order = Order::query()->create([
                'order_number' => 'NX-'.strtoupper(Str::random(12)),
                'user_id' => $request->user()->id,
                'currency_code' => $lockedCart->currency_code,
                'status' => 'pending_payment',
                'subtotal' => number_format($subtotal, 9, '.', ''),
                'shipping_total' => '0.000000',
                'tax_total' => '0.000000',
                'grand_total' => number_format($subtotal, 9, '.', ''),
                'idempotency_key' => $data['idempotency_key'],
                'placed_at' => now(),
            ]);
            $order->items()->createMany($snapshots);
            foreach ($order->items as $orderItem) {
                $warehouseAllocation->reserve($orderItem, (int) $request->user()->id);
                if ($orderItem->inventory_reserved && $orderItem->product_id) {
                    $orderProduct = Product::query()->findOrFail($orderItem->product_id);
                    if ($orderItem->product_variant_id) {
                        $inventory->moveVariant($orderProduct, \App\Models\ProductVariant::query()->findOrFail($orderItem->product_variant_id), -((int) $orderItem->quantity), 'order_reserved', 'order_item', (int) $orderItem->id, (int) $request->user()->id, 'Variant stock reserved when order was placed.');
                        continue;
                    }
                    $inventory->move(
                        $orderProduct,
                        -((int) $orderItem->quantity),
                        'order_reserved',
                        'order_item',
                        (int) $orderItem->id,
                        (int) $request->user()->id,
                        'Stock reserved when order was placed.'
                    );
                }
            }
            $order->statusHistory()->create([
                'from_status' => null,
                'to_status' => 'pending_payment',
                'actor_user_id' => $request->user()->id,
                'note' => 'Order placed; payment provider is not connected by this phase.',
            ]);
            DB::afterCommit(fn () => app(OrderWorkflowAdapter::class)->sync($order->id, $request->user()->id, __('Order placed.')));
            $lockedCart->items()->delete();

            return $order;
        }, 3);

        return redirect()->route('orders.show', $order)->with('status', __('Order created. Payment is not yet available.'));
    }

    public function orders(Request $request): View
    {
        $orders = Order::query()->where('user_id', $request->user()->id)->withCount('items')->latest()->paginate(15);
        return view('orders.index', compact('orders'));
    }

    public function showOrder(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $order->load(['items', 'statusHistory.actor', 'fulfillments.store', 'returnRequests.orderItem']);
        return view('orders.show', compact('order'));
    }

    public function cancel(Request $request, Order $order, InventoryMovementService $inventory, WarehouseOrderAllocationService $warehouseAllocation): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        DB::transaction(function () use ($request, $order, $inventory, $warehouseAllocation): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_payment') {
                throw ValidationException::withMessages(['order' => __('Only unpaid pending orders can be cancelled by the buyer.')]);
            }
            foreach ($locked->items as $item) {
                $warehouseAllocation->releaseForOrderItem($item, (int) $request->user()->id);
                if (! $item->product_id) {
                    continue;
                }
                $product = Product::query()->lockForUpdate()->find($item->product_id);
                if ($product && $item->inventory_reserved && $item->product_variant_id) {
                    $variant = \App\Models\ProductVariant::query()->find($item->product_variant_id);
                    if ($variant) {
                        $inventory->moveVariant($product, $variant, (int) $item->quantity, 'reservation_released', 'order_item', (int) $item->id, (int) $request->user()->id, 'Variant stock released after buyer cancellation.');
                    }
                } elseif ($product && $item->inventory_reserved) {
                    $inventory->move($product, (int) $item->quantity, 'reservation_released', 'order_item', (int) $item->id, (int) $request->user()->id, 'Reserved stock released after buyer cancellation.');
                }
            }
            $locked->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $locked->statusHistory()->create([
                'from_status' => 'pending_payment',
                'to_status' => 'cancelled',
                'actor_user_id' => $request->user()->id,
                'note' => 'Cancelled by buyer; reserved stock released.',
            ]);
            DB::afterCommit(fn () => app(OrderWorkflowAdapter::class)->sync($locked->id, $request->user()->id, 'Cancelled by buyer; reserved stock released.'));
        }, 3);

        return redirect()->route('orders.show', $order)->with('status', __('Order cancelled and reserved stock released.'));
    }
}
