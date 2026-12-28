<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use BelongsToBranch, BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'enquired_at','crm_joined_on','crm_membership_id','referrer_id','last_contact_at','acquisition',
        'tenant_id',
        'branch_id',
        'membership_plan_id',
        'converted_member_id',
        'name',
        'phone',
        'alternate_phone',
        'email',
        'gender',
        'instagram_handle',
        'city',
        'member_count',
        'source',
        'status',
        'stage',
        'follow_up_date',
        'assigned_to_user_id',
        'notes',
        'remarks',
        'estimated_value',
        'next_action',
        'trial_date',
        'trial_time',
        'trial_status',
    ];

    protected $casts = [
        'enquired_at' => 'datetime', 'crm_joined_on' => 'date', 'last_contact_at' => 'datetime', 'acquisition' => 'array',
        'follow_up_date' => 'date',
        'trial_date' => 'date',
        'estimated_value' => 'decimal:2',
        'member_count' => 'integer',
    ];

    public static function digits(?string $phone): ?string
    {
        return preg_replace('/^91(?=\d{10}$)/', '', preg_replace('/\D/', '', $phone ?? '')) ?: null;
    }

    protected static function booted(): void
    {
        static::saving(function (Lead $lead) {
            $lead->crm_phone = self::digits($lead->phone);
            $lead->enquired_at ??= $lead->created_at ?? now();
        });
        static::saved(function (Lead $lead) {
            $changes = $lead->wasRecentlyCreated && !$lead->wasChanged() ? $lead->getAttributes() : $lead->getChanges();
            $data = array_intersect_key($changes, array_flip(['stage','remarks','notes','estimated_value','follow_up_date','assigned_to_user_id','source','trial_date','trial_status','next_action','converted_member_id','referrer_id','enquired_at']));
            if (isset($changes['acquisition'])) {
                $data += $lead->acquisition ?? [];
            }
            if ($data) {
                $lead->recordEvent(isset($changes['created_at']) ? 'Enquiry recorded' : 'Lead updated',
                    collect($data)->map(fn ($v,$k) => ucfirst(str_replace('_',' ',$k)).': '.($v ?? 'Cleared'))->implode(' · '));
            }
        });
    }

    public function recordEvent(string $kind, string $details): void
    {
        \Illuminate\Support\Facades\DB::table('crm_events')->insert([
            'tenant_id'=>$this->tenant_id, 'lead_id'=>$this->id, 'actor_id'=>auth()->id(),
            'kind'=>$kind, 'details'=>$details, 'occurred_at'=>now(),
        ]);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'referrer_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function membershipPlan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    public function convertedMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'converted_member_id');
    }

    public function trials()
    {
        return $this->hasMany(LeadTrial::class);
    }

    public function getEffectiveStageAttribute(): string
    {
        return $this->stage ?: ($this->status ?: 'NEW_LEAD');
    }

    public function getFormattedStageAttribute(): string
    {
        return match (strtoupper(str_replace(' ', '_', $this->effective_stage))) {
            'NEW_LEAD', 'NEW' => 'New Lead',
            'CONTACTED' => 'Contacted',
            'DEMO_BOOKED' => 'Demo Booked',
            'PROPOSAL_SENT' => 'Proposal Sent',
            'NEGOTIATION' => 'Negotiation',
            'TRIAL', 'TRIAL_SCHEDULED' => 'Trial',
            'PAID', 'CONVERTED' => $this->converted_member_id ? 'Joined' : 'Review required',
            'LOST' => 'Lost',
            default => ucwords(str_replace('_', ' ', strtolower($this->effective_stage))),
        };
    }
}
