<?php
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\StaffScheduleRequestMail;
use App\Models\StaffScheduleRequest;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\TenantMailService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffScheduleRequestController extends Controller
{
    private function tenant(Request $request): Tenant
    {
        $tenant = TenantContext::getTenant();
        abort_unless($tenant && $request->user() && (int)$request->user()->tenant_id === (int)$tenant->id && strtoupper((string)$request->user()->status)==='ACTIVE',403);
        return $tenant;
    }

    private function trainer(Request $request): Tenant
    {
        $tenant=$this->tenant($request);
        abort_unless($request->user()->role==='trainer',403);
        return $tenant;
    }

    private function manager(Request $request): Tenant
    {
        $tenant=$this->tenant($request);
        $user=$request->user();
        abort_unless($user->canReviewStaffScheduleRequests(),403);
        return $tenant;
    }

    private function managementQuery(Request $request, Tenant $tenant)
    {
        $query=StaffScheduleRequest::where('tenant_id',$tenant->id)->where('user_id','!=',$request->user()->id);
        if (!$request->user()->isGymOwner()) {
            $branchIds=$request->user()->branches()->pluck('branches.id');
            $query->whereHas('user',fn($q)=>$q->where('tenant_id',$tenant->id)->whereHas('branches',fn($b)=>$b->whereIn('branches.id',$branchIds)));
        }
        return $query;
    }

    private function configuredShiftHours(Tenant $tenant, User $user): float
    {
        $trainer = Trainer::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        return (float) ($trainer?->shift_hours ?? $user->shift_hours ?? 0);
    }

    public function mine(Request $request)
    {
        $tenant=$this->trainer($request);
        $historyStatus = $request->validate(['history_status'=>'nullable|in:ALL,PENDING,APPROVED,REJECTED'])['history_status'] ?? 'ALL';
        $requests=StaffScheduleRequest::where('tenant_id',$tenant->id)->where('user_id',$request->user()->id)
            ->with(['reviewer'=>fn($q)=>$q->where('tenant_id',$tenant->id)])
            ->when($historyStatus!=='ALL',fn($q)=>$q->where('status',$historyStatus))
            ->orderByDesc('start_date')->orderByDesc('id')->paginate(15)->withQueryString();
        $historyGroups = $requests->getCollection()->groupBy(function ($item) {
            return $item->start_date ? $item->start_date->format('F Y') : 'Undated requests';
        });
        $shiftHours = $this->configuredShiftHours($tenant, $request->user());
        return response()->view('trainer.schedule-requests',compact('tenant','requests','shiftHours','historyStatus','historyGroups'))->header('Cache-Control','private, no-store');
    }

    public function store(Request $request)
    {
        $tenant=$this->trainer($request);
        $data=$request->validate([
            'type'=>'required|in:LEAVE,OFF_CHANGE',
            'start_date'=>'required|date_format:Y-m-d|after_or_equal:today',
            'end_date'=>'nullable|required_if:type,LEAVE|date_format:Y-m-d|after_or_equal:start_date',
            'replacement_date'=>'nullable|required_if:type,OFF_CHANGE|date_format:Y-m-d|after_or_equal:today|different:start_date',
            'leave_kind'=>'nullable|required_if:type,LEAVE|in:FULL_DAY,HALF_DAY',
            'reason'=>'required|string|max:1000',
        ]);
        $start=Carbon::parse($data['start_date']);
        $end=$data['type']==='LEAVE'?Carbon::parse($data['end_date']):$start->copy();
        if ($start->diffInDays($end)>30 || ($data['type']==='LEAVE' && $data['leave_kind']==='HALF_DAY' && !$start->isSameDay($end))) throw ValidationException::withMessages(['end_date'=>'Select a valid leave period of at most 31 days; half day must be one date.']);
        $replacement=$data['type']==='OFF_CHANGE'?Carbon::parse($data['replacement_date']):null;
        $item=DB::transaction(function() use($request,$tenant,$data,$start,$end,$replacement) {
            $user=User::where('tenant_id',$tenant->id)->lockForUpdate()->findOrFail($request->user()->id);
            if ($data['type'] === 'LEAVE' && $data['leave_kind'] === 'HALF_DAY' && $this->configuredShiftHours($tenant, $user) < 8) {
                throw ValidationException::withMessages(['leave_kind' => 'Half day leave requires a configured shift of at least 8 hours.']);
            }
            if ($replacement) {
                $meta=(array)$user->metadata;
                $days=array_map('intval',(array)($meta['weekly_off_days']??[]));
                if (($meta['weekly_off_mode']??'none')!=='fixed' || !in_array($start->dayOfWeek,$days,true) || in_array($replacement->dayOfWeek,$days,true) || !$start->isSameMonth($replacement)) throw ValidationException::withMessages(['replacement_date'=>'Select an existing fixed weekly off and a scheduled working day in the same month.']);
            }
            $ranges=[[$start->toDateString(),$end->toDateString()]];
            if ($replacement) $ranges[]=[$replacement->toDateString(),$replacement->toDateString()];
            foreach($ranges as [$from,$to]) {
                $conflict=StaffScheduleRequest::where('tenant_id',$tenant->id)->where('user_id',$user->id)->whereIn('status',['PENDING','APPROVED'])->where(fn($q)=>$q->where(fn($r)=>$r->whereDate('start_date','<=',$to)->whereDate('end_date','>=',$from))->orWhereBetween('replacement_date',[$from,$to]))->exists();
                if ($conflict) throw ValidationException::withMessages(['start_date'=>'A pending or approved request already overlaps these dates.']);
            }
            return StaffScheduleRequest::create(['tenant_id'=>$tenant->id,'user_id'=>$user->id,'type'=>$data['type'],'start_date'=>$start->toDateString(),'end_date'=>$end->toDateString(),'replacement_date'=>$replacement?->toDateString(),'leave_kind'=>$replacement?null:($data['leave_kind']==='FULL_DAY'?'UNPAID':'HALF_DAY'),'reason'=>$data['reason'],'status'=>'PENDING']);
        });
        $sent=$this->notifyGym($tenant,$item);
        return back()->with('success','Request submitted.')->with('warning',$sent?null:'Request saved, but email could not be queued. Check gym email settings.');
    }

    public function index(Request $request)
    {
        $tenant=$this->manager($request);
        $status=$request->validate(['status'=>'nullable|in:PENDING,APPROVED,REJECTED,ALL'])['status']??'PENDING';
        $requests=$this->managementQuery($request,$tenant)->with(['user','reviewer'])->when($status!=='ALL',fn($q)=>$q->where('status',$status))->latest()->paginate(25)->withQueryString();
        return response()->view('app.staff.schedule-requests',compact('tenant','requests','status'))->header('Cache-Control','private, no-store');
    }

    public function review(Request $request,int $id)
    {
        $tenant=$this->manager($request);
        $data=$request->validate(['status'=>'required|in:APPROVED,REJECTED','comment'=>'nullable|required_if:status,REJECTED|string|max:1000']);
        $item=DB::transaction(function() use($request,$tenant,$id,$data) {
            $item=$this->managementQuery($request,$tenant)->lockForUpdate()->findOrFail($id);
            abort_unless($item->status==='PENDING',409,'Request already reviewed.');
            abort_if((int)$item->user_id===(int)$request->user()->id,403);
            $item->update(['status'=>$data['status'],'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'review_comment'=>$data['comment']??null]);
            return $item;
        });
        $sent=$this->notifyGym($tenant,$item);
        return back()->with('success','Request '.strtolower($item->status).'.')->with('warning',$sent?null:'Decision saved, but email could not be queued.');
    }

    private function notifyGym(Tenant $tenant, StaffScheduleRequest $item): bool
    {
        if (!filter_var($tenant->email,FILTER_VALIDATE_EMAIL)) return false;
        try {
            return TenantMailService::send($tenant,$tenant->email,new StaffScheduleRequestMail([
                'id'=>$item->id,'gym'=>$tenant->name,'name'=>$item->user?->name??'Trainer','status'=>$item->status,
                'type'=>$item->type==='LEAVE'?'Leave ('.$item->leave_kind.')':'Weekly off change',
                'dates'=>$item->start_date->format('d M Y').' – '.($item->replacement_date??$item->end_date)->format('d M Y'),
                'reason'=>$item->reason,'reviewer'=>$item->reviewer?->name,'comment'=>$item->review_comment,
            ]));
        } catch (\Throwable $e) { report($e); return false; }
    }
}
