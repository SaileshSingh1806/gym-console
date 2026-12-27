<?php

namespace App\Http\Controllers\Web;

use App\Models\{Branch,Member,MemberPayment};
use App\Services\{FinanceRegister,FinanceWorkbook,MembershipCreditService,TenantContext};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceRegisterController
{
    public function index(Request $request)
    {
        $tenant = TenantContext::getTenant() ?? $request->user()->tenant;
        abort_unless($tenant, 403);
        $data = $request->validate([
            'tab'=>'nullable|string|max:40', 'from'=>'nullable|date_format:Y-m-d', 'to'=>'nullable|date_format:Y-m-d',
            'receipt'=>'nullable|string|max:100','branch'=>['nullable','regex:/^(all|[1-9][0-9]*)$/'], 'format'=>'nullable|in:pdf,xlsx',
            'fy'=>'nullable|integer|min:2000|max:2100',
            'category'=>'nullable|in:all,Membership,PT,POS,Services,Fuel Bar',
            'method'=>'nullable|in:all,CASH,UPI,CARD,BANK_TRANSFER,CHEQUE,ONLINE,RAZORPAY',
        ]);
        $today = now($tenant->timezone ?: config('app.timezone'));
        $from = $data['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today->toDateString();
        if (isset($data['fy'])) {
            $from = $data['fy'].'-04-01';
            $to = ($data['fy'] + 1).'-03-31';
        }
        if ($from > $to) throw ValidationException::withMessages(['from'=>'Start must precede the end date.']);
        $branches = Branch::where('tenant_id',$tenant->id)->get();
        // Defaults to the active branch; "all" gives the consolidated register.
        $active = TenantContext::getBranch();
        $selected = $data['branch'] ?? $active?->id;
        $branch = $selected === null || $selected === 'all' ? null : (int) $selected;
        abort_if($branch && !$branches->contains('id',$branch),404);
        TenantContext::setBranch($branches->firstWhere('id',$branch));
        $category = $data['category'] ?? 'all';
        $method = $data['method'] ?? 'all';
        $sheets = app(FinanceRegister::class)->build($tenant->id, $branch, $from, $to, [
            'category' => $category,
            'method' => $method,
        ]);
        $label = $branches->firstWhere('id',$branch)?->name ?? 'All branches';
        $format = $data['format'] ?? 'screen';
        if ($format === 'xlsx') {
            TenantContext::setBranch($active);
            if (!class_exists(\ZipArchive::class)) {
                return back()->withErrors(['export'=>'Enable PHP ZipArchive for Excel exports. Print / PDF is available.']);
            }
            return app(FinanceWorkbook::class)->download($sheets, $tenant->name, $label, $from, $to);
        }
        $receipt = null;
        if (!empty($data['receipt']) && $request->user()->hasPermission('payments.refund')) {
            $receipt = MemberPayment::with('member')->where('tenant_id',$tenant->id)->collected()
                ->when($branch, fn ($q) => $q->where('branch_id',$branch))
                ->where('invoice_number',$data['receipt'])->first();
            if ($receipt) {
                $receipt->available = round($receipt->amount - DB::table('recorded_refunds')
                    ->where('tenant_id',$tenant->id)->where('payment_id',$receipt->id)->sum('amount_paise') / 100, 2);
            }
        }
        TenantContext::setBranch($active);
        return response()->view('app.finance.register', compact('receipt','tenant','branches','branch','label','from','to','sheets','format','today','category','method'))
            ->header('Cache-Control','private, no-store');
    }

    public function record(Request $request)
    {
        $tenant = TenantContext::getTenant() ?? $request->user()->tenant;
        abort_unless($tenant,403);
        $data = $request->validate([
            'payment_id'=>'required|integer','request_id'=>'required|uuid',
            'amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99',
            'refunded_on'=>'required|date_format:Y-m-d|before_or_equal:'.now($tenant->timezone ?: config('app.timezone'))->toDateString(),
            'method'=>'required|in:Cash,UPI,Card,Bank,Razorpay,Other',
            'reference'=>'required|string|max:100','reason'=>'required|string|max:500','confirmed'=>'accepted',
        ]);
        // The receipt may belong to any branch of this gym shown in the register.
        $active = TenantContext::getBranch();
        TenantContext::setBranch(null);
        DB::transaction(function () use ($tenant,$data,$request) {
            $receipt = MemberPayment::where('tenant_id',$tenant->id)->findOrFail($data['payment_id']);
            Member::where('tenant_id',$tenant->id)->lockForUpdate()->findOrFail($receipt->member_id);
            $p = MemberPayment::where('tenant_id',$tenant->id)->where('member_id',$receipt->member_id)
                ->collected()->lockForUpdate()->findOrFail($receipt->id);
            $rows = DB::table('recorded_refunds')->where('tenant_id',$tenant->id);
            if ((clone $rows)->where('request_id',$data['request_id'])->exists()) return;
            $amount = (int) round($data['amount'] * 100);
            $used = (int) (clone $rows)->where('payment_id',$p->id)->sum('amount_paise');
            if (!$p->payment_date || $p->payment_date->toDateString() > $data['refunded_on']
                || $used + $amount > round($p->amount * 100) || MembershipCreditService::protectedPayment($p)) {
                throw ValidationException::withMessages(['amount'=>'Check date, available receipt balance and linked credits.']);
            }
            $source = $p->member_pt_package_id ? 'source_pt_package_id' : 'source_membership_id';
            $packageId = $p->member_pt_package_id ?: $p->membership_id;
            if ($packageId && DB::table('member_package_conversions')->where('tenant_id',$tenant->id)
                ->where($source,$packageId)->exists()) {
                throw ValidationException::withMessages(['amount'=>'Receipt already transferred to another package. Review the conversion before recording a refund.']);
            }
            $inserted = DB::table('recorded_refunds')->insertOrIgnore([
                'tenant_id'=>$tenant->id,'branch_id'=>$p->branch_id,'payment_id'=>$p->id,
                'recorded_by'=>$request->user()->id,'amount_paise'=>$amount,'created_at'=>now(),'updated_at'=>now(),
            ] + array_intersect_key($data,array_flip(['method','refunded_on','reference','reason','request_id'])));
            if (!$inserted) throw ValidationException::withMessages(['reference'=>'Check for a duplicate refund reference.']);
        });
        TenantContext::setBranch($active);
        return redirect()->route('app.finance.register', [
            'branch'=>'all','from'=>$data['refunded_on'],'to'=>$data['refunded_on'],'tab'=>'Refunds',
        ])->with('finance_saved','Refund recorded. No money was transferred.');
    }
}
