<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorWithdrawalRequest extends Model
{
    protected $fillable = [
        'request_number', 'vendor_profile_id', 'amount', 'currency_code', 'status',
        'vendor_note', 'admin_note', 'reviewed_by', 'reviewed_at', 'payout_reference', 'paid_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:9', 'reviewed_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
