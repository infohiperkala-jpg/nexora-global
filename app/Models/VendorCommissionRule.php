<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorCommissionRule extends Model
{
    protected $fillable = ['scope_key', 'vendor_profile_id', 'commission_bps', 'effective_from', 'is_active', 'updated_by'];

    protected function casts(): array
    {
        return ['commission_bps' => 'integer', 'effective_from' => 'datetime', 'is_active' => 'boolean'];
    }

    public function vendorProfile(): BelongsTo
    {
        return $this->belongsTo(VendorProfile::class);
    }
}
