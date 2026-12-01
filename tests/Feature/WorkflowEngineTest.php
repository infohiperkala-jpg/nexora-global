<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStatus;
use App\Models\WorkflowTransition;
use App\Services\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkflowEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_workflow_starts_once_and_records_initial_status(): void
    {
        [$workflow, $initial] = $this->makeWorkflow();
        $engine = app(WorkflowEngine::class);
        $first = $engine->start($workflow->code, $workflow->entity_type, 9001);
        $again = $engine->start($workflow->code, $workflow->entity_type, 9001);

        $this->assertSame($initial->id, $first->current_status_id);
        $this->assertSame($first->id, $again->id);
        $this->assertDatabaseCount('workflow_instances', 1);
        $this->assertDatabaseCount('workflow_transition_logs', 1);
    }

    public function test_transition_requires_configured_path_role_and_note(): void
    {
        [$workflow, $initial, $review, $done] = $this->makeWorkflow();
        $role = Role::create(['name' => 'Quality Reviewer', 'slug' => 'quality-reviewer']);
        $actor = User::create([
            'name' => 'Workflow Reviewer',
            'email' => 'workflow-'.Str::random(8).'@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);
        $actor->roles()->attach($role->id);
        $instance = app(WorkflowEngine::class)->start($workflow->code, $workflow->entity_type, 9002, $actor->id);

        try {
            app(WorkflowEngine::class)->transition($instance, $review->id, $actor);
            $this->fail('A required transition note must be enforced.');
        } catch (ValidationException) {
            $this->assertSame($initial->id, $instance->fresh()->current_status_id);
        }

        $moved = app(WorkflowEngine::class)->transition($instance, $review->id, $actor, 'Inspection started');
        $this->assertSame($review->id, $moved->current_status_id);
        $completed = app(WorkflowEngine::class)->transition($moved, $done->id, $actor, 'Inspection passed');
        $this->assertSame($done->id, $completed->current_status_id);
        $this->assertNotNull($completed->completed_at);
        $this->assertDatabaseCount('workflow_transition_logs', 3);
    }

    public function test_unconfigured_transition_is_rejected(): void
    {
        [$workflow, $initial, $review] = $this->makeWorkflow(false);
        $instance = app(WorkflowEngine::class)->start($workflow->code, $workflow->entity_type, 9003);

        $this->expectException(ValidationException::class);
        app(WorkflowEngine::class)->transition($instance, $review->id, null);
    }

    private function makeWorkflow(bool $withTransitions = true): array
    {
        $workflow = WorkflowDefinition::create([
            'code' => 'quality_'.Str::lower(Str::random(8)),
            'name' => 'Quality inspection',
            'entity_type' => 'products',
            'is_active' => true,
        ]);
        $initial = $workflow->statuses()->create([
            'code' => 'submitted', 'label' => 'Submitted', 'color' => 'blue',
            'sort_order' => 1, 'is_initial' => true, 'is_terminal' => false, 'is_active' => true,
        ]);
        $review = $workflow->statuses()->create([
            'code' => 'under_review', 'label' => 'Under review', 'color' => 'orange',
            'sort_order' => 2, 'is_initial' => false, 'is_terminal' => false, 'is_active' => true,
        ]);
        $done = $workflow->statuses()->create([
            'code' => 'approved', 'label' => 'Approved', 'color' => 'green',
            'sort_order' => 3, 'is_initial' => false, 'is_terminal' => true, 'is_active' => true,
        ]);

        if ($withTransitions) {
            $workflow->transitions()->create([
                'from_status_id' => $initial->id, 'to_status_id' => $review->id,
                'label' => 'Start review', 'allowed_role' => 'quality-reviewer',
                'requires_note' => true, 'is_active' => true,
            ]);
            $workflow->transitions()->create([
                'from_status_id' => $review->id, 'to_status_id' => $done->id,
                'label' => 'Approve', 'allowed_role' => 'quality-reviewer',
                'requires_note' => true, 'is_active' => true,
            ]);
        }

        return [$workflow, $initial, $review, $done];
    }
}
