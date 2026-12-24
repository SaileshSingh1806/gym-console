<?php

namespace App\Services;

use App\Models\{Tenant, Member, Membership, MemberPtPackage, PtSession};
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\{Subscription, WebPush};

class MemberPush
{
    public static function ready(): bool
    {
        return config('member_alerts.public') && config('member_alerts.private')
            && is_file(base_path('tools/member-push/vendor/autoload.php'));
    }

    // Only send to browser vendor endpoints. Do not follow redirects.
    public static function validEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['path'])
            || array_intersect(['user','pass','port','fragment'], array_keys($parts))
            || preg_match('/[\x00-\x20\\\\]/', $endpoint)) return false;
        return (bool) preg_match('/^(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|([a-z0-9-]+\.)?push\.apple\.com|([a-z0-9-]+\.)?notify\.windows\.com)$/D', $parts['host'] ?? '');
    }

    public function current(object $alert): bool
    {
        $tenant = $alert->tenant_id;
        if (in_array($alert->category, MemberAlerts::disabled($tenant,$alert->user_id),true)) return false;
        $member = Member::where('tenant_id',$tenant)->where('user_id',$alert->user_id)
            ->whereHas('user',fn ($q) => $q->where('tenant_id',$tenant)->where('role','member')->where('status','ACTIVE'))
            ->find($alert->member_id);
        if (!$member) return false;
        $key = explode(':',$alert->event_key);
        if ($key[0] === 'balance') {
            $model = $key[1] === 'pt' ? MemberPtPackage::class : Membership::class;
            return $model::where('tenant_id',$tenant)->where('member_id',$member->id)->whereKey($key[2])
                ->where('status','ACTIVE')->whereColumn('final_amount','>','paid_amount')->exists();
        }
        if ($key[0] === 'membership') {
            $plans = $member->memberships()->where('tenant_id',$tenant);
            return (clone $plans)->whereKey($key[1])->whereIn('status',['ACTIVE','EXPIRED'])->whereDate('end_date',$key[2])->exists()
                && !$plans->whereIn('status',['ACTIVE','UPCOMING','PENDING'])->whereDate('end_date','>',$key[2])->exists();
        }
        if ($key[0] === 'pt') {
            $pt = PtSession::where('tenant_id',$tenant)->where('member_id',$member->id)->where('status','SCHEDULED')->find($key[1]);
            if (!$pt || !$pt->start_time) return false;
            $zone = MemberAlerts::zone(Tenant::findOrFail($tenant));
            return \Carbon\CarbonImmutable::parse($pt->session_date->format('Y-m-d').' '.$pt->start_time,$zone)->timestamp == $key[2];
        }
        return true;
    }

    public function drain(): void
    {
        if (!self::ready()) return;
        require_once base_path('tools/member-push/vendor/autoload.php');
        $sender = new WebPush(['VAPID'=>[
            'subject'=>config('member_alerts.subject'), 'publicKey'=>config('member_alerts.public'),
            'privateKey'=>config('member_alerts.private'),
        ]], [], 6, ['allow_redirects'=>false]);
        $jobs = DB::table('member_push_jobs');
        (clone $jobs)->where('state','pending')->where('expires','<=',time())->update(['state'=>'expired']);
        $limit = microtime(true)+40;
        foreach ((clone $jobs)->where('state','pending')->where('due','<=',time())->orderBy('expires')->limit(100)->get() as $job) {
            if (microtime(true)>$limit) break;
            $row = DB::table('member_push_jobs')->where('id',$job->id);
            if (!(clone $row)->where('state','pending')->where('due','<=',time())->update(['due'=>time()+120,'attempts'=>$job->attempts+1])) continue;
            try {
                $alert = DB::table('member_alerts')->find($job->alert_id);
                $gym = $alert ? Tenant::find($alert->tenant_id) : null;
                $device = $alert ? MemberAlerts::scoped('member_devices',$alert->tenant_id,$alert->user_id)->find($job->device_id) : null;
                if (!$gym?->isSubscriptionActive() || !$device || !$this->current($alert) || $job->expires <= time()) {
                    $row->update(['state'=>'skipped']);
                    continue;
                }
                $data = decrypt($device->subscription);
                if (!self::validEndpoint($data['endpoint'])) {
                    $row->update(['state'=>'invalid']);
                    continue;
                }
                $campaign = $alert->broadcast_id ? DB::table('gym_broadcasts')->where('tenant_id',$gym->id)->find($alert->broadcast_id) : null;
                $payload = json_encode([
                    'title'=>$gym->name, 'body'=>$alert->title.($campaign ? ' · '.$alert->body : ''),
                    'icon'=>route('pwa.icon',[$gym->slug,'member',192,'any'],false),
                    'image'=>$campaign?->image ? '/storage/'.$campaign->image : null,
                    'url'=>route('member.alerts',['open'=>$alert->id],false),'tag'=>'gym-alert-'.$alert->id,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $result = $sender->sendOneNotification(Subscription::create($data),$payload,['TTL'=>min(3600,$job->expires-time())]);
                if ($result->isSubscriptionExpired()) {
                    DB::table('member_devices')->where('id',$device->id)->delete();
                    $row->update(['state'=>'invalid']);
                } elseif ($result->isSuccess()) {
                    $row->update(['state'=>'accepted']);
                } else {
                    $this->retry($row,$job);
                }
            } catch (\Throwable $e) {
                logger()->warning('Push delivery error',['job'=>$job->id,'type'=>get_class($e)]);
                $this->retry($row,$job);
            }
        }
    }

    private function retry($row,$job): void
    {
        $row->update(['state'=>$job->attempts>=2 ? 'failed' : 'pending','due'=>time()+60*($job->attempts+1)]);
    }
}
