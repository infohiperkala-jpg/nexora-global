<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowInstance extends Model
{
    protected $fillable = ['workflow_definition_id', 'entity_type', 'entity_id', 'current_status_id', 'version', 'started_by', 'started_at', 'completed_at'];

    protected function casts(): array { return ['started_at' => 'datetime', 'completed_at' => 'datetime']; }

    public function workflow(): BelongsTo { return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id'); }
    public function currentStatus(): BelongsTo { return $this->belongsTo(WorkflowStatus::class, 'current_status_id'); }
    public function logs(): HasMany { return $this->hasMany(WorkflowTransitionLog::class)->orderBy('created_at'); }
}
