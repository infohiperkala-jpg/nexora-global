<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowTransitionLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['workflow_instance_id', 'from_status_id', 'to_status_id', 'actor_user_id', 'transition_label', 'note', 'metadata', 'created_at'];

    protected function casts(): array { return ['metadata' => 'array', 'created_at' => 'datetime']; }

    public function instance(): BelongsTo { return $this->belongsTo(WorkflowInstance::class, 'workflow_instance_id'); }
    public function fromStatus(): BelongsTo { return $this->belongsTo(WorkflowStatus::class, 'from_status_id'); }
    public function toStatus(): BelongsTo { return $this->belongsTo(WorkflowStatus::class, 'to_status_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_user_id'); }
}
