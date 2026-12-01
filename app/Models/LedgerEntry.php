<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    protected $fillable = ['ledger_transaction_id', 'ledger_account_id', 'vendor_profile_id', 'currency_code', 'debit', 'credit', 'memo'];
    protected function casts(): array { return ['debit' => 'decimal:9', 'credit' => 'decimal:9']; }
    public function transaction(): BelongsTo { return $this->belongsTo(LedgerTransaction::class, 'ledger_transaction_id'); }
    public function account(): BelongsTo { return $this->belongsTo(LedgerAccount::class, 'ledger_account_id'); }
    public function vendorProfile(): BelongsTo { return $this->belongsTo(VendorProfile::class); }
}
