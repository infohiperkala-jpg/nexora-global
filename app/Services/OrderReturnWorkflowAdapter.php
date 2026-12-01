<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\OrderReturnRequest;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowInstance;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mirrors return-request domain states into the optional workflow engine.
 * A workflow transition never issues a refund or posts accounting entries.
 */
class OrderReturnWorkflowAdapter
{
    public const WORKFLOW_CODE = 'order_return_lifecycle';
    public const ENTITY_TYPE = 'order_return_request';

    public function __construct(private readonly WorkflowEngine $engine)
    {
    }

    public function sync(int $returnRequestId, ?int $actorId = null, ?string $note = null): void
    {
        try {
            $returnRequest = OrderReturnRequest::query()->find($returnRequestId);
            if (! $returnRequest) {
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
                ->where('entity_id', $returnRequest->id)
                ->first();

            if (! $instance) {
                $initial = $workflow->statuses()
                    ->where('is_active', true)
                    ->where('is_initial', true)
                    ->first();

                if (! $initial || $initial->code !== 'requested') {
                    return;
                }

                $instance = $this->engine->start(
                    self::WORKFLOW_CODE,
                    self::ENTITY_TYPE,
                    $returnRequest->id,
                    $actorId
                );
            }

            $current = $instance->currentStatus()->first();
            if (! $current || $current->code === $returnRequest->status) {
                return;
            }

            $target = $workflow->statuses()
                ->where('code', $returnRequest->status)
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
            Log::warning('Return workflow mirror could not be synchronized.', [
                'return_request_id' => $returnRequestId,
                'exception_class' => $exception::class,
            ]);
        }
    }
}
