<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkflowDefinition extends Model
{
    protected $fillable = ['code', 'name', 'entity_type', 'description', 'is_active', 'created_by'];

    protected function casts(): array { return ['is_active' => 'boolean']; }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function statuses(): HasMany { return $this->hasMany(WorkflowStatus::class)->orderBy('sort_order'); }
    public function transitions(): HasMany { return $this->hasMany(WorkflowTransition::class); }
    public function instances(): HasMany { return $this->hasMany(WorkflowInstance::class); }
}
