<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAccountMapping extends Model
{
    protected $fillable = ['store_id', 'inventory_account_id', 'grni_account_id', 'adjustment_gain_account_id', 'adjustment_loss_account_id', 'cogs_account_id', 'created_by', 'updated_by'];

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function inventoryAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'inventory_account_id'); }
    public function grniAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'grni_account_id'); }
    public function adjustmentGainAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'adjustment_gain_account_id'); }
    public function adjustmentLossAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'adjustment_loss_account_id'); }
    public function cogsAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'cogs_account_id'); }
}
