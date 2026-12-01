<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowTransition extends Model
{
    protected $fillable = ['workflow_definition_id', 'from_status_id', 'to_status_id', 'label', 'allowed_role', 'requires_note', 'is_active'];

    protected function casts(): array { return ['requires_note' => 'boolean', 'is_active' => 'boolean']; }

    public function workflow(): BelongsTo { return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id'); }
    public function fromStatus(): BelongsTo { return $this->belongsTo(WorkflowStatus::class, 'from_status_id'); }
    public function toStatus(): BelongsTo { return $this->belongsTo(WorkflowStatus::class, 'to_status_id'); }
}
