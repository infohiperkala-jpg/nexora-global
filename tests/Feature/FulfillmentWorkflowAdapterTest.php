<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\VendorFulfillment;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowTransition;
use App\Services\FulfillmentWorkflowAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FulfillmentWorkflowAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_fulfillment_states_are_mirrored_through_configured_paths(): void
    {
        $fulfillment = VendorFulfillment::create([
            'order_id' => 1,
            'store_id' => 1,
            'status' => 'awaiting_shipment',
        ]);

        [$workflow, $waiting, $shipped, $delivered] = $this->makeWorkflow(true);
        $adapter = app(FulfillmentWorkflowAdapter::class);

        $adapter->sync($fulfillment->id);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'vendor_fulfillment',
            'entity_id' => $fulfillment->id,
            'current_status_id' => $waiting->id,
        ]);

        $fulfillment->update(['status' => 'shipped']);
        $adapter->sync($fulfillment->id);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'vendor_fulfillment',
            'entity_id' => $fulfillment->id,
            'current_status_id' => $shipped->id,
        ]);

        $fulfillment->update(['status' => 'delivered']);
        $adapter->sync($fulfillment->id);
        $this->assertSame('delivered', $fulfillment->fresh()->status);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'vendor_fulfillment',
            'entity_id' => $fulfillment->id,
            'current_status_id' => $delivered->id,
        ]);
        $this->assertDatabaseCount('workflow_transition_logs', 3);
    }

    public function test_missing_fulfillment_transition_does_not_change_domain_state(): void
    {
        $fulfillment = VendorFulfillment::create([
            'order_id' => 1,
            'store_id' => 1,
            'status' => 'awaiting_shipment',
        ]);
        [, $waiting] = $this->makeWorkflow(false);
        $adapter = app(FulfillmentWorkflowAdapter::class);

        $adapter->sync($fulfillment->id);
        $fulfillment->update(['status' => 'shipped']);
        $adapter->sync($fulfillment->id);

        $this->assertSame('shipped', $fulfillment->fresh()->status);
        $this->assertDatabaseHas('workflow_instances', [
            'entity_type' => 'vendor_fulfillment',
            'entity_id' => $fulfillment->id,
            'current_status_id' => $waiting->id,
        ]);
        $this->assertDatabaseCount('workflow_transition_logs', 1);
    }

    private function createFulfillment(): VendorFulfillment\n    {\n        $buyer = User::create(['name' => 'Workflow Buyer', 'email' => 'wf-buyer-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);\n        $seller = User::create(['name' => 'Workflow Seller', 'email' => 'wf-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);\n        $vendor = VendorProfile::create(['user_id' => $seller->id, 'business_name' => 'Workflow Vendor', 'verification_status' => 'approved']);\n        $store = Store::create(['vendor_profile_id' => $vendor->id, 'name' => 'Workflow Store', 'slug' => 'wf-'.Str::lower(Str::random(10)), 'status' => 'active']);\n        $order = Order::create([\n            'order_number' => 'NX-'.Str::upper(Str::random(12)),\n            'user_id' => $buyer->id,\n            'currency_code' => 'USD',\n            'status' => 'paid',\n            'subtotal' => '10.000000000',\n            'shipping_total' => '0.000000',\n            'tax_total' => '0.000000',\n            'grand_total' => '10.000000000',\n            'idempotency_key' => (string) Str::uuid(),\n            'placed_at' => now(),\n        ]);\n\n        return VendorFulfillment::create([\n            'order_id' => $order->id,\n            'store_id' => $store->id,\n            'status' => 'awaiting_shipment',\n        ]);\n    }\n\n    private function makeWorkflow(bool $withTransitions): array
    {
        $workflow = WorkflowDefinition::create([
            'code' => FulfillmentWorkflowAdapter::WORKFLOW_CODE,
            'name' => 'Vendor fulfillment lifecycle',
            'entity_type' => FulfillmentWorkflowAdapter::ENTITY_TYPE,
            'is_active' => true,
        ]);

        $statuses = [];
        foreach ([
            ['awaiting_shipment', 'Awaiting shipment', true, false],
            ['shipped', 'Shipped', false, false],
            ['delivered', 'Delivered', false, true],
        ] as $index => [$code, $label, $initial, $terminal]) {
            $statuses[] = $workflow->statuses()->create([
                'code' => $code,
                'label' => $label,
                'color' => $index === 2 ? 'green' : 'blue',
                'sort_order' => $index + 1,
                'is_initial' => $initial,
                'is_terminal' => $terminal,
                'is_active' => true,
            ]);
        }

        if ($withTransitions) {
            foreach ([[$statuses[0], $statuses[1]], [$statuses[1], $statuses[2]]] as [$from, $to]) {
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

        return [$workflow, ...$statuses];
    }
}
