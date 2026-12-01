<?php

declare(strict_types=1);

namespace App\\Services;

use App\\Models\\Order;
use App\\Models\\WorkflowDefinition;
use App\\Models\\WorkflowInstance;
use App\\Services\\WorkflowEngine;
use Illuminate\\Support\\Facades\\Log;
use Throwable;

/**
 * Mirrors authoritative order-domain states into the optional generic workflow.
 *
 * The order/payment/fulfillment services remain the source of truth. This adapter
 * never changes an order, payment, stock reservation, fulfillment or ledger entry.
 */
class OrderWorkflowAdapter
{
    public const WORKFLOW_CODE = 'order_lifecycle';
    public const ENTITY_TYPE = 'order';

    public function __construct(private readonly WorkflowEngine $engine)
    {
    }

    public function sync(int $orderId, ?int $actorId = null, ?string $note = null): void
    {
        try {
            $order = Order::query()->find($orderId);
            if (! $order) {
                return;
            }

            $workflow = WorkflowDefinition::query()
                ->where('code', self::WORKFLOW_CODE)
                ->where('entity_type', self::ENTITY_TYPE)
                ->where('is_active', true)
                ->first();

            if (! $workflow) {
                return;
            }

            $instance = WorkflowInstance::query()
                ->where('workflow_definition_id', $workflow->id)
                ->where('entity_type', self::ENTITY_TYPE)
                ->where('entity_id', $order->id)
                ->first();

            if (! $instance) {
                $initial = $workflow->statuses()
                    ->where('is_active', true)
                    ->where('is_initial', true)
                    ->first();

                // Do not create a misleading mirror if the configured initial
                // state does not represent the real checkout state.
                if (! $initial || $initial->code !== 'pending_payment') {
                    return;
                }

                $instance = $this->engine->start(
                    self::WORKFLOW_CODE,
                    self::ENTITY_TYPE,
                    $order->id,
                    $actorId
                );
            }

            $current = $instance->currentStatus()->first();
            if (! $current || $current->code === $order->status) {
                return;
            }

            $target = $workflow->statuses()
                ->where('code', $order->status)
                ->where('is_active', true)
                ->first();

            if (! $target || ! $workflow->transitions()
                ->where('from_status_id', $current->id)
                ->where('to_status_id', $target->id)
                ->where('is_active', true)
                ->exists()) {
                // Missing configuration must never block a committed domain event.
                return;
            }

            $actor = $actorId ? \\App\\Models\\User::query()->find($actorId) : null;
            $this->engine->transition($instance, $target->id, $actor, $note);
        } catch (Throwable $exception) {
            // The mirror is secondary. Never turn a committed order/payment event
            // into a failed checkout or webhook response.
            Log::warning('Order workflow mirror could not be synchronized.', [
                'order_id' => $orderId,
                'exception_class' => $exception::class,
            ]);
        }
    }
}
