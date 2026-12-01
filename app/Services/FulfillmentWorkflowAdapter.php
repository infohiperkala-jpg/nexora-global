<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\VendorFulfillment;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowInstance;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mirrors authoritative seller-fulfillment states into the optional workflow engine.
 * It never changes fulfillment, delivery evidence, order or ledger data.
 */
class FulfillmentWorkflowAdapter
{
    public const WORKFLOW_CODE = 'vendor_fulfillment_lifecycle';
    public const ENTITY_TYPE = 'vendor_fulfillment';

    public function __construct(private readonly WorkflowEngine $engine)
    {
    }

    public function sync(int $fulfillmentId, ?int $actorId = null, ?string $note = null): void
    {
        try {
            $fulfillment = VendorFulfillment::query()->find($fulfillmentId);
            if (! $fulfillment) {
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
                ->where('entity_id', $fulfillment->id)
                ->first();

            if (! $instance) {
                $initial = $workflow->statuses()
                    ->where('is_active', true)
                    ->where('is_initial', true)
                    ->first();

                if (! $initial || $initial->code !== 'awaiting_shipment') {
                    return;
                }

                $instance = $this->engine->start(
                    self::WORKFLOW_CODE,
                    self::ENTITY_TYPE,
                    $fulfillment->id,
                    $actorId
                );
            }

            $current = $instance->currentStatus()->first();
            if (! $current || $current->code === $fulfillment->status) {
                return;
            }

            $target = $workflow->statuses()
                ->where('code', $fulfillment->status)
                ->where('is_active', true)
                ->first();

            if (! $target || ! $workflow->transitions()
                ->where('from_status_id', $current->id)
                ->where('to_status_id', $target->id)
                ->where('is_active', true)
                ->exists()) {
                return;
            }

            $actor = $actorId ? User::query()->find($actorId) : null;
            $this->engine->transition($instance, $target->id, $actor, $note);
        } catch (Throwable $exception) {
            Log::warning('Fulfillment workflow mirror could not be synchronized.', [
                'fulfillment_id' => $fulfillmentId,
                'exception_class' => $exception::class,
            ]);
        }
    }
}
