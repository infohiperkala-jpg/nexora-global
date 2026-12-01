<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowStatus extends Model
{
    protected $fillable = ['workflow_definition_id', 'code', 'label', 'color', 'sort_order', 'is_initial', 'is_terminal', 'is_active', 'metadata'];

    protected function casts(): array { return ['is_initial' => 'boolean', 'is_terminal' => 'boolean', 'is_active' => 'boolean', 'metadata' => 'array']; }

    public function workflow(): BelongsTo { return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id'); }
    public function outgoingTransitions(): HasMany { return $this->hasMany(WorkflowTransition::class, 'from_status_id'); }
}
