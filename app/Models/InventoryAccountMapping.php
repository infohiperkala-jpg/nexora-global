<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAccountMapping extends Model
{
    protected $fillable = ['store_id', 'inventory_account_id', 'grni_account_id', 'accounts_payable_account_id', 'purchase_price_variance_account_id', 'created_by', 'updated_by'];

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function inventoryAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'inventory_account_id'); }
    public function grniAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'grni_account_id'); }
    public function accountsPayableAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'accounts_payable_account_id'); }
    public function purchasePriceVarianceAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'purchase_price_variance_account_id'); }
}
