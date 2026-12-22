<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class MemberCreditTransaction extends Model
{
    use BelongsToBranch, BelongsToTenant;

    protected $guarded = [];

    protected $casts = [
        'amount_cents' => 'integer',
    ];
}
