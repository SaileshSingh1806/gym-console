<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MembershipPlan extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'name',
        'description',
        'plan_type',
        'max_members',
        'duration_type',
        'duration_value',
        'price',
        'tax_rate',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'is_active' => 'boolean',
        'duration_value' => 'integer',
        'max_members' => 'integer',
    ];

    public function registrationCapacity(): int
    {
        if ($this->plan_type === 'duo') {
            return 2;
        }

        return $this->max_members > 1 ? (int) $this->max_members
            : (in_array($this->plan_type, ['family', 'group'], true) ? 4 : 1);
    }

    public function requiresFullGroup(): bool
    {
        return $this->registrationCapacity() > 1 && $this->plan_type !== 'family';
    }

    public function additionalMemberRules(): string
    {
        $slots = $this->registrationCapacity() - 1;

        return 'required|array|list|'.($this->requiresFullGroup() ? "size:$slots" : "min:1|max:$slots");
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
