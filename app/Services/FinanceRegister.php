<?php

namespace App\Services;

use App\Models\{Expense,ExpenseCategory,GymServiceBooking,InventoryLog,Member,MemberPayment,MemberPtPackage,Membership,StaffSalesTarget};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

    private function isCapexCategory(?ExpenseCategory $category): bool
    {
        if (!$category) {
            return false;
        }
        if (Schema::hasColumn('expense_categories', 'type') && strtolower((string) $category->type) === 'capex') {
            return true;
        }

        return (bool) preg_match('/^(Interior|Capital|Assets|Equipment Purchase)/i', (string) $category->name);
    }

    public function build(int $tenant, ?int $branch, string $from, string $to, array $filters = []): array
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
        $filterCategory = !empty($filters['category']) && $filters['category'] !== 'all' ? (string) $filters['category'] : null;
        $filterMethod = !empty($filters['method']) && $filters['method'] !== 'all' ? strtoupper((string) $filters['method']) : null;
        $sales = $collections = $expenses = $refunds = $dues = $adjustments = $review = $modes = [];
        $payments = $receiptNames = [];
        $gross = $discount = $billed = $received = $returned = $spent = $opex = $capex = $opening = $closing = $tax = 0;
        $ptCommissionCents = 0;
        $packageStats = [];
        $staffReceipts = [];
        $staffAdmissions = [];
        $newMembershipsCount = $renewalMembershipsCount = $upgradeDowngradeCount = $groupSalesCount = $groupSalesCents = 0;
        $seenMemberIds = [];
        $cash = function ($date,$ref,$party,$type,$mode,$amount,$trace,$staff,$location,$id = null,$parts = null,$staffId = null)
            use (&$collections,&$received,&$modes,&$staffReceipts,$branches,$filterCategory,$filterMethod) {
            if ($filterCategory && strcasecmp($type, $filterCategory) !== 0) {
                return;
            }
            $modeUpper = strtoupper((string) $mode);
            if ($filterMethod) {
                $matchesMethod = $modeUpper === $filterMethod || ($parts && isset($parts[$filterMethod]));
                if (!$matchesMethod) {
                    return;
                }
            }
            $received += $amount;
            if ($staffId) {
                $staffReceipts[$staffId] = ($staffReceipts[$staffId] ?? 0) + $amount;
            }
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
                $p->transaction_reference,$users[$p->received_by_user_id] ?? '—',$p->branch_id,$p->id,$this->splitParts($p,$value),$p->received_by_user_id);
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
        $membershipPlans = DB::table('membership_plans')->where('tenant_id', $tenant)->get(['id', 'name', 'plan_type'])->keyBy('id');
        $priorMembershipMembers = DB::table('memberships')->where('tenant_id', $tenant)
            ->whereNull('deleted_at')
            ->selectRaw('member_id, MIN(COALESCE(created_at, start_date)) as first_ms_at')
            ->groupBy('member_id')
            ->pluck('first_ms_at', 'member_id');
        $ageingRows = [];
        $ageingBuckets = ['0-30 days' => 0, '31-60 days' => 0, '61-90 days' => 0, '90+ days' => 0];
        $partialDuesTotal = $pendingDuesTotal = $overdueDuesTotal = 0;
        $toCarbon = Carbon::parse($to);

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
                    if ($close > 0) {
                        $ageDays = max(0, (int) Carbon::parse($date)->diffInDays($toCarbon));
                        $bucket = $ageDays <= 30 ? '0-30 days' : ($ageDays <= 60 ? '31-60 days' : ($ageDays <= 90 ? '61-90 days' : '90+ days'));
                        $ageingBuckets[$bucket] += $close;
                        $endDay = $day($m->end_date);
                        $isOverdue = $endDay && $endDay < $to;
                        $dueStatus = $isOverdue ? 'Overdue' : (($paid + $applied) > 0 ? 'Partial' : 'Pending');
                        if ($isOverdue) $overdueDuesTotal += $close;
                        elseif (($paid + $applied) > 0) $partialDuesTotal += $close;
                        else $pendingDuesTotal += $close;
                        $ageingRows[] = [$name, $key, $date, $ageDays, $bucket, $dueStatus, $fee/100, ($paid+$applied)/100, $close/100, $branches[$m->branch_id] ?? '—'];
                    }
                }
                if ($type === 'PT' && (float) ($m->trainer_commission_percent ?? 0) > 0 && ($payments[$key][1] ?? 0) > 0) {
                    $ptCommissionCents += (int) round(($payments[$key][1] * (float) $m->trainer_commission_percent) / 100);
                }
                if ($to >= now()->toDateString() && !$cancelled && !$gone && $paid + $applied !== $this->money($m->paid_amount)) {
                    $review[] = [$key,'Package paid less linked receipts and credits',($this->money($m->paid_amount)-$paid-$applied)/100];
                }
                if ($range($date)) {
                    if ($filterCategory && strcasecmp($type, $filterCategory) !== 0) {
                        continue;
                    }
                    $gross += $fee+$off-$vat;
                    $discount += $off;
                    $tax += $vat;
                    $billed += $fee-$credit;
                    $sales[] = [$date,$key,$name,$type,($fee+$off-$vat)/100,$off/100,$vat/100,$credit/100,($fee-$credit)/100,$branches[$m->branch_id] ?? '—'];
                    if ($off) $adjustments[] = [$date,$key,$name,'Discount',$off/100];

                    $pkgLabel = $type === 'Membership'
                        ? ($membershipPlans[$m->membership_plan_id]->name ?? 'Membership Plan')
                        : (trim((string) $m->package_name) ?: 'PT Package');
                    $pkgKey = $type.'|'.$pkgLabel;
                    $packageStats[$pkgKey] = [
                        'package' => $pkgLabel,
                        'category' => $type,
                        'count' => ($packageStats[$pkgKey]['count'] ?? 0) + 1,
                        'gross' => ($packageStats[$pkgKey]['gross'] ?? 0) + ($fee + $off - $vat),
                        'discount' => ($packageStats[$pkgKey]['discount'] ?? 0) + $off,
                        'billed' => ($packageStats[$pkgKey]['billed'] ?? 0) + ($fee - $credit),
                        'collected' => ($packageStats[$pkgKey]['collected'] ?? 0) + ($payments[$key][1] ?? 0),
                    ];
                    if ($type === 'Membership') {
                        $firstAt = $day($priorMembershipMembers[$m->member_id] ?? $date);
                        if ($firstAt && $firstAt < $from) {
                            $renewalMembershipsCount++;
                        } else {
                            $newMembershipsCount++;
                        }
                        $planType = strtolower((string) ($membershipPlans[$m->membership_plan_id]->plan_type ?? ''));
                        if (in_array($planType, ['couple', 'group'], true)) {
                            $groupSalesCount++;
                            $groupSalesCents += max(0, $fee - $credit);
                        }
                    }
                }
                if ($range($cancelDate)) {
                    $billed -= $fee-$credit;
                    if (isset($converted[$key])) {
                        $upgradeDowngradeCount++;
                    }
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
            $amtCents = $this->money($e->amount);
            $spent += $amtCents;
            $isCapex = $this->isCapexCategory($e->category);
            if ($isCapex) {
                $capex += $amtCents;
            } else {
                $opex += $amtCents;
            }
            $expenses[] = [$day($e->expense_date),'EXP #'.$e->id,$e->category?->name,$e->title,$e->payment_method,(float)$e->amount,$branches[$e->branch_id] ?? '—',$isCapex ? 'CapEx' : 'OpEx'];
        }
        $methods = [];
        foreach ($modes as $name=>$values) {
            $in = $values[0] ?? 0;
            $out = $values[1] ?? 0;
            $methods[] = [$name,$in/100,$out/100,($in-$out)/100];
        }
        $netCol = $received - $returned;
        $operatingProfit = $netCol - $opex;
        $cashSurplus = $netCol - $spent;
        $summary = [
            ['Gross sales before recorded tax',$gross/100],
            ['Discounts',$discount/100],
            ['Recorded tax',$tax/100],
            ['Net billing incl. credits and cancellations',$billed/100],
            ['Gross receipts',$received/100],
            ['Refunds',$returned/100],
            ['Net collection',$netCol/100],
            ['Operating expenses (OpEx)',$opex/100],
            ['Capital expenditure (CapEx)',$capex/100],
            ['Recorded expenses',$spent/100],
            ['Operating profit (EBITDA)',$operatingProfit/100],
            ['Cash surplus',$cashSurplus/100],
            ['Opening dues',$opening/100],
            ['Closing dues',$closing/100],
            ['Earned PT commissions',$ptCommissionCents/100],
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
        $packageSalesRows = collect($packageStats)
            ->sortByDesc('billed')
            ->map(fn ($p) => [$p['package'], $p['category'], $p['count'], $p['gross']/100, $p['discount']/100, $p['billed']/100, $p['collected']/100])
            ->values()
            ->all();

        // Staff Performance vs Targets
        $targets = StaffSalesTarget::where('tenant_id', $tenant)
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->get()
            ->keyBy('user_id');
        $staffAdmissions = $scope(MemberPayment::query())
            ->collected()
            ->whereBetween('payment_date', [$from, $to])
            ->whereNotNull('received_by_user_id')
            ->selectRaw('received_by_user_id, COUNT(DISTINCT member_id) as cnt')
            ->groupBy('received_by_user_id')
            ->pluck('cnt', 'received_by_user_id')
            ->all();

        $staffRows = [];
        $allStaffIds = collect(array_keys($staffReceipts))->merge($targets->keys())->unique();
        foreach ($allStaffIds as $sid) {
            $colAmt = ($staffReceipts[$sid] ?? 0) / 100;
            $targetObj = $targets->get($sid);
            $targetRev = (float) ($targetObj?->target_revenue ?? 0);
            $targetAdm = (int) ($targetObj?->target_admissions ?? 0);
            $admCount = (int) ($staffAdmissions[$sid] ?? 0);
            $ach = $targetRev > 0 ? round(($colAmt / $targetRev) * 100, 1) : ($colAmt > 0 ? 100.0 : 0.0);
            $staffRows[] = [$users[$sid] ?? 'Staff #'.$sid, $admCount, $targetAdm, $colAmt, $targetRev, $ach];
        }
        usort($staffRows, fn ($a, $b) => $b[3] <=> $a[3]);

        // Membership KPIs
        $activeMembersCnt = (int) $scope(Member::query())->where('status', 'ACTIVE')->count();
        $newRegistrationsCnt = (int) $scope(Member::query())->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->count();
        $expiredInPeriodCnt = (int) $scope(Membership::query())->whereBetween('end_date', [$from, $to])->where('status', '!=', 'CANCELLED')->count();
        $expiringNext30Cnt = (int) $scope(Membership::query())->where('status', 'ACTIVE')
            ->whereBetween('end_date', [$to, Carbon::parse($to)->addDays(30)->toDateString()])->count();
        $renewalRate = $expiredInPeriodCnt > 0 ? round(($renewalMembershipsCount / $expiredInPeriodCnt) * 100, 1) : ($renewalMembershipsCount > 0 ? 100.0 : 0.0);
        $churnBase = $activeMembersCnt + $expiredInPeriodCnt;
        $churnRate = $churnBase > 0 ? round(($expiredInPeriodCnt / $churnBase) * 100, 1) : 0.0;
        $retentionRate = round(max(0, 100 - $churnRate), 1);
        $msSalesCnt = collect($packageStats)->where('category', 'Membership')->sum('count');
        $msBilledTotal = collect($packageStats)->where('category', 'Membership')->sum('billed') / 100;
        $avgMsSaleVal = $msSalesCnt > 0 ? round($msBilledTotal / $msSalesCnt, 2) : 0.0;
        $revPerActive = $activeMembersCnt > 0 ? round(($netCol / 100) / $activeMembersCnt, 2) : 0.0;
        $membershipKpiRows = [
            ['Total Active Members', $activeMembersCnt, 'Currently active member profiles'],
            ['New Registrations (Period)', $newRegistrationsCnt, "Joined between {$from} and {$to}"],
            ['New Memberships Sold', $newMembershipsCount, 'First-time membership purchases in period'],
            ['Renewals', $renewalMembershipsCount, 'Repeat memberships by existing members'],
            ['Upgrades / Downgrades', $upgradeDowngradeCount, 'Package conversions recorded in period'],
            ['Expired in Period', $expiredInPeriodCnt, 'Memberships whose end date fell in range'],
            ['Upcoming Expirations (30d)', $expiringNext30Cnt, 'Active memberships ending within 30 days'],
            ['Retention Rate (%)', $retentionRate.'%', '100% − Churn Rate'],
            ['Renewal Rate (%)', $renewalRate.'%', 'Renewals / Expired in period'],
            ['Churn Rate (%)', $churnRate.'%', 'Expired / (Active + Expired)'],
            ['Group / Couple Sales', $groupSalesCount.' (₹'.number_format($groupSalesCents/100, 0).')', 'Couple & group plan sales in period'],
            ['Avg Membership Sale Value', $avgMsSaleVal, 'Average billed value per membership'],
            ['Revenue per Active Member', $revPerActive, 'Net collection / Total active members'],
        ];

        // 6-Month P&L Trend (ending on $to month)
        $monthlyRows = [];
        $endMonth = Carbon::parse($to)->startOfMonth();
        for ($i = 5; $i >= 0; $i--) {
            $mStart = $endMonth->copy()->subMonths($i)->startOfMonth()->toDateString();
            $mEnd   = $endMonth->copy()->subMonths($i)->endOfMonth()->toDateString();
            $mLabel = $endMonth->copy()->subMonths($i)->format('M Y');

            $mCollected = (float) $scope(MemberPayment::query())
                ->collected()
                ->whereBetween('payment_date', [$mStart, $mEnd])
                ->sum('amount');
            $mRefunded = (float) $scope(DB::table('recorded_refunds'))
                ->whereBetween('refunded_on', [$mStart, $mEnd])
                ->sum('amount_paise') / 100;
            $mNet = $mCollected - $mRefunded;

            $mOpex = $mCapex = 0.0;
            foreach ($scope(Expense::query())->with('category')->whereBetween('expense_date', [$mStart, $mEnd])->get() as $me) {
                if ($this->isCapexCategory($me->category)) {
                    $mCapex += (float) $me->amount;
                } else {
                    $mOpex += (float) $me->amount;
                }
            }
            $mOpProfit = $mNet - $mOpex;
            $mNetSurplus = $mNet - ($mOpex + $mCapex);
            $mMargin = $mNet > 0 ? round(($mOpProfit / $mNet) * 100, 1) : 0.0;
            $monthlyRows[] = [$mLabel, $mCollected, $mRefunded, $mNet, $mOpex, $mCapex, $mOpProfit, $mNetSurplus, $mMargin.'%'];
        }

        return [
            'Overview'=>[['Particulars','Amount'],$summary],
            'Sales'=>[['Date','Record','Member','Service','Gross','Discount','Tax','Credit','Billed','Branch'],$sorted($sales)],
            'Package Sales'=>[['Package','Category','Count','Gross','Discount','Net Billed','Collected'],$packageSalesRows],
            'Collections'=>[['Date','Receipt','Member','Service','Mode','Received','Reference','Collected by','Branch','Receipt ID'],$sorted($collections)],
            'Payment modes'=>[['Mode','Received','Refunds','Net'],$methods],
            'Outstanding'=>[['Member','Record','Billed on','Opening','Bill','Paid to date','Credits','Closing','Branch'],$dues],
            'Ageing'=>[['Member','Record','Billed on','Age (Days)','Bucket','Status','Bill','Paid','Due','Branch'],$ageingRows],
            'Expenses'=>[['Date','Voucher','Category','Description','Mode','Amount','Branch','Type'],$expenses],
            'Staff & Targets'=>[['Staff','Admissions','Target Admissions','Collected','Target Revenue','Achievement %'],$staffRows],
            'Membership KPIs'=>[['Metric','Value','Notes'],$membershipKpiRows],
            'Monthly P&L'=>[['Month','Collected','Refunds','Net Collection','OpEx','CapEx','Operating Profit','Net Surplus','Op Margin'],$monthlyRows],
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
