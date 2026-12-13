<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\TenantContext;
use Database\Factories\UserFactory;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone',
        'attendance_machine_id',
        'is_night_shift',
        'shift_hours',
        'avatar_url',
        'role',
        'status',
        'password',
        'metadata',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_night_shift' => 'boolean',
            'shift_hours' => 'float',
            'metadata' => 'array',
        ];
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user');
    }

    public function currentBranch(): ?Branch
    {
        return TenantContext::getBranch()
            ?? $this->tenant?->mainBranch
            ?? $this->tenant?->branches()->first();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function memberProfile(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    public function trainerProfile(): HasOne
    {
        return $this->hasOne(Trainer::class);
    }

    public function salesTargets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StaffSalesTarget::class);
    }

    public function currentSalesTarget(): ?StaffSalesTarget
    {
        $now = now();
        $target = $this->salesTargets()
            ->where('start_date', '<=', $now->toDateString())
            ->where('end_date', '>=', $now->toDateString())
            ->latest('id')
            ->first();

        if ($target) {
            return $target;
        }

        // Fallback: check metadata for default monthly target
        $meta = $this->metadata ?? [];
        $metaRev = (float) ($meta['monthly_sales_target'] ?? 0);
        $metaAdm = (int) ($meta['monthly_admissions_target'] ?? 0);

        if ($metaRev > 0 || $metaAdm > 0) {
            return new StaffSalesTarget([
                'tenant_id' => $this->tenant_id,
                'user_id' => $this->id,
                'period_type' => 'monthly',
                'period_key' => $now->format('Y-m'),
                'start_date' => $now->copy()->startOfMonth()->toDateString(),
                'end_date' => $now->copy()->endOfMonth()->toDateString(),
                'target_revenue' => $metaRev,
                'target_admissions' => $metaAdm,
            ]);
        }

        return null;
    }

    /**
     * Scope query to active non-member staff users belonging to the given tenant.
     */
    public function scopeActiveStaffForTenant(Builder $query, int $tenantId): Builder
    {
        return $query->where('tenant_id', $tenantId)
            ->whereNotIn('role', ['member', 'super_admin'])
            ->whereDoesntHave('memberProfile')
            ->where('status', 'ACTIVE')
            ->orderBy('name');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isGymOwner(): bool
    {
        return $this->role === 'gym_owner';
    }

    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    public function isTrainer(): bool
    {
        return $this->role === 'trainer' || $this->trainerProfile()->exists();
    }

    public function isManager(): bool
    {
        return in_array($this->role, ['gym_owner', 'gym_manager']);
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['gym_owner', 'gym_manager', 'receptionist', 'sales', 'trainer', 'accountant', 'expense_manager', 'staff'])
            || ($this->tenant_id && Role::where('tenant_id', $this->tenant_id)->where('name', $this->role)->exists());
    }

    public function canReviewStaffScheduleRequests(): bool
    {
        if ($this->isGymOwner()) return true;
        if ($this->isMember() || $this->isSuperAdmin()) return false;
        if ($this->role === 'trainer') return ($this->metadata['can_review_staff_schedule'] ?? false) === true;
        return !$this->isTrainer() && $this->hasPermission('staff.leave_review');
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        // Feature gate check: if the permission belongs to a feature not in tenant's SaaS plan, deny
        $featureMap = PermissionSeeder::getPermissionFeatureMap();
        $featureCode = $featureMap[$permission] ?? null;
        if ($featureCode !== null && ! $this->hasFeature($featureCode)) {
            return false;
        }

        if ($this->isGymOwner()) {
            return true;
        }

        if ($this->roles()->whereHas('permissions', function ($query) use ($permission) {
            $query->where('name', $permission);
        })->exists()) {
            return true;
        }

        if (! empty($this->role) && $this->tenant_id) {
            $roleObj = Role::where('tenant_id', $this->tenant_id)
                ->where('name', $this->role)
                ->first();

            if ($roleObj && $roleObj->permissions()->where('name', $permission)->exists()) {
                return true;
            }

            // If a newly added system permission is not yet attached, auto-sync once and re-check
            PermissionSeeder::ensureSynced();

            if ($roleObj && $roleObj->fresh()->permissions()->where('name', $permission)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        if ($this->isSuperAdmin() || $this->isGymOwner()) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function hasFeature(string $featureCode): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->tenant_id) {
            return false;
        }

        $tenant = $this->tenant ?? Tenant::find($this->tenant_id);

        return $tenant ? $tenant->hasFeature($featureCode) : false;
    }

    /**
     * @param  array<int, string>  $featureCodes
     */
    public function hasAnyFeature(array $featureCodes): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        foreach ($featureCodes as $code) {
            if ($this->hasFeature($code)) {
                return true;
            }
        }

        return false;
    }
}
