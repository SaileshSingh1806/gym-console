<?php

namespace App\Services;

use App\Models\{Member, Membership, MemberPtPackage, PtSession, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MemberAlerts
{
    public const TYPES = [
        'membership'=>'Membership reminders', 'payment'=>'Payment reminders',
        'pt'=>'PT sessions', 'workout'=>'Workout plans', 'diet'=>'Diet plans',
        'measurement'=>'Measurements', 'announcement'=>'Gym announcements', 'offer'=>'Offers',
    ];
    public const GROUPS = [
        'all'=>'All portal members', 'active'=>'Active members', 'expired'=>'Expired members',
        'dues'=>'Outstanding dues', 'pt'=>'PT members', 'specific'=>'Selected members',
    ];

    public static function zone(Tenant $tenant): string
    {
        return in_array($tenant->timezone, timezone_identifiers_list(), true) ? $tenant->timezone : config('app.timezone');
    }

    public static function scoped(string $table, $tenant, $user)
    {
        return DB::table($table)->where('tenant_id', $tenant)->where('user_id', $user);
    }

    public static function disabled($tenant, $user): array
    {
        return json_decode(self::scoped('member_alert_settings', $tenant, $user)->value('disabled') ?? '[]', true);
    }

    public static function audience(Tenant $tenant, $branch = null, string $group = 'all', array $ids = [])
    {
        $date = now(self::zone($tenant))->toDateString();
        $query = Member::where('members.tenant_id',$tenant->id)->whereNotNull('user_id')
            // An active login alone does not mean the gym granted portal access.
            ->where('members.metadata->portal_access_enabled', true)
            ->where('members.status', '!=', 'SUSPENDED')
            ->whereHas('user', fn ($q) => $q->where('tenant_id',$tenant->id)->where('role','member')->where('status','ACTIVE'))
            ->when($branch, fn ($q) => $q->where('members.branch_id',$branch));
        $current = fn ($q) => $q->where('tenant_id',$tenant->id)->where('status','ACTIVE')
            ->whereDate('start_date','<=',$date)->whereDate('end_date','>=',$date);
        $unpaid = fn ($q) => $q->where('tenant_id',$tenant->id)->where('status','ACTIVE')->whereColumn('final_amount','>','paid_amount');
        return match ($group) {
            'active' => $query->where('status','ACTIVE')->whereHas('memberships',$current),
            'expired' => $query->whereDoesntHave('memberships',$current)->whereHas('memberships',fn ($q) => $q->where('tenant_id',$tenant->id)->whereDate('end_date','<',$date)),
            'dues' => $query->where(fn ($q) => $q->whereHas('memberships',$unpaid)->orWhereHas('memberPtPackages',$unpaid)),
            'pt' => $query->whereHas('memberPtPackages',$current),
            'specific' => $query->whereIn('members.id',$ids),
            'all' => $query,
            default => $query->whereRaw('1=0'),
        };
    }

    public static function notify(Member $m, string $type, string $key, string $title, string $body, string $tab,
        ?object $campaign = null, ?int $expires = null): void
    {
        if (!$m->user_id || in_array($type, self::disabled($m->tenant_id,$m->user_id), true)) return;
        DB::transaction(function () use ($m,$type,$key,$title,$body,$tab,$campaign,$expires) {
            $identity = ['tenant_id'=>$m->tenant_id,'member_id'=>$m->id,'event_key'=>$key];
            if (!DB::table('member_alerts')->insertOrIgnore($identity + [
                'user_id'=>$m->user_id,'broadcast_id'=>$campaign?->id,'category'=>$type,
                'title'=>$title,'body'=>$body,'tab'=>$tab,'inbox'=>$campaign?->inbox ?? true,
                'created_at'=>now(),'updated_at'=>now(),
            ])) return;
            if ($campaign && !$campaign->push) return;
            $id = DB::table('member_alerts')->where($identity)->value('id');
            foreach (self::scoped('member_devices',$m->tenant_id,$m->user_id)->pluck('id') as $device) {
                DB::table('member_push_jobs')->insert(['device_id'=>$device,'alert_id'=>$id,
                    'due'=>time(),'expires'=>$expires ?? time()+86400]);
            }
        });
    }

    public static function assigned($plan, string $type): void
    {
        if (!$plan->member_id || $plan->is_template || !$plan->tenant_id) return;
        $member = Member::where('tenant_id',$plan->tenant_id)->find($plan->member_id);
        if (!$member) return;
        self::notify($member,$type,$type.':'.$plan->id,'New '.$type.' plan',
            'Your trainer has assigned a new '.$type.' plan.', $type === 'diet' ? 'diets' : 'workouts');
    }

    public function reminders(Tenant $tenant): void
    {
        $now = CarbonImmutable::now(self::zone($tenant));
        $until = $now->addMinutes(30);
        PtSession::where('tenant_id',$tenant->id)->where('status','SCHEDULED')
            ->whereDate('session_date','>=',$now->toDateString())->whereDate('session_date','<=',$until->toDateString())
            ->whereNotNull('start_time')->with('member')->chunkById(100,function ($appointments) use ($now,$until,$tenant) {
                foreach ($appointments as $pt) {
                    $m = $pt->member;
                    if (!$m || $m->tenant_id != $tenant->id || $m->branch_id != $pt->branch_id) continue;
                    $start = CarbonImmutable::parse($pt->session_date->format('Y-m-d').' '.$pt->start_time,$now->timezone);
                    if ($start <= $now || $start > $until) continue;
                    self::notify($m,'pt','pt:'.$pt->id.':'.$start->timestamp,'Upcoming PT session',
                        'Your session starts at '.$start->format('g:i A').'.','pt',null,$start->timestamp);
                }
            });
        if ($now->hour < 9 || $now->hour >= 20) return;
        $day = $now->toDateString();
        $run = 'daily:'.$tenant->id.':'.$day;
        if (cache()->has($run)) return;
        $dates = array_map(fn ($days) => $now->addDays($days)->toDateString(), [-1,1,3,7]);
        Membership::where('tenant_id',$tenant->id)->whereIn('status',['ACTIVE','EXPIRED'])
            ->where(function ($q) use ($dates) {
                foreach ($dates as $date) $q->orWhereDate('end_date',$date);
            })->with('member')->chunkById(100,function ($plans) use ($tenant,$now,$day) {
                foreach ($plans as $plan) {
                    $m = $plan->member;
                    if (!$m || !$m->user_id || $m->tenant_id != $tenant->id || $m->branch_id != $plan->branch_id) continue;
                    if ($m->memberships()->where('tenant_id',$tenant->id)->whereIn('status',['ACTIVE','UPCOMING','PENDING'])
                        ->whereDate('end_date','>',$plan->end_date->toDateString())->exists()) continue;
                    $end = $plan->end_date->toDateString();
                    $days = (int) $now->startOfDay()->diffInDays(CarbonImmutable::parse($end,$now->timezone));
                    if ($days > 0 && $plan->status !== 'ACTIVE') continue;
                    $title = $end < $day ? 'Membership expired' : 'Membership expires in '.$days.' '.($days === 1 ? 'day' : 'days');
                    self::notify($m,'membership',"membership:$plan->id:$end:$days",$title,'Contact your gym to renew.','memberships');
                }
            });
        foreach ([Membership::class=>'memberships',MemberPtPackage::class=>'pt'] as $model=>$tab) {
            $model::where('tenant_id',$tenant->id)->where('status','ACTIVE')->whereDate('start_date','<=',$day)
                ->whereColumn('final_amount','>','paid_amount')->with('member')->chunkById(100,function ($plans) use ($tab,$tenant,$now,$day) {
                    foreach ($plans as $plan) {
                        $m = $plan->member;
                        if (!$m || !$m->user_id || $m->tenant_id != $tenant->id || $m->branch_id != $plan->branch_id) continue;
                        $prefix = "balance:$tab:$plan->id:";
                        if (self::scoped('member_alerts',$tenant->id,$m->user_id)->where('event_key','like',$prefix.'%')
                            ->where('created_at','>=',$now->startOfDay()->subDays(2)->setTimezone(config('app.timezone')))->exists()) continue;
                        self::notify($m,'payment',$prefix.$day,'Payment reminder',
                            $tab === 'pt' ? 'Contact your gym about your PT balance.' : 'View your outstanding membership balance.',$tab);
                    }
                });
        }
        cache()->put($run,true,86400);
    }

    public function broadcasts(Tenant $tenant): void
    {
        $ids = DB::table('gym_broadcasts')->where('tenant_id', $tenant->id)
            ->where('state', 'scheduled')->whereNull('delivery_error')->where('due', '<=', time())
            ->orderBy('due')->limit(10)->pluck('id');
        foreach ($ids as $id) {
            $this->deliver($tenant, $id, false);
        }
    }

    public function deliver(Tenant $tenant, int $id, bool $manual): string
    {
        $pending = DB::table('gym_broadcasts')->where('tenant_id', $tenant->id)
            ->where('id', $id)->where('state', 'scheduled')->where('due', '<=', time());
        if (!$manual) $pending->whereNull('delivery_error');

        // Serialize manual retries and scheduled runs. Commit progress one batch at a time.
        $deadline = microtime(true) + ($manual ? 6 : 0);
        do {
            $cursor = null;
            try {
                $result = DB::transaction(function () use ($tenant, $pending, &$cursor) {
                    $campaign = (clone $pending)->lockForUpdate()->first();
                    if (!$campaign) return 'unchanged';
                    $cursor = $campaign->cursor;
                    $rows = self::audience($tenant, $campaign->branch_id, $campaign->audience,
                        json_decode($campaign->selected, true, 512, JSON_THROW_ON_ERROR))
                        ->where('members.id', '>', $cursor)->orderBy('members.id')->limit(101)->get();
                    $batch = $rows->take(100);
                    foreach ($batch as $member) {
                        self::notify($member, $campaign->category, 'campaign:'.$campaign->id,
                            $campaign->title, $campaign->body, 'overview', $campaign);
                    }
                    $more = $rows->count() > 100;
                    (clone $pending)->update([
                        'cursor' => $batch->last()?->id ?? $cursor,
                        'state' => $more ? 'scheduled' : 'processed',
                        'delivery_error' => null, 'updated_at' => now(),
                    ]);
                    return $more ? 'pending' : 'processed';
                });
            } catch (\Throwable $error) {
                report($error);
                $reason = $error instanceof \Illuminate\Database\QueryException
                    ? 'Database error while saving notifications.'
                    : 'Could not process the recipient batch. Check the application log.';
                if ($cursor !== null) {
                    (clone $pending)->where('cursor', $cursor)->update([
                        'delivery_error' => $reason, 'updated_at' => now(),
                    ]);
                }
                return 'failed';
            }
        } while ($result === 'pending' && microtime(true) < $deadline);

        return $result;
    }
}
