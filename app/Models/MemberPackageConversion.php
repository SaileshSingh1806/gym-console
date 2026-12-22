<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class MemberPackageConversion extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $guarded = [];

    protected $casts = [
        'source_paid_cents' => 'integer',
        'wallet_applied_cents' => 'integer',
        'paid_now_cents' => 'integer',
        'target_fee_cents' => 'integer',
        'target_paid_cents' => 'integer',
        'wallet_credited_cents' => 'integer',
    ];
}
