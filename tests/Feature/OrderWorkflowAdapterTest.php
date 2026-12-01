<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowTransition;
use App\Services\OrderWorkflowAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderWorkflowAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_domain_states_are_mirrored_only_through_configured_transitions(): void
    {
        [$order, $pending, $paid] = $this->makeOrderWorkflow(true);
        $adapter = app(OrderWorkflowAdapter::class);

        $adapter->sync($order->id, $order->user_id, 'Order placed.');
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'current_status_id' => $pending->id,
        ]);

        // The payment domain service, not the workflow engine, changes this state.
        $order->update(['status' => 'paid']);
        $adapter->sync($order->id, null, 'Verified payment.');

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'current_status_id' => $paid->id,
        ]);
        $this->assertDatabaseCount('workflow_transition_logs', 2);
    }

    public function test_missing_order_transition_never_blocks_or_rewrites_domain_state(): void
    {
        [$order, $pending] = $this->makeOrderWorkflow(false);
        $adapter = app(OrderWorkflowAdapter::class);

        $adapter->sync($order->id);
        $order->update(['status' => 'paid']);
        $adapter->sync($order->id);

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'current_status_id' => $pending->id,
        ]);
        $this->assertDatabaseCount('workflow_transition_logs', 1);
    }

    private function makeOrderWorkflow(bool $withPaidTransition): array
    {
        $buyer = User::create([
            'name' => 'Order Workflow Buyer',
            'email' => 'order-workflow-'.Str::lower(Str::random(8)).'@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);

        $order = Order::create([
            'order_number' => 'NX-'.strtoupper(Str::random(12)),
            'user_id' => $buyer->id,
            'currency_code' => 'USD',
            'status' => 'pending_payment',
            'subtotal' => '25.000000000',
            'shipping_total' => '0.000000',
            'tax_total' => '0.000000',
            'grand_total' => '25.000000000',
            'idempotency_key' => (string) Str::uuid(),
            'placed_at' => now(),
        ]);

        $workflow = WorkflowDefinition::create([
            'code' => OrderWorkflowAdapter::WORKFLOW_CODE,
            'name' => 'Order lifecycle',
            'entity_type' => OrderWorkflowAdapter::ENTITY_TYPE,
            'is_active' => true,
        ]);
        $pending = $workflow->statuses()->create([
            'code' => 'pending_payment',
            'label' => 'Pending payment',
            'color' => 'orange',
            'sort_order' => 1,
            'is_initial' => true,
            'is_terminal' => false,
            'is_active' => true,
        ]);
        $paid = $workflow->statuses()->create([
            'code' => 'paid',
            'label' => 'Paid',
            'color' => 'green',
            'sort_order' => 2,
            'is_initial' => false,
            'is_terminal' => false,
            'is_active' => true,
        ]);

        if ($withPaidTransition) {
            WorkflowTransition::create([
                'workflow_definition_id' => $workflow->id,
                'from_status_id' => $pending->id,
                'to_status_id' => $paid->id,
                'label' => 'Payment confirmed',
                'allowed_role' => null,
                'requires_note' => false,
                'is_active' => true,
            ]);
        }

        return [$order, $pending, $paid];
    }
}
