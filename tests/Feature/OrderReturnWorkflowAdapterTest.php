<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorFulfillment;
use App\Models\VendorProfile;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowTransition;
use App\Services\OrderReturnService;
use App\Services\OrderReturnWorkflowAdapter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderReturnWorkflowAdapterTest extends TestCase
{
    use DatabaseMigrations;

    public function test_return_states_are_mirrored_only_through_configured_transitions(): void
    {
        [$returnRequest, $admin] = $this->createReturnRequest();
        [$requested, $approved, $received, $refundPending] = $this->makeWorkflow(true);
        $adapter = app(OrderReturnWorkflowAdapter::class);

        $adapter->sync($returnRequest->id);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => OrderReturnWorkflowAdapter::ENTITY_TYPE,
            'entity_id' => $returnRequest->id,
            'current_status_id' => $requested->id,
        ]);

        $service = app(OrderReturnService::class);
        $service->review($returnRequest, $admin->id, 'approve', 'Approved after review.');
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => OrderReturnWorkflowAdapter::ENTITY_TYPE,
            'entity_id' => $returnRequest->id,
            'current_status_id' => $approved->id,
        ]);

        $service->confirmItemReceived($returnRequest->fresh(), $admin->id, 'Package inspected.');
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => OrderReturnWorkflowAdapter::ENTITY_TYPE,
            'entity_id' => $returnRequest->id,
            'current_status_id' => $received->id,
        ]);

        $service->queueRefund($returnRequest->fresh(), $admin->id, 'Ready for external refund review.');
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => OrderReturnWorkflowAdapter::ENTITY_TYPE,
            'entity_id' => $returnRequest->id,
            'current_status_id' => $refundPending->id,
        ]);
        $this->assertSame('refund_pending', $returnRequest->fresh()->status);
        $this->assertDatabaseCount('workflow_transition_logs', 4);
        $this->assertDatabaseCount('ledger_transactions', 0);
    }

    public function test_missing_return_transition_does_not_block_domain_state_or_create_refund(): void
    {
        [$returnRequest, $admin] = $this->createReturnRequest();
        [$requested] = $this->makeWorkflow(false);
        $adapter = app(OrderReturnWorkflowAdapter::class);

        $adapter->sync($returnRequest->id);
        app(OrderReturnService::class)->review($returnRequest, $admin->id, 'approve', 'Approved.');
        $adapter->sync($returnRequest->id);

        $this->assertSame('approved', $returnRequest->fresh()->status);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => OrderReturnWorkflowAdapter::ENTITY_TYPE,
            'entity_id' => $returnRequest->id,
            'current_status_id' => $requested->id,
        ]);
        $this->assertDatabaseCount('workflow_transition_logs', 1);
        $this->assertDatabaseCount('ledger_transactions', 0);
    }

    private function createReturnRequest(): array
    {
        $buyer = User::create(['name' => 'Workflow Return Buyer', 'email' => 'wr-buyer-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $seller = User::create(['name' => 'Workflow Return Seller', 'email' => 'wr-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $admin = User::create(['name' => 'Workflow Return Admin', 'email' => 'wr-admin-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $vendor = VendorProfile::create(['user_id' => $seller->id, 'business_name' => 'Workflow Return Vendor', 'verification_status' => 'approved']);
        $store = Store::create(['vendor_profile_id' => $vendor->id, 'name' => 'Workflow Return Store', 'slug' => 'wrr-'.Str::lower(Str::random(8)), 'status' => 'active']);
        $order = Order::create([
            'order_number' => 'NX-'.Str::upper(Str::random(12)), 'user_id' => $buyer->id,
            'currency_code' => 'USD', 'status' => 'delivered', 'subtotal' => '100.000000000',
            'shipping_total' => '0.000000', 'tax_total' => '0.000000', 'grand_total' => '100.000000000',
            'idempotency_key' => (string) Str::uuid(), 'placed_at' => now()->subDay(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'store_id' => $store->id, 'product_name' => 'Return workflow item',
            'quantity' => '1.000', 'unit_price' => '100.000000', 'line_total' => '100.000000000',
            'currency_code' => 'USD', 'inventory_reserved' => false,
        ]);
        VendorFulfillment::create(['order_id' => $order->id, 'store_id' => $store->id, 'status' => 'delivered', 'delivered_at' => now()]);
        $method = PaymentMethod::create(['code' => 'test-return-wf', 'name' => 'Test payment', 'driver' => 'test', 'connection_status' => 'connected', 'is_active' => true]);
        PaymentAttempt::create([
            'order_id' => $order->id, 'payment_method_id' => $method->id,
            'attempt_number' => 'PAY-'.Str::upper(Str::random(12)), 'status' => 'succeeded',
            'amount' => '100.000000000', 'currency_code' => 'USD',
            'idempotency_key' => (string) Str::uuid(), 'confirmed_at' => now(),
        ]);
        $returnRequest = app(OrderReturnService::class)->create($order, $item, $buyer, '1.000', 'damaged', 'Test return workflow.');
        return [$returnRequest, $admin];
    }

    private function makeWorkflow(bool $withTransitions): array
    {
        $workflow = WorkflowDefinition::create([
            'code' => OrderReturnWorkflowAdapter::WORKFLOW_CODE,
            'name' => 'Order return lifecycle',
            'entity_type' => OrderReturnWorkflowAdapter::ENTITY_TYPE,
            'is_active' => true,
        ]);

        $statuses = [];
        foreach ([
            ['requested', 'Requested', true, false],
            ['approved', 'Approved', false, false],
            ['item_received', 'Item received', false, false],
            ['refund_pending', 'Refund pending', false, false],
        ] as $index => [$code, $label, $initial, $terminal]) {
            $statuses[] = $workflow->statuses()->create([
                'code' => $code,
                'label' => $label,
                'color' => $index === 3 ? 'orange' : 'blue',
                'sort_order' => $index + 1,
                'is_initial' => $initial,
                'is_terminal' => $terminal,
                'is_active' => true,
            ]);
        }

        if ($withTransitions) {
            foreach ([[$statuses[0], $statuses[1]], [$statuses[1], $statuses[2]], [$statuses[2], $statuses[3]]] as [$from, $to]) {
                WorkflowTransition::create([
                    'workflow_definition_id' => $workflow->id,
                    'from_status_id' => $from->id,
                    'to_status_id' => $to->id,
                    'label' => $from->label.' to '.$to->label,
                    'allowed_role' => null,
                    'requires_note' => false,
                    'is_active' => true,
                ]);
            }
        }

        return $statuses;
    }
}
