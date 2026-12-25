<?php

namespace App\Http\Controllers\Web;

use App\Models\Member;
use App\Services\{MemberAlerts as Alerts, MemberPush};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MemberAlertController
{
    private function linked(Request $request): Member
    {
        $user = $request->user();
        abort_unless($user->isMember() && $user->tenant_id,403);
        $members = Member::where('tenant_id',$user->tenant_id)->where('user_id',$user->id)->limit(2)->get();
        abort_unless($members->count() === 1,403);
        return $members->first();
    }

    private function messages(Member $m)
    {
        return Alerts::scoped('member_alerts',$m->tenant_id,$m->user_id)->where('member_id',$m->id);
    }

    public function index(Request $request)
    {
        $m = $this->linked($request);
        $query = $this->messages($m);
        $tenant = $request->user()->tenant;
        $selected = $request->integer('open') ? (clone $query)->find($request->integer('open')) : null;
        if ($selected && !$selected->broadcast_id) {
            (clone $query)->where('id',$selected->id)->whereNull('read_at')->update(['read_at'=>now()]);
            return redirect()->route('app.portal',['tab'=>$selected->tab,'alert_kind'=>$selected->category]);
        }
        if ($selected) {
            $query->where('id',$selected->id);
            (clone $query)->whereNull('read_at')->update(['read_at'=>now()]);
        } else {
            $query->where('inbox',true);
        }
        $unread = (clone $this->messages($m))->where('inbox',true)->whereNull('read_at')->count();
        if ($request->boolean('unread')) $query->whereNull('read_at');
        $items = $query->orderByDesc('id')->paginate(30)->withQueryString();
        $images = DB::table('gym_broadcasts')->where('tenant_id',$m->tenant_id)
            ->whereIn('id',$items->pluck('broadcast_id')->filter())->pluck('image','id');
        $disabled = Alerts::disabled($m->tenant_id,$m->user_id);
        $public = MemberPush::ready() ? config('member_alerts.public') : null;
        $zone = Alerts::zone($tenant);
        return response()->view('app.portal.alerts',compact('items','tenant','disabled','unread','selected','public','images','zone'))
            ->header('Cache-Control','private, no-store');
    }

    public function save(Request $request)
    {
        $m = $this->linked($request);
        $owner = ['tenant_id'=>$m->tenant_id,'user_id'=>$m->user_id];
        switch ($request->input('action')) {
            case 'read':
                $this->messages($m)->where('inbox',true)->whereNull('read_at')->update(['read_at'=>now()]);
                break;
            case 'preferences':
                $request->validate(['enabled'=>'sometimes|array','enabled.*'=>Rule::in(array_keys(Alerts::TYPES))]);
                $disabled = array_values(array_diff(array_keys(Alerts::TYPES),$request->input('enabled',[])));
                DB::table('member_alert_settings')->updateOrInsert($owner,['disabled'=>json_encode($disabled)]);
                break;
            case 'disable':
            case 'enable':
                $request->validate(['endpoint'=>'required|string|max:2048']);
                $hash = hash('sha256',$request->endpoint);
                if ($request->action === 'disable') {
                    DB::table('member_devices')->where($owner)->where('fingerprint',$hash)->delete();
                    return response()->noContent();
                }
                abort_unless(MemberPush::ready(),503);
                abort_unless(MemberPush::validEndpoint($request->endpoint),422);
                $request->validate(['keys.p256dh'=>['required','regex:/^B[A-Za-z0-9_-]{86}$/D'],
                    'keys.auth'=>['required','regex:/^[A-Za-z0-9_-]{22}$/D']]);
                $subscription = ['endpoint'=>$request->endpoint,'keys'=>[
                    'auth'=>$request->input('keys.auth'),'p256dh'=>$request->input('keys.p256dh')]];
                DB::table('member_devices')->upsert([$owner+['fingerprint'=>$hash,'subscription'=>encrypt($subscription),
                    'created_at'=>now(),'updated_at'=>now()]],['fingerprint'],['tenant_id','user_id','subscription','updated_at']);
                $request->session()->put('member_push_fingerprint',$hash);
                return response()->noContent();
            default: abort(422);
        }
        return redirect()->route('member.alerts')->with('saved','Notification settings updated.');
    }

    public function manage(Request $request)
    {
        $gym = $request->user()->tenant;
        $zone = Alerts::zone($gym);
        $branches = $gym->branches()->get();
        $members = Alerts::audience($gym)->orderBy('first_name')->get(['members.id','first_name','last_name','member_code','branch_id']);
        $mode = in_array($request->query('view'), ['History', 'Scheduled'], true) ? $request->query('view') : 'Compose';
        $history = DB::table('gym_broadcasts')->where('tenant_id',$gym->id)
            ->when($mode === 'Scheduled', fn ($q) => $q->where('state','scheduled')->whereNull('delivery_error')->where('due','>',time()))
            ->when($mode === 'History', fn ($q) => $q->where(fn ($q) => $q->where('state','!=','scheduled')->orWhereNotNull('delivery_error')->orWhere('due','<=',time())))
            ->latest('id')->paginate(20)->withQueryString();
        $historyIds = $history->pluck('id');
        $counts = DB::table('member_alerts')->where('tenant_id',$gym->id)->whereIn('broadcast_id',$historyIds)
            ->selectRaw('broadcast_id, count(*) as total, count(read_at) as opened')->groupBy('broadcast_id')->get()->keyBy('broadcast_id');
        $delivery = DB::table('member_push_jobs as j')->join('member_alerts as a','a.id','=','j.alert_id')
            ->where('a.tenant_id',$gym->id)->whereIn('a.broadcast_id',$historyIds)
            ->selectRaw('a.broadcast_id, j.state, count(*) as total')->groupBy('a.broadcast_id','j.state')->get()->groupBy('broadcast_id');
        return response()->view('app.alerts.manage',compact('mode','branches','members','history','counts','delivery','gym','zone'))
            ->header('Cache-Control','private, no-store');
    }

    public function publish(Request $request)
    {
        $gym = $request->user()->tenant;
        abort_unless($gym->isSubscriptionActive(), 403);
        $zone = Alerts::zone($gym);
        $data = $request->validate([
            'request_id'=>'required|uuid','title'=>'required|string|max:70','body'=>'required|string|max:240',
            'branch'=>'nullable|integer','category'=>['required',Rule::in(['announcement','offer'])],
            'audience'=>['required',Rule::in(array_keys(Alerts::GROUPS))],
            'selected'=>'required_if:audience,specific|array|max:200','selected.*'=>'integer|distinct',
            'inbox'=>'required_without:push|in:1','push'=>'required_without:inbox|in:1',
            'timing'=>'required|in:now,later','schedule'=>'required_if:timing,later|nullable|date_format:Y-m-d\TH:i',
            'image'=>'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);
        $branch = $data['branch'] ?? null;
        if ($branch) abort_unless($gym->branches()->whereKey($branch)->exists(),403);
        $ids = $data['audience'] === 'specific' ? $data['selected'] : [];
        $due = time();
        if ($data['timing'] === 'later') {
            $due = \Carbon\CarbonImmutable::parse($data['schedule'],$zone)->timestamp;
            if ($due <= time()) return back()->withErrors(['schedule'=>'Select a future time.'])->withInput();
        }
        $audience = Alerts::audience($gym,$branch,$data['audience'],$ids);
        if ($ids && (clone $audience)->count() !== count($ids)) abort(422,'Check the selected members and branch.');
        $audience->whereNotIn('members.user_id',DB::table('member_alert_settings')->where('tenant_id',$gym->id)
            ->whereJsonContains('disabled',$data['category'])->select('user_id'));
        if ($request->boolean('preview')) {
            return response()->json(['inbox'=>(clone $audience)->count(),'push'=>$audience->whereIn('members.user_id',
                DB::table('member_devices')->where('tenant_id',$gym->id)->select('user_id'))->count()]);
        }
        $request->validate(['confirmed'=>'accepted']);
        $pushUnavailable = $request->boolean('push') && !MemberPush::ready();
        if ($pushUnavailable && !$request->boolean('inbox')) return back()->withErrors(['push'=>'Push setup is pending.'])->withInput();
        $row = [
            'tenant_id'=>$gym->id,'author_id'=>$request->user()->id,'branch_id'=>$branch,
            'audience'=>$data['audience'],'selected'=>json_encode($ids),'category'=>$data['category'],
            'inbox'=>$request->boolean('inbox'),'push'=>$request->boolean('push') && !$pushUnavailable,'due'=>$due,
            'image'=>$request->file('image')?->store('gym-announcements','public'),
            'title'=>$data['title'],'body'=>$data['body'],'request_id'=>$data['request_id'],
            'created_at'=>now(),'updated_at'=>now(),
        ];
        $inserted = DB::table('gym_broadcasts')->insertOrIgnore($row);
        $id = DB::table('gym_broadcasts')->where('tenant_id', $gym->id)
            ->where('request_id', $data['request_id'])->value('id');
        if (!$id) return back()->withErrors(['delivery'=>'Could not save this announcement.']);
        if (!$inserted) return redirect()->route('gym.alerts', ['view'=>'History'])->with('saved','Already submitted.');
        $notice = $pushUnavailable ? ' Push unavailable. In-app only.' : '';
        if ($data['timing'] === 'later') {
            return redirect()->route('gym.alerts', ['view'=>'Scheduled'])->with('saved','Announcement scheduled.'.$notice);
        }
        return $this->deliverNow($gym, $id, $notice);
    }

    public function retry(Request $request, int $id)
    {
        $gym = $request->user()->tenant;
        abort_unless($gym->isSubscriptionActive(), 403);
        abort_unless(DB::table('gym_broadcasts')->where('tenant_id', $gym->id)->where('id', $id)
            ->where('state', 'scheduled')->where('due', '<=', time())->exists(), 404);
        return $this->deliverNow($gym, $id);
    }

    private function deliverNow($gym, int $id, string $notice = '')
    {
        $result = app(Alerts::class)->deliver($gym, $id, true);
        $message = match ($result) {
            'failed' => 'Delivery stopped. Check History and retry.',
            'pending' => 'Partially processed. Continue here or wait for the scheduler.',
            'processed' => 'Processing complete. Check recipient and push counts below.',
            default => 'No pending delivery.',
        };
        return redirect()->route('gym.alerts', ['view'=>'History'])->with('saved', $message.$notice);
    }
}
