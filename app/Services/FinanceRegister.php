<?php

namespace App\Services;

use App\Models\{Expense,GymServiceBooking,InventoryLog,Member,MemberPayment,MemberPtPackage,Membership};
use Illuminate\Support\Facades\DB;

class FinanceRegister
{
    private function money($value): int
    {
        return (int) round((float) $value * 100);
    }

    /** Splits a "split" receipt into its recorded modes, only when the parts add up exactly. */
    private function splitParts(MemberPayment $payment, int $total): ?array
    {
        $one = '(CASH|UPI|CARD|POS|NETBANKING|CHEQUE|BANK_TRANSFER|ONLINE) [^\d|]*?([\d,]+\.\d{2})';
        if (strtolower((string) $payment->payment_method) !== 'split'
            || !preg_match('/Split Payment: '.$one.'(?: \(Ref: [^|]*?\))? \+ '.$one.'/u', (string) $payment->notes, $m)) {
            return null;
        }
        $parts = [];
        foreach ([[$m[1],$m[2]],[$m[3],$m[4]]] as [$mode,$amount]) {
            $value = $this->money(str_replace(',','',$amount));
            if ($value) $parts[$mode] = ($parts[$mode] ?? 0) + $value;
        }

        return array_sum($parts) === $total ? $parts : null;
    }

    public function build(int $tenant, ?int $branch, string $from, string $to): array
    {
        $range = fn ($date) => $date && $date >= $from && $date <= $to;
        $day = fn ($date) => substr((string)$date,0,10);
        $scope = fn ($query) => $query->where('tenant_id',$tenant)
            ->when($branch, fn ($q) => $q->where('branch_id',$branch));
        $members = Member::withTrashed()->where('tenant_id',$tenant)->get(['id','member_code','first_name','last_name','deleted_at']);
        $deleted = $members->whereNotNull('deleted_at')->mapWithKeys(fn ($m) => [$m->id => $day($m->deleted_at)]);
        $names = $members
            ->mapWithKeys(fn ($m) => [$m->id => trim($m->member_code.' · '.$m->first_name.' '.$m->last_name)]);
        $users = DB::table('users')->where('tenant_id',$tenant)->pluck('name','id');
        $branches = DB::table('branches')->where('tenant_id',$tenant)->pluck('name','id');
        $sales = $collections = $expenses = $refunds = $dues = $adjustments = $review = $modes = [];
        $payments = $receiptNames = [];
        $gross = $discount = $billed = $received = $returned = $spent = $opening = $closing = $tax = 0;
        $cash = function ($date,$ref,$party,$type,$mode,$amount,$trace,$staff,$location,$id = null,$parts = null)
            use (&$collections,&$received,&$modes,$branches) {
            $received += $amount;
            foreach ($parts ?: [$mode => $amount] as $method => $part) {
                $modes[$method][0] = ($modes[$method][0] ?? 0) + $part;
            }
            $collections[] = [$date,$ref,$party,$type,$mode,$amount/100,$trace,$staff,$branches[$location] ?? '—',$id];
        };
        $refund = function ($date,$ref,$party,$mode,$amount,$trace,$reason,$staff,$location)
            use (&$refunds,&$returned,&$modes,$branches) {
            $returned += $amount;
            $mode = $mode === 'BANK' ? 'BANK_TRANSFER' : $mode;
            $modes[$mode][1] = ($modes[$mode][1] ?? 0) + $amount;
            $refunds[] = [$date,$ref,$party,$mode,$amount/100,$trace,$reason,$staff,$branches[$location] ?? '—'];
        };
        $financial = app(FinancialCalculationService::class);
        $supplements = $financial->supplements($tenant, $branch);
        $supplementReceipts = array_flip($supplements['receipts']);
        foreach ($scope(MemberPayment::query())->where('payment_date','<=',$to)->lazyById() as $p) {
            $date = $day($p->payment_date);
            $name = $names[$p->member_id] ?? 'Member #'.$p->member_id;
            $ref = $p->invoice_number ?: 'Receipt #'.$p->id;
            $receiptNames[$p->id] = [$ref,$name];
            $value = $this->money($p->amount);
            if (preg_match(MemberPayment::VOID_PATTERN,$p->notes ?? '',$match)) {
                if ($range($date)) $adjustments[] = [$date,$ref,$name,$match[1].' · original receipt date',$value/100];
                continue;
            }
            if (isset($supplementReceipts[$p->id])) {
                if ($range($date)) {
                    $gross += $value;
                    $billed += $value;
                    $sales[] = [$date,$ref,$name,'POS',$value/100,0,0,0,$value/100,$branches[$p->branch_id] ?? '—'];
                    $cash($date,$ref,$name,'POS',strtoupper($p->payment_method ?: 'Unknown'),$value,
                        $p->transaction_reference,$users[$p->received_by_user_id] ?? '—',$p->branch_id,$p->id);
                }
                continue;
            }
            $pt = $p->member_pt_package_id || preg_match('/PT Package|Personal Training/i',$p->notes ?? '');
            $type = $pt ? 'PT' : 'Membership';
            $id = $pt ? ($p->member_pt_package_id ?: $financial->resolvePtPackage($p)?->id) : $p->membership_id;
            if ($id) {
                $key = $type.' #'.$id;
                $payments[$key][$date < $from ? 0 : 1] = ($payments[$key][$date < $from ? 0 : 1] ?? 0) + $value;
            } elseif ($range($date)) {
                $review[] = [$ref,'Receipt has no unique package link',$value/100];
            }
            if ($range($date)) $cash($date,$ref,$name,$type,strtoupper($p->payment_method ?: 'Unknown'),$value,
                $p->transaction_reference,$users[$p->received_by_user_id] ?? '—',$p->branch_id,$p->id,$this->splitParts($p,$value));
        }
        foreach ($scope(DB::table('recorded_refunds'))->whereBetween('refunded_on',[$from,$to])->get() as $r) {
            [$ref,$name] = $receiptNames[$r->payment_id] ?? ['Receipt #'.$r->payment_id,'—'];
            $refund($r->refunded_on,$ref,$name,strtoupper($r->method),$r->amount_paise,$r->reference,$r->reason,
                $users[$r->recorded_by] ?? '—',$r->branch_id);
        }

        $converted = $carry = [];
        foreach ($scope(DB::table('member_package_conversions'))->get() as $c) {
            $type = $c->source_membership_id ? 'Membership #' : 'PT #';
            $source = $type.($c->source_membership_id ?: $c->source_pt_package_id);
            $target = $type.($c->target_membership_id ?: $c->target_pt_package_id);
            $date = $day($c->created_at);
            $converted[$source] = $date;
            $carry[$target] = $c->target_paid_cents - $c->paid_now_cents;
            if ($range($date)) $adjustments[] = [$date,$source,$names[$c->member_id] ?? '—',$c->direction.' → '.$target.' · credit applied',$carry[$target]/100];
        }
        $credits = DB::table('membership_payment_credits')->where('tenant_id',$tenant)
            ->selectRaw('target_membership_id, SUM(amount_cents) AS applied')->groupBy('target_membership_id')
            ->pluck('applied','target_membership_id');
        foreach (['Membership'=>Membership::class,'PT'=>MemberPtPackage::class] as $type=>$model) {
            foreach ($scope($model::withTrashed())->lazyById() as $m) {
                // A deleted member keeps their sales history but no longer owes anything.
                $gone = $deleted[$m->member_id] ?? null;
                if ($m->trashed() && !$gone) continue;
                $date = $day($m->created_at ?: $m->start_date);
                if (!$date || $date > $to) continue;
                $key = $type.' #'.$m->id;
                $name = $names[$m->member_id] ?? 'Member #'.$m->member_id;
                $cancelled = in_array($m->status,['CANCELLED','CANCELED','TRANSFERRED'],true);
                $cancelDate = $converted[$key] ?? ($cancelled ? $day($m->updated_at) : null);
                $fee = $this->money($m->final_amount ?? $m->price);
                $credit = $type === 'Membership' ? (int)($credits[$m->id] ?? 0) : 0;
                $off = $this->money($m->discount);
                $vat = $this->money($m->tax ?? 0);
                $before = $payments[$key][0] ?? 0;
                $paid = $before + ($payments[$key][1] ?? 0);
                $applied = ($carry[$key] ?? 0) + $credit;
                $open = $date < $from && (!$cancelDate || $cancelDate >= $from) && (!$gone || $gone >= $from) ? max(0,$fee-$before-$applied) : 0;
                $close = (!$cancelDate || $cancelDate > $to) && (!$gone || $gone > $to) ? max(0,$fee-$paid-$applied) : 0;
                if ($close || $open) {
                    $dues[] = [$name,$key,$date,$open/100,$fee/100,$paid/100,$applied/100,$close/100,$branches[$m->branch_id] ?? '—'];
                    $opening += $open;
                    $closing += $close;
                }
                if ($to >= now()->toDateString() && !$cancelled && !$gone && $paid + $applied !== $this->money($m->paid_amount)) {
                    $review[] = [$key,'Package paid less linked receipts and credits',($this->money($m->paid_amount)-$paid-$applied)/100];
                }
                if ($range($date)) {
                    $gross += $fee+$off-$vat;
                    $discount += $off;
                    $tax += $vat;
                    $billed += $fee-$credit;
                    $sales[] = [$date,$key,$name,$type,($fee+$off-$vat)/100,$off/100,$vat/100,$credit/100,($fee-$credit)/100,$branches[$m->branch_id] ?? '—'];
                    if ($off) $adjustments[] = [$date,$key,$name,'Discount',$off/100];
                }
                if ($range($cancelDate)) {
                    $billed -= $fee-$credit;
                    $adjustments[] = [$cancelDate,$key,$name,isset($converted[$key]) ? 'Conversion cancellation' : 'Cancellation · last edit date',-($fee-$credit)/100];
                }
            }
        }

        // These sources only record sale or paid value, not separate invoicing.
        $direct = function ($date,$ref,$type,$amount,$location,$mode = 'Unknown',$trace = '') use (
            &$gross,&$billed,&$sales,$branches,$cash
        ) {
            $gross += $amount;
            $billed += $amount;
            $sales[] = [$date,$ref,'—',$type,$amount/100,0,0,0,$amount/100,$branches[$location] ?? '—'];
            $cash($date,$ref,'—',$type,$mode,$amount,$trace,'—',$location);
        };
        $window = [$from.' 00:00:00',$to.' 23:59:59'];
        foreach ($scope(InventoryLog::query())->where('type','OUT')->where('is_sale',true)->whereBetween('created_at',$window)
            ->where(fn ($q) => $q->whereNull('reference_number')->orWhereNotIn('reference_number',$supplements['references']))->get() as $p) {
            $direct($day($p->created_at),'POS #'.$p->id,'POS',$this->money($p->quantity*$p->unit_price),$p->branch_id,'Unknown',$p->reference_number);
        }
        foreach ($supplements['walkins'] as $s) {
            if ($range($s['date'])) {
                $direct($s['date'],$s['reference'],'POS',$this->money($s['amount']),$s['branch'],$s['method'],$s['reference']);
            }
        }
        foreach ($supplements['refunds'] as $s) {
            if ($range($s['date'])) {
                $refund($s['date'],$s['reference'],'—',$s['method'],$this->money($s['amount']),$s['reference'],
                    'Supplement order cancelled','—',$s['branch']);
            }
        }
        foreach ($scope(GymServiceBooking::query())->whereIn('status',['active','completed'])
            ->whereBetween(DB::raw('COALESCE(paid_at,created_at)'),$window)->get() as $s) {
            $direct($day($s->paid_at ?: $s->created_at),'Service #'.$s->id,'Services',$this->money($s->amount_paid),$s->branch_id);
        }
        $fuel = $scope(DB::table('fuel_orders'))->whereNotNull('paid_at');
        foreach ((clone $fuel)->whereNotNull('gateway_payment_id')->whereIn('status',['paid','preparing','ready','collected','refunded'])
            ->whereBetween('paid_at',$window)->get() as $f) {
            $direct($day($f->paid_at),'Fuel #'.$f->id,'Fuel Bar',$f->amount_paise,$f->branch_id,'RAZORPAY',$f->gateway_payment_id);
        }
        foreach ($fuel->whereNotNull('refund_id')->whereBetween('refunded_at',$window)->get() as $f) {
            $refund($day($f->refunded_at),'Fuel #'.$f->id,'—','RAZORPAY',$f->amount_paise,$f->refund_id,'Fuel Bar refund','Gateway',$f->branch_id);
        }
        foreach ($scope(Expense::query())->with('category')->whereBetween('expense_date',[$from,$to])->orderBy('expense_date')->get() as $e) {
            $spent += $this->money($e->amount);
            $expenses[] = [$day($e->expense_date),'EXP #'.$e->id,$e->category?->name,$e->title,$e->payment_method,(float)$e->amount,$branches[$e->branch_id] ?? '—'];
        }
        $methods = [];
        foreach ($modes as $name=>$values) {
            $in = $values[0] ?? 0;
            $out = $values[1] ?? 0;
            $methods[] = [$name,$in/100,$out/100,($in-$out)/100];
        }
        $summary = [
            ['Gross sales before recorded tax',$gross/100],['Discounts',$discount/100],['Recorded tax',$tax/100],
            ['Net billing incl. credits and cancellations',$billed/100],['Gross receipts',$received/100],
            ['Refunds',$returned/100],['Net collection',($received-$returned)/100],['Recorded expenses',$spent/100],
            ['Cash surplus',($received-$returned-$spent)/100],['Opening dues',$opening/100],['Closing dues',$closing/100],
        ];
        $sorted = fn ($rows) => collect($rows)->sortByDesc(fn ($row) => $row[0])->values()->all();
        $grouped = [];
        foreach ($sales as $row) {
            foreach (['Service'=>$row[3],'Branch'=>$row[9]] as $group=>$label) {
                $grouped[$group][$label]['billing'] = ($grouped[$group][$label]['billing'] ?? 0) + $this->money($row[8]);
            }
        }
        foreach ($collections as $row) {
            foreach (['Service'=>$row[3],'Branch'=>$row[8],'Collector'=>$row[7]] as $group=>$label) {
                $grouped[$group][$label]['receipts'] = ($grouped[$group][$label]['receipts'] ?? 0) + $this->money($row[5]);
            }
        }
        $breakdown = [];
        foreach ($grouped as $group=>$items) {
            foreach ($items as $label=>$values) {
                $breakdown[] = [$group,$label,$group === 'Collector' ? null : ($values['billing'] ?? 0)/100,($values['receipts'] ?? 0)/100];
            }
        }
        return [
            'Overview'=>[['Particulars','Amount'],$summary],
            'Sales'=>[['Date','Record','Member','Service','Gross','Discount','Tax','Credit','Billed','Branch'],$sorted($sales)],
            'Collections'=>[['Date','Receipt','Member','Service','Mode','Received','Reference','Collected by','Branch','Receipt ID'],$sorted($collections)],
            'Payment modes'=>[['Mode','Received','Refunds','Net'],$methods],
            'Outstanding'=>[['Member','Record','Billed on','Opening','Bill','Paid to date','Credits','Closing','Branch'],$dues],
            'Expenses'=>[['Date','Voucher','Category','Description','Mode','Amount','Branch'],$expenses],
            'Refunds'=>[['Date','Receipt','Member','Mode','Refund','Reference','Reason','Recorded by','Branch'],$sorted($refunds)],
            'Adjustments'=>[['Date','Record','Member','Event','Value'],$sorted($adjustments)],
            'Breakdown'=>[['Group','Name','Billed','Received'],$breakdown],
            'Review'=>[['Record','Reconciliation check','Difference'],$review],
        ];
    }

    public const NOTES = [
        'Breakdown groups overlap. Compare groups separately. Collector means staff receiving payment. Sales and breakdown exclude subsequent cancellation adjustments.',
        'Billing uses package creation or start date. Sales show original entries. Net billing includes cancellation adjustments.',
        'Historical dues are reconstructed from linked receipts and credits. Changed, deleted or unlinked records can affect earlier periods. Verify against originals.',
        'Refunds reduce cash on their actual date. They do not change the original bill, access or amount owed. Post any separate cancellation or credit independently.',
        'Member supplement sales use the receipt, walk-in sales use the paid order, other POS uses recorded sales. Fuel and services use paid value. Service date falls back to creation. Unknown modes require reconciliation.',
        'Tax is shown only where recorded. Cash surplus is net collection less recorded expenses. Review equipment and other capital purchases separately.',
    ];
}
