<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Expense;
use App\Models\InventoryLog;
use App\Models\Lead;
use App\Models\Member;
use App\Models\MemberPayment;
use App\Models\MemberPtPackage;
use App\Models\Membership;
use App\Models\PlatformInvoice;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public function getSuperAdminMetrics(): array
    {
        $totalGyms = Tenant::count();
        $activeGyms = Tenant::where('status', 'ACTIVE')->count();
        $trialGyms = Tenant::where('status', 'TRIAL')->count();
        $suspendedGyms = Tenant::where('status', 'SUSPENDED')->count();
        $cancelledGyms = Tenant::where('status', 'CANCELLED')->count();

        // Calculate SaaS ARR & Invoiced Platform Revenue from active subscriptions of active tenants (deduplicated per tenant)
        $activeSubs = Subscription::with('plan')
            ->where('status', 'ACTIVE')
            ->whereIn('tenant_id', Tenant::where('status', 'ACTIVE')->pluck('id'))
            ->get()
            ->unique('tenant_id');

        $arr = 0.0;
        foreach ($activeSubs as $sub) {
            if ($sub->plan) {
                $arr += (float) ($sub->plan->price_yearly ?: ($sub->plan->price_monthly * 12));
            }
        }

        // Calculate Total Invoiced Platform Revenue from Platform Invoices
        $invoicedRevenue = (float) PlatformInvoice::where('status', 'PAID')->sum('total');
        $totalRevenue = $invoicedRevenue > 0 ? $invoicedRevenue : $arr;

        $newCustomersThisMonth = Tenant::where('created_at', '>=', now()->startOfMonth())->count();

        return [
            'total_gyms' => $totalGyms,
            'active_gyms' => $activeGyms,
            'trial_gyms' => $trialGyms,
            'suspended_gyms' => $suspendedGyms,
            'cancelled_gyms' => $cancelledGyms,
            'arr' => round($arr, 2),
            'mrr' => round($arr / 12, 2),
            'total_revenue' => round($totalRevenue, 2),
            'active_subscriptions_count' => $activeSubs->count(),
            'new_customers_this_month' => $newCustomersThisMonth,
        ];
    }

    public function getTenantDashboardMetrics(?Tenant $tenant = null, ?int $branchId = null): array
    {
        if (! $tenant) {
            $tenant = TenantContext::getTenant() ?? Tenant::first();
        }

        if (! $tenant) {
            return [
                'total_members' => 0,
                'active_members' => 0,
                'inactive_members' => 0,
                'expired_members' => 0,
                'today_revenue' => 0.0,
                'month_revenue' => 0.0,
                'today_expense' => 0.0,
                'month_expense' => 0.0,
                'net_profit' => 0.0,
                'trends' => ['labels' => [], 'revenue' => [], 'prev_revenue' => [], 'joins' => [], 'attendance' => []],
                'chart' => ['labels' => [], 'income' => [], 'expenses' => [], 'profit' => []],
                'expiring_members_list' => [],
                'birthday_members_list' => [],
                'churn_risk_members' => [],
                'leads_followup_list' => [],
                'due_members_list' => [],
                'recent_renewals_list' => [],
                'dormant_members_list' => [],
                'active_pt' => 0,
                'expired_pt' => 0,
                'exhausted_pt' => 0,
                'pt_financials' => [
                    'month_collected' => 0.0,
                    'month_billed' => 0.0,
                    'pending_dues' => 0.0,
                    'total_trainer_commission' => 0.0,
                    'total_gym_profit' => 0.0,
                    'gym_share_percent' => 60.0,
                    'trainer_share_percent' => 40.0,
                    'total_sessions_conducted' => 0,
                    'total_sessions_remaining' => 0,
                    'trainers' => [],
                    'active_packages_count' => 0,
                ],
            ];
        }

        $membersQuery = Member::query()->where('tenant_id', $tenant->id);
        $paymentsQuery = MemberPayment::query()->where('tenant_id', $tenant->id)->where(function ($q) {
            $q->whereNull('notes')->orWhere(function ($nq) {
                $nq->where('notes', 'not like', '%REVERSED%')
                   ->where('notes', 'not like', '%CANCELLED%')
                   ->where('notes', 'not like', '%TRANSFERRED%')
                    ->where('notes', 'not like', '%[REFUNDED]%');
            });
        });
        $expensesQuery = Expense::query()->where('tenant_id', $tenant->id);
        $membershipsQuery = Membership::query()->where('tenant_id', $tenant->id)->whereNotIn('status', ['CANCELLED', 'TRANSFERRED']);
        // Original demo bills remain historical; subtract applied credits from new billed totals only.
        $billedExpression = 'COALESCE(final_amount, price)';
        if (\Illuminate\Support\Facades\Schema::hasTable('membership_payment_credits')) {
            $billedExpression .= ' - COALESCE((SELECT SUM(mpc.amount_cents) FROM membership_payment_credits mpc WHERE mpc.target_membership_id = memberships.id AND mpc.tenant_id = memberships.tenant_id), 0) / 100.0';
        }
        $baseAttendanceQuery = Attendance::query()->where('tenant_id', $tenant->id);

        if ($branchId) {
            $membersQuery->where('branch_id', $branchId);
            $paymentsQuery->where('branch_id', $branchId);
            $expensesQuery->where('branch_id', $branchId);
            $membershipsQuery->where('branch_id', $branchId);
            $baseAttendanceQuery->where('branch_id', $branchId);
        }

        $attendanceQuery = (clone $baseAttendanceQuery)->where('date', now()->toDateString());

        $totalMembers = (clone $membersQuery)->count();
        $activeMembers = (clone $membersQuery)->where('status', 'ACTIVE')->count();
        $inactiveMembers = (clone $membersQuery)->where('status', 'INACTIVE')->count();
        $expiredMemberQuery = (clone $membersQuery)->where('status','EXPIRED')
            ->whereDoesntHave('memberships', fn ($q) => $q->where('status','ACTIVE')->where('start_date','<=',now()->toDateString())->where('end_date','>=',now()->toDateString()));
        $expiredMembers = (clone $expiredMemberQuery)->count();

        $todayRevenue = (float) (clone $paymentsQuery)->whereDate('payment_date', now()->toDateString())->sum('amount');
        $monthRevenue = (float) (clone $paymentsQuery)->whereBetween('payment_date', [now()->startOfMonth()->toDateString(), now()->toDateString()])->sum('amount');

        $todayExpense = (float) (clone $expensesQuery)->whereDate('expense_date', now()->toDateString())->sum('amount');
        $monthExpense = (float) (clone $expensesQuery)->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->toDateString()])->sum('amount');
        $netProfit = $monthRevenue - $monthExpense;

        // Cash collection breakdown: never add stock movements to receipt totals.
        $revenueBreakdown = [];
        $monthReceipts = (clone $paymentsQuery)->whereBetween('payment_date',[now()->startOfMonth()->toDateString(),now()->toDateString()]);
        $ptReceipts = (clone $monthReceipts)->where(fn($q)=>$q->where('notes','like','%PT Package%')->orWhere('notes','like','%Personal Training%'));
        $ptCollectedMtd = (float)$ptReceipts->sum('amount');
        $membershipCollectedMtd = (float)(clone $monthReceipts)->whereNotNull('membership_id')
            ->where(fn($q)=>$q->whereNull('notes')->orWhere(fn($n)=>$n->where('notes','not like','%PT Package%')->where('notes','not like','%Personal Training%')))->sum('amount');
        $otherCollectedMtd = round($monthRevenue - $membershipCollectedMtd - $ptCollectedMtd,2);
        $targetKey = (string)($branchId ?? 'all');
        $monthKey = now()->format('Y-m');
        $target = (float)($tenant->settings['dashboard_revenue_targets'][$targetKey][$monthKey] ?? 0);
        $revenueBreakdown = [
            'membership'=>round($membershipCollectedMtd,2),
            'pt'=>round($ptCollectedMtd,2),
            'other'=>$otherCollectedMtd,
            'total'=>round($monthRevenue,2),
            'target'=>max(0,$target),
            'month'=>$monthKey,
        ];


        // Last 6 months Income vs Expense trend
        $chartLabels = [];
        $chartIncome = [];
        $chartExpense = [];
        $chartProfit = [];

        for ($i = 5; $i >= 0; $i--) {
            $dt = now()->startOfMonth()->subMonths($i);
            $start = $dt->copy()->startOfMonth()->toDateString();
            $end = min($dt->copy()->endOfMonth()->toDateString(), now()->toDateString());

            $inc = (float) (clone $paymentsQuery)->whereBetween('payment_date', [$start, $end])->sum('amount');
            $exp = (float) (clone $expensesQuery)->whereBetween('expense_date', [$start, $end])->sum('amount');

            $chartLabels[] = $dt->format('M Y');
            $chartIncome[] = round($inc, 2);
            $chartExpense[] = round($exp, 2);
            $chartProfit[] = round($inc - $exp, 2);
        }

        $expiringIn7Days = (clone $membershipsQuery)
            ->where('status', 'ACTIVE')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

        // Churn risk: active members whose membership expires in <= 7 days and have not checked in for 7+ days (or expiring within 7 days)
        $churnRiskQuery = (clone $membershipsQuery)
            ->with(['member.activeMembership.plan', 'plan'])
            ->where('status', 'ACTIVE')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->whereHas('member', function ($q) {
                $q->whereDoesntHave('attendances', function ($attQ) {
                    $attQ->where('date', '>=', now()->subDays(7)->toDateString());
                });
            });

        $churnRisk = (clone $churnRiskQuery)->count();
        $churnRiskMembersList = (clone $churnRiskQuery)->orderBy('end_date', 'asc')->get();

        if ($churnRiskMembersList->isEmpty()) {
            $churnRiskFallback = (clone $membershipsQuery)
                ->with(['member.activeMembership.plan', 'plan'])
                ->where('status', 'ACTIVE')
                ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
                ->orderBy('end_date', 'asc');
            $churnRisk = (clone $churnRiskFallback)->count();
            $churnRiskMembersList = (clone $churnRiskFallback)->get();
        }

        $birthdaysToday = (clone $membersQuery)
            ->whereNotNull('dob')
            ->whereMonth('dob', now()->month)
            ->whereDay('dob', now()->day)
            ->count();

        $dormantMembers = (clone $membersQuery)
            ->where('status', 'ACTIVE')
            ->whereDoesntHave('attendances', function ($q) {
                $q->where('date', '>=', now()->subDays(14)->toDateString());
            })
            ->count();

        // Leads & CRM metrics
        $leadsQuery = Lead::query();
        if ($tenant && $tenant->id) {
            $leadsQuery->where('tenant_id', $tenant->id);
        }
        if ($branchId) {
            $leadsQuery->where('branch_id', $branchId);
        }
        $activeLeads = (clone $leadsQuery)
            ->whereNotIn('status', ['CONVERTED', 'LOST', 'converted', 'lost', 'PAID', 'paid'])
            ->whereNotIn('stage', ['CONVERTED', 'LOST', 'converted', 'lost', 'PAID', 'paid'])
            ->count();
        $todayEnquiries = (clone $leadsQuery)->whereDate('created_at', now()->toDateString())->count();
        $todayFollowups = (clone $leadsQuery)->whereDate('follow_up_date', now()->toDateString())->count();
        $overdueFollowups = (clone $leadsQuery)
            ->whereNotNull('follow_up_date')
            ->whereDate('follow_up_date', '<', now()->toDateString())
            ->whereNotIn('status', ['CONVERTED', 'LOST', 'converted', 'lost', 'PAID', 'paid'])
            ->whereNotIn('stage', ['CONVERTED', 'LOST', 'converted', 'lost', 'PAID', 'paid'])
            ->count();
        $upcomingTrials = (clone $leadsQuery)
            ->where(function ($q) {
                $q->whereIn('stage', ['TRIAL', 'trial', 'TRIAL_SCHEDULED', 'trial_scheduled'])
                    ->orWhereIn('status', ['TRIAL', 'trial', 'TRIAL_SCHEDULED', 'trial_scheduled'])
                    ->orWhere(function ($tq) {
                        $tq->whereNotNull('trial_date')
                            ->where('trial_date', '>=', now()->toDateString())
                            ->where('trial_status', '!=', 'completed')
                            ->where('trial_status', '!=', 'cancelled');
                    });
            })
            ->count();

        // PT (Personal Training) metrics
        $ptPackagesQuery = MemberPtPackage::query();
        if ($tenant && $tenant->id) {
            $ptPackagesQuery->where('tenant_id', $tenant->id);
        }
        if ($branchId) {
            $ptPackagesQuery->where('branch_id', $branchId);
        }

        $activePt = (clone $ptPackagesQuery)
            ->where('status', 'ACTIVE')
            ->where(function ($q) {
                $q->whereNull('end_date')
                    ->orWhere('end_date', '>=', now()->toDateString());
            })
            ->where(function ($q) {
                $q->whereNull('total_sessions')
                    ->orWhereRaw('used_sessions < total_sessions');
            })
            ->count();

        $expiredPt = (clone $ptPackagesQuery)
            ->where(function ($q) {
                $q->where('status', 'EXPIRED')
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'ACTIVE')
                            ->whereNotNull('end_date')
                            ->where('end_date', '<', now()->toDateString());
                    });
            })
            ->count();

        $exhaustedPt = (clone $ptPackagesQuery)
            ->where(function ($q) {
                $q->whereIn('status', ['COMPLETED', 'EXHAUSTED'])
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('total_sessions')
                            ->whereRaw('used_sessions >= total_sessions');
                    });
            })
            ->count();

        // Detail lists for interactive widgets and modals
        $expiringMembersList = (clone $membershipsQuery)
            ->with(['member', 'plan'])
            ->where('status', 'ACTIVE')
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->orderBy('end_date', 'asc')
            ->take(8)
            ->get();

        $recentlyExpiredList = (clone $membershipsQuery)
            ->with(['member','plan'])
            ->whereIn('member_id',(clone $expiredMemberQuery)->select('members.id'))
            ->where('end_date','<',now()->toDateString())
            ->orderByDesc('end_date')->orderByDesc('id')
            ->get()->unique('member_id')->take(8)->values();

        $birthdayMembersList = (clone $membersQuery)
            ->whereNotNull('dob')
            ->whereMonth('dob', now()->month)
            ->whereDay('dob', now()->day)
            ->take(8)
            ->get();

        $recentMembersList = (clone $membersQuery)
            ->with(['activeMembership.plan'])
            ->latest('created_at')
            ->take(6)
            ->get();

        $leadFollowupsList = (clone $leadsQuery)
            ->whereNotNull('follow_up_date')
            ->orderBy('follow_up_date', 'asc')
            ->take(6)
            ->get();

        // Due Members List with calculated remaining due balance
        $dueMembersList = (clone $membershipsQuery)
            ->with(['member', 'plan', 'payments'])
            ->where('status', 'ACTIVE')
            ->whereRaw('COALESCE(final_amount, price) > COALESCE(paid_amount, 0)')
            ->latest('created_at')
            ->take(8)
            ->get()
            ->map(function ($m) {
                $pkgPrice = (float) ($m->final_amount ?: $m->price);
                $paid = (float) ($m->paid_amount ?: $m->payments->sum('amount'));
                $m->due_amount = max(0, $pkgPrice - $paid);

                return $m;
            })
            ->filter(fn ($m) => $m->due_amount > 0)
            ->values();

        // Recent Renewals: memberships renewed this month for existing members
        $recentRenewalsList = (clone $membershipsQuery)
            ->with(['member', 'plan'])
            ->where('created_at', '>=', now()->startOfMonth())
            ->whereHas('member', function ($q) {
                $q->where('created_at', '<', now()->startOfMonth());
            })
            ->latest('created_at')
            ->take(8)
            ->get();

        // Dormant Members List (14+ days absent)
        $dormantMembersList = (clone $membersQuery)
            ->where('status', 'ACTIVE')
            ->whereDoesntHave('attendances', function ($q) {
                $q->where('date', '>=', now()->subDays(14)->toDateString());
            })
            ->with(['activeMembership.plan'])
            ->take(8)
            ->get();

        // Financial & Dues Calculations
        $monthStartStr = now()->startOfMonth()->toDateString();
        $sixMonthsStartStr = now()->subMonths(5)->startOfMonth()->toDateString();
        $todayStr = now()->toDateString();
        $sevenDaysAgoStr = now()->subDays(7)->toDateString();

        $allPaymentsSum = (float) (clone $paymentsQuery)->sum('amount');
        $monthBilledTotal = (float) (clone $membershipsQuery)
            ->where('status', '!=', 'CANCELLED')
            ->where(function ($q) use ($monthStartStr) {
                $q->where('created_at', '>=', $monthStartStr . ' 00:00:00')
                    ->orWhere('start_date', '>=', $monthStartStr);
            })
            ->sum(DB::raw($billedExpression));

        $activeMemberships = (clone $membershipsQuery)->with('payments')->where('status', 'ACTIVE')->get();
        $totalActivePackageValue = 0.0;
        $allDuesRemaining = 0.0;
        $dueMembersCount = 0;
        $monthDuesRemaining = 0.0;
        $monthDuesCount = 0;
        $todayDuesRemaining = 0.0;
        $todayDuesCount = 0;
        $defaultersDuesRemaining = 0.0;
        $defaultersCount = 0;

        foreach ($activeMemberships as $m) {
            $pkgPrice = (float) ($m->final_amount ?: $m->price);
            $paid = (float) ($m->paid_amount ?: $m->payments->sum('amount'));
            $due = max(0, $pkgPrice - $paid);

            $totalActivePackageValue += $pkgPrice;
            $allDuesRemaining += $due;

            if ($due > 0) {
                $dueMembersCount++;
                $startDateStr = $m->start_date ? $m->start_date->toDateString() : ($m->created_at?->toDateString() ?? $todayStr);
                $endDateStr = $m->end_date ? $m->end_date->toDateString() : null;

                if ($startDateStr >= $monthStartStr) {
                    $monthDuesRemaining += $due;
                    $monthDuesCount++;
                }
                if ($startDateStr === $todayStr || $endDateStr === $todayStr) {
                    $todayDuesRemaining += $due;
                    $todayDuesCount++;
                }
                if (($endDateStr && $endDateStr < $todayStr) || $startDateStr <= $sevenDaysAgoStr) {
                    $defaultersDuesRemaining += $due;
                    $defaultersCount++;
                }
            }
        }

        if ($monthBilledTotal <= 0) {
            $monthBilledTotal = $totalActivePackageValue;
        }
        $monthBilledTotal = max($monthBilledTotal, $monthRevenue + $allDuesRemaining);

        // Product / POS Sales (InventoryLog OUT)
        $posBaseQuery = InventoryLog::where('inventory_logs.tenant_id', $tenant->id)
            ->where('inventory_logs.type', 'OUT');
        if ($branchId) {
            $posBaseQuery->whereHas('item', fn ($q) => $q->where('branch_id', $branchId));
        }

        $basePtPackages = MemberPtPackage::where('tenant_id', $tenant->id)
            ->whereNotIn('status', ['CANCELLED']);
        if ($branchId) {
            $basePtPackages->where('branch_id', $branchId);
        }

        $ptDueRemaining = (float) (clone $basePtPackages)
            ->where('status', 'ACTIVE')
            ->whereRaw('COALESCE(final_amount, price) > COALESCE(paid_amount, 0)')
            ->sum(DB::raw('COALESCE(final_amount, price) - COALESCE(paid_amount, 0)'));
        $ptDueCount = (clone $basePtPackages)
            ->where('status', 'ACTIVE')
            ->whereRaw('COALESCE(final_amount, price) > COALESCE(paid_amount, 0)')
            ->count();

        $periodsDef = [
            'today' => ['start' => now()->toDateString(), 'end' => now()->toDateString(), 'label' => 'Today'],
            'yesterday' => ['start' => now()->subDay()->toDateString(), 'end' => now()->subDay()->toDateString(), 'label' => 'Yesterday'],
            'mtd' => ['start' => $monthStartStr, 'end' => $todayStr, 'label' => 'Month Till Date (MTD)'],
            'last_month' => ['start' => now()->subMonth()->startOfMonth()->toDateString(), 'end' => now()->subMonth()->endOfMonth()->toDateString(), 'label' => 'Last Month'],
            '30d' => ['start' => now()->subDays(30)->toDateString(), 'end' => null, 'label' => 'Last 30 Days'],
            '90d' => ['start' => now()->subDays(90)->toDateString(), 'end' => null, 'label' => 'Last 90 Days'],
            '6m' => ['start' => $sixMonthsStartStr, 'end' => null, 'label' => 'Last 6 Months'],
            'ytd' => ['start' => now()->startOfYear()->toDateString(), 'end' => null, 'label' => 'This Year (YTD)'],
            'all' => ['start' => null, 'end' => null, 'label' => 'All Time'],
        ];

        $financialPeriods = [];

        foreach ($periodsDef as $pKey => $pCfg) {
            $pStart = $pCfg['start'];
            $pEnd = $pCfg['end'];

            // Gym Memberships Billed
            $gymBilledQ = (clone $membershipsQuery);
            if ($pStart) {
                $gymBilledQ->where(function ($q) use ($pStart, $pEnd) {
                    $q->where(function ($sq) use ($pStart, $pEnd) {
                        $sq->where('created_at', '>=', $pStart . ' 00:00:00');
                        if ($pEnd) $sq->where('created_at', '<=', $pEnd . ' 23:59:59');
                    })->orWhere(function ($sq) use ($pStart, $pEnd) {
                        $sq->where('start_date', '>=', $pStart);
                        if ($pEnd) $sq->where('start_date', '<=', $pEnd);
                    });
                });
            }
            $gymBilled = (float) (clone $gymBilledQ)->sum(DB::raw($billedExpression));
            $gymBilledCount = (clone $gymBilledQ)->count();

            // PT Packages Billed
            $ptBilledQ = (clone $basePtPackages);
            if ($pStart) {
                $ptBilledQ->where(function ($q) use ($pStart, $pEnd) {
                    $q->where(function ($sq) use ($pStart, $pEnd) {
                        $sq->where('created_at', '>=', $pStart . ' 00:00:00');
                        if ($pEnd) $sq->where('created_at', '<=', $pEnd . ' 23:59:59');
                    })->orWhere(function ($sq) use ($pStart, $pEnd) {
                        $sq->where('start_date', '>=', $pStart);
                        if ($pEnd) $sq->where('start_date', '<=', $pEnd);
                    });
                });
            }
            $ptBilled = (float) (clone $ptBilledQ)->sum(DB::raw('COALESCE(final_amount, price)'));
            $ptBilledCount = (clone $ptBilledQ)->count();

            // Payments Collected
            $payQ = (clone $paymentsQuery);
            if ($pStart) {
                $payQ->where('payment_date', '>=', $pStart);
                if ($pEnd) $payQ->where('payment_date', '<=', $pEnd);
            }
            $totalCollected = (float) (clone $payQ)->sum('amount');
            $totalCollectedCount = (clone $payQ)->count();

            $ptPayQ = (clone $payQ)->where(function ($q) {
                $q->where('notes', 'like', '%PT Package%')
                  ->orWhere('notes', 'like', '%Personal Training%');
            });
            $ptCollected = (float) (clone $ptPayQ)->sum('amount');
            $ptCollectedCount = (clone $ptPayQ)->count();

            $gymCollected = max(0, $totalCollected - $ptCollected);
            $gymCollectedCount = max(0, $totalCollectedCount - $ptCollectedCount);

            // POS / Product Sales
            $posQ = (clone $posBaseQuery);
            if ($pStart) {
                $posQ->where('inventory_logs.created_at', '>=', $pStart . ' 00:00:00');
                if ($pEnd) $posQ->where('inventory_logs.created_at', '<=', $pEnd . ' 23:59:59');
            }
            $periodProductSales = (float) ($posQ->selectRaw('SUM(quantity * unit_price) as total')->value('total') ?? 0.0);

            // New Clients
            $newClientsQ = (clone $membersQuery);
            if ($pStart) {
                $newClientsQ->where('created_at', '>=', $pStart . ' 00:00:00');
                if ($pEnd) $newClientsQ->where('created_at', '<=', $pEnd . ' 23:59:59');
            }
            $periodNewClients = $newClientsQ->count();

            // Renewals
            $renewalsQ = (clone $membershipsQuery);
            if ($pStart) {
                $renewalsQ->where('created_at', '>=', $pStart . ' 00:00:00');
                if ($pEnd) $renewalsQ->where('created_at', '<=', $pEnd . ' 23:59:59');
                $renewalsQ->whereHas('member', function ($q) use ($pStart) {
                    $q->where('created_at', '<', $pStart . ' 00:00:00');
                });
            } else {
                $renewalsQ->whereRaw('0 = 1');
            }
            $periodRenewals = $renewalsQ->count();

            // Dues
            $periodGymPending = $allDuesRemaining;
            $periodGymPendingCount = $dueMembersCount;
            $periodPtPending = $ptDueRemaining;
            $periodPtPendingCount = $ptDueCount;

            $financialPeriods[$pKey] = [
                'label' => $pCfg['label'],
                // Backward-compatible top-level keys
                'total_billed' => $gymBilled + $ptBilled,
                'billed_count' => $gymBilledCount + $ptBilledCount,
                'product_sales' => $periodProductSales,
                'collected' => $totalCollected,
                'collected_count' => $totalCollectedCount,
                'pending_dues' => $periodGymPending + $periodPtPending,
                'pending_count' => $periodGymPendingCount + $periodPtPendingCount,
                'new_clients' => $periodNewClients,
                'renewals' => $periodRenewals,

                // Scopes for With PT / Gym Only / PT Only
                'all' => [
                    'total_billed' => $gymBilled + $ptBilled,
                    'billed_count' => $gymBilledCount + $ptBilledCount,
                    'product_sales' => $periodProductSales,
                    'collected' => $totalCollected,
                    'collected_count' => $totalCollectedCount,
                    'pending_dues' => $periodGymPending + $periodPtPending,
                    'pending_count' => $periodGymPendingCount + $periodPtPendingCount,
                    'new_clients' => $periodNewClients,
                    'renewals' => $periodRenewals,
                    'gym_billed' => $gymBilled,
                    'pt_billed' => $ptBilled,
                    'gym_collected' => $gymCollected,
                    'pt_collected' => $ptCollected,
                    'gym_pending' => $periodGymPending,
                    'pt_pending' => $periodPtPending,
                ],
                'gym' => [
                    'total_billed' => $gymBilled,
                    'billed_count' => $gymBilledCount,
                    'product_sales' => $periodProductSales,
                    'collected' => $gymCollected,
                    'collected_count' => $gymCollectedCount,
                    'pending_dues' => $periodGymPending,
                    'pending_count' => $periodGymPendingCount,
                    'new_clients' => $periodNewClients,
                    'renewals' => $periodRenewals,
                    'gym_billed' => $gymBilled,
                    'pt_billed' => 0,
                    'gym_collected' => $gymCollected,
                    'pt_collected' => 0,
                    'gym_pending' => $periodGymPending,
                    'pt_pending' => 0,
                ],
                'pt' => [
                    'total_billed' => $ptBilled,
                    'billed_count' => $ptBilledCount,
                    'product_sales' => 0,
                    'collected' => $ptCollected,
                    'collected_count' => $ptCollectedCount,
                    'pending_dues' => $periodPtPending,
                    'pending_count' => $periodPtPendingCount,
                    'new_clients' => $ptBilledCount,
                    'renewals' => 0,
                    'gym_billed' => 0,
                    'pt_billed' => $ptBilled,
                    'gym_collected' => 0,
                    'pt_collected' => $ptCollected,
                    'gym_pending' => 0,
                    'pt_pending' => $periodPtPending,
                ],
            ];
        }

        $productSalesMtd = $financialPeriods['mtd']['product_sales'] ?? 0.0;
        $productSales6m = $financialPeriods['6m']['product_sales'] ?? 0.0;
        $productSalesAll = $financialPeriods['all']['product_sales'] ?? 0.0;
        $newClientsCount = $financialPeriods['mtd']['new_clients'] ?? 0;
        $newClients6m = $financialPeriods['6m']['new_clients'] ?? 0;
        $renewalsCount = $financialPeriods['mtd']['renewals'] ?? 0;
        $renewals6m = $financialPeriods['6m']['renewals'] ?? 0;

        $todayAttendanceCount = (clone $attendanceQuery)->count();
        $currentlyInside = (clone $attendanceQuery)->whereNull('check_out')->count();

        // Real average session duration from recent checked-out records (1..360 mins)
        $recentCheckouts = (clone $baseAttendanceQuery)
            ->whereNotNull('check_in')
            ->whereNotNull('check_out')
            ->where('date', '>=', now()->subDays(30)->toDateString())
            ->latest('check_in')
            ->take(200)
            ->get(['check_in', 'check_out']);

        $validDurations = [];
        foreach ($recentCheckouts as $att) {
            if ($att->check_in && $att->check_out) {
                $mins = (int) $att->check_in->diffInMinutes($att->check_out, false);
                if ($mins >= 1 && $mins <= 360) {
                    $validDurations[] = $mins;
                }
            }
        }
        $avgAttendanceMinutes = ! empty($validDurations)
            ? (int) round(array_sum($validDurations) / count($validDurations))
            : null;

        $recentPayments = (clone $paymentsQuery)
            ->with(['member', 'receivedBy', 'membership.plan'])
            ->latest('payment_date')
            ->take(6)
            ->get();

        $recentAttendance = (clone $attendanceQuery)
            ->with(['member', 'device'])
            ->latest('check_in')
            ->take(6)
            ->get();

        // Multi-period trends for dashboard charts (30D / 90D / 6M / 1Y)
        $trendsByPeriod = [
            '30d' => $this->buildDashboardTrendSeries($paymentsQuery, $membersQuery, $membershipsQuery, $baseAttendanceQuery, $expiredMemberQuery, '30d'),
            '90d' => $this->buildDashboardTrendSeries($paymentsQuery, $membersQuery, $membershipsQuery, $baseAttendanceQuery, $expiredMemberQuery, '90d'),
            '6m' => $this->buildDashboardTrendSeries($paymentsQuery, $membersQuery, $membershipsQuery, $baseAttendanceQuery, $expiredMemberQuery, '6m'),
            '1y' => $this->buildDashboardTrendSeries($paymentsQuery, $membersQuery, $membershipsQuery, $baseAttendanceQuery, $expiredMemberQuery, '1y'),
        ];
        $defaultTrend = $trendsByPeriod['30d'];

        // ----------------------------------------------------
        // Monthly Personal Training (PT) Financial Overview
        // ----------------------------------------------------
        $selectedPtMonth = request('pt_month');
        if (is_string($selectedPtMonth) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $selectedPtMonth) && $selectedPtMonth <= now()->format('Y-m')) {
            $monthCarbon = \Carbon\Carbon::createFromFormat('Y-m', $selectedPtMonth)->startOfMonth();
            $monthStart = $monthCarbon->copy()->startOfMonth()->toDateString();
            $monthEnd = $monthCarbon->copy()->endOfMonth()->toDateString();
            $isCurrentMonth = $monthCarbon->isCurrentMonth();
        } else {
            $monthCarbon = now()->startOfMonth();
            $monthStart = $monthCarbon->copy()->startOfMonth()->toDateString();
            $monthEnd = $monthCarbon->copy()->endOfMonth()->toDateString();
            $isCurrentMonth = true;
        }

        $availableMonths = [];
        for ($i = 0; $i < 12; $i++) {
            $c = now()->startOfMonth()->subMonths($i);
            $key = $c->format('Y-m');
            $label = $i === 0 ? 'This Month (' . $c->format('M Y') . ')' : ($i === 1 ? 'Last Month (' . $c->format('M Y') . ')' : $c->format('M Y'));
            $availableMonths[$key] = $label;
        }

        // Receipt dates, not cumulative package balances, define monthly collections.
        $monthPtReceipts = (clone $paymentsQuery)
            ->whereBetween('payment_date', [$monthStart, $isCurrentMonth ? now()->toDateString() : $monthEnd])
            ->where(fn ($q) => $q->where('notes', 'like', '%PT Package%')
                ->orWhere('notes', 'like', '%Personal Training%'))
            ->get();
        $monthPtTotalCollected = round((float) $monthPtReceipts->sum('amount'), 2);

        $allPackages = (clone $ptPackagesQuery)->withTrashed()
            ->with(['trainer', 'ptPlan', 'member'])->get();
        $selectedMonthPackages = $allPackages->filter(function ($pkg) use ($monthStart, $monthEnd, $isCurrentMonth) {
            if ($pkg->trashed() || $pkg->status === 'CANCELLED') {
                return false;
            }
            $created = $pkg->created_at?->toDateString();
            $starts = $pkg->start_date?->toDateString();

            return ($created && $created >= $monthStart && $created <= $monthEnd)
                || ($starts && $starts >= $monthStart && $starts <= $monthEnd)
                || ($isCurrentMonth && $pkg->status === 'ACTIVE');
        });
        $monthPtTotalBilled = (float) $selectedMonthPackages->sum('final_amount');
        // Current outstanding is intentionally independent of the selected collection month.
        $monthPtPendingDues = $ptDueRemaining;
        $allocation = [];
        $unallocatedPtCollection = 0.0;
        $packagesByMember = $allPackages->groupBy('member_id');
        foreach ($monthPtReceipts as $receipt) {
            // Legacy receipts have no package foreign key. Match only an unambiguous
            // member/package name, never silently assign a receipt to the latest package.
            $label = trim(explode('|', $receipt->notes ?? '')[0]);
            $candidates = ($packagesByMember->get($receipt->member_id) ?? collect())
                ->filter(function ($pkg) use ($receipt, $label) {
                    if ((int) $pkg->branch_id !== (int) $receipt->branch_id) {
                        return false;
                    }
                    $name = trim($pkg->package_name);

                    return strcasecmp($label, 'PT Package: '.$name) === 0
                        || strcasecmp($label, 'Personal Training: '.$name) === 0
                        || strcasecmp($label, 'PT Package: '.$name.' ('.($pkg->trainer?->full_name ?? 'Trainer').')') === 0;
                });
            if ($candidates->count() !== 1) {
                $unallocatedPtCollection += (float) $receipt->amount;
                continue;
            }
            $pkg = $candidates->first();
            $allocation[$pkg->id] = ($allocation[$pkg->id] ?? 0) + (float) $receipt->amount;
        }
        $reportPackages = $allPackages->filter(fn ($pkg) => $selectedMonthPackages->contains('id', $pkg->id) || array_key_exists($pkg->id, $allocation));

        $trainersPtBreakdown = [];
        $totalTrainerCommission = 0.0;
        $totalGymPtProfit = 0.0;
        $totalSessionsConducted = 0;
        $totalSessionsRemaining = 0;

        foreach ($reportPackages as $pkg) {
            $trainer = $pkg->trainer;
            $trainerId = $trainer ? $trainer->id : 0;
            $trainerName = $trainer ? $trainer->full_name : 'Unassigned Trainer';
            $trainerSpecialization = $trainer?->specialization ?? 'Personal Trainer';

            $commPercent = (float) (
                $pkg->trainer_commission_percent
                ?? $trainer?->commission_percent
                ?? $pkg->ptPlan?->trainer_commission_percent
                ?? 40.0
            );
            $paidAmt = round((float) ($allocation[$pkg->id] ?? 0), 2);

            $trainerCommission = round(($paidAmt * $commPercent) / 100, 2);
            $gymProfit = round($paidAmt - $trainerCommission, 2);

            $sessionsDone = (int) $pkg->used_sessions;
            $sessionsLeft = max(0, (int) ($pkg->total_sessions - $pkg->used_sessions));

            $totalTrainerCommission += $trainerCommission;
            $totalGymPtProfit += $gymProfit;
            $totalSessionsConducted += $sessionsDone;
            $totalSessionsRemaining += $sessionsLeft;

            if (!isset($trainersPtBreakdown[$trainerId])) {
                $trainersPtBreakdown[$trainerId] = [
                    'id' => $trainerId,
                    'name' => $trainerName,
                    'specialization' => $trainerSpecialization,
                    'photo_path' => $trainer?->photo_path,
                    'active_clients' => 0,
                    'total_collected' => 0.0,
                    'trainer_commission' => 0.0,
                    'gym_profit' => 0.0,
                    'commission_percent' => $commPercent,
                    'sessions_conducted' => 0,
                    'sessions_remaining' => 0,
                ];
            }

            if ($pkg->status === 'ACTIVE') {
                $trainersPtBreakdown[$trainerId]['active_clients']++;
            }
            $trainersPtBreakdown[$trainerId]['total_collected'] += $paidAmt;
            $trainersPtBreakdown[$trainerId]['trainer_commission'] += $trainerCommission;
            $trainersPtBreakdown[$trainerId]['gym_profit'] += $gymProfit;
            $trainersPtBreakdown[$trainerId]['sessions_conducted'] += $sessionsDone;
            $trainersPtBreakdown[$trainerId]['sessions_remaining'] += $sessionsLeft;
        }

        uasort($trainersPtBreakdown, fn($a, $b) => $b['total_collected'] <=> $a['total_collected']);

        $allocatedTotal = $totalGymPtProfit + $totalTrainerCommission;
        $gymSharePercent = $allocatedTotal > 0 ? round($totalGymPtProfit / $allocatedTotal * 100, 1) : 0.0;
        $trainerSharePercent = $allocatedTotal > 0 ? round(100.0 - $gymSharePercent, 1) : 0.0;

        $ptFinancials = [
            'month_collected' => $monthPtTotalCollected,
            'unallocated_collection' => round($unallocatedPtCollection, 2),
            'month_billed' => $monthPtTotalBilled,
            'pending_dues' => $monthPtPendingDues,
            'total_trainer_commission' => $totalTrainerCommission,
            'total_gym_profit' => $totalGymPtProfit,
            'gym_share_percent' => $gymSharePercent,
            'trainer_share_percent' => $trainerSharePercent,
            'total_sessions_conducted' => $totalSessionsConducted,
            'total_sessions_remaining' => $totalSessionsRemaining,
            'trainers' => array_values($trainersPtBreakdown),
            'active_packages_count' => $selectedMonthPackages->count(),
            'selected_month' => $monthCarbon->format('Y-m'),
            'selected_month_label' => $monthCarbon->format('M Y'),
            'available_months' => $availableMonths,
            'is_current_month' => $isCurrentMonth,
        ];

        return [
            'total_members' => $totalMembers,
            'active_members' => $activeMembers,
            'inactive_members' => $inactiveMembers,
            'expired_members' => $expiredMembers,
            'churn_risk' => $churnRisk,
            'churn_risk_members' => $churnRiskMembersList,
            'churn_risk_list' => $churnRiskMembersList,
            'birthdays_today' => $birthdaysToday,
            'dormant_members' => $dormantMembers,
            'active_pt' => $activePt,
            'expired_pt' => $expiredPt,
            'exhausted_pt' => $exhaustedPt,
            'pt_financials' => $ptFinancials,
            'active_leads' => $activeLeads,
            'today_enquiries' => $todayEnquiries,
            'today_followups' => $todayFollowups,
            'overdue_followups' => $overdueFollowups,
            'upcoming_trials' => $upcomingTrials,
            'today_revenue' => $todayRevenue,
            'month_revenue' => $monthRevenue,
            'revenue_breakdown' => $revenueBreakdown,
            'month_billed_total' => $monthBilledTotal,
            'total_billed_amount' => $totalActivePackageValue,
            'total_billed_count' => $activeMemberships->count(),
            'total_collected_amount' => $allPaymentsSum,
            'total_payments_count' => (clone $paymentsQuery)->count(),
            'today_expense' => $todayExpense,
            'month_expense' => $monthExpense,
            'net_profit' => $netProfit,
            'expiring_soon' => $expiringIn7Days,
            'today_attendance' => $todayAttendanceCount,
            'currently_inside' => $currentlyInside,
            'recent_payments' => $recentPayments,
            'recent_attendance' => $recentAttendance,
            'expiring_members_list' => $expiringMembersList,
            'recently_expired_list' => $recentlyExpiredList,
            'birthday_members_list' => $birthdayMembersList,
            'recent_members_list' => $recentMembersList,
            'lead_followups_list' => $leadFollowupsList,
            'due_members_list' => $dueMembersList,
            'recent_renewals_list' => $recentRenewalsList,
            'dormant_members_list' => $dormantMembersList,
            'all_dues_remaining' => $allDuesRemaining,
            'due_members_count' => $dueMembersCount,
            'month_dues_remaining' => $monthDuesRemaining,
            'month_dues_count' => $monthDuesCount,
            'today_dues_remaining' => $todayDuesRemaining,
            'today_dues_count' => $todayDuesCount,
            'defaulters_dues_remaining' => $defaultersDuesRemaining,
            'defaulters_count' => $defaultersCount,
            'product_sales_mtd' => $productSalesMtd,
            'product_sales_6m' => $productSales6m,
            'product_sales_all' => $productSalesAll,
            'financial_periods' => $financialPeriods,
            'avg_attendance_minutes' => $avgAttendanceMinutes,
            'new_clients_count' => $newClientsCount,
            'renewals_count' => $renewalsCount,
            'trends' => $defaultTrend,
            'trends_by_period' => $trendsByPeriod,
            'chart' => [
                'labels' => $chartLabels,
                'income' => $chartIncome,
                'expenses' => $chartExpense,
                'profit' => $chartProfit,
            ],
        ];
    }

    /**
     * Build revenue, joins, expired, and attendance chart series for a given period key.
     *
     * @return array<string, mixed>
     */
    private function buildDashboardTrendSeries($paymentsQuery, $membersQuery, $membershipsQuery, $baseAttendanceQuery, $expiredMemberQuery, string $period): array
    {
        $labels = [];
        $revenue = [];
        $prevRevenue = [];
        $prevLabels = [];
        $joins = [];
        $expired = [];
        $attendance = [];
        $today = now()->startOfDay();
        $todayDate = $today->toDateString();
        $ranges = [];
        if ($period === '6m' || $period === '1y') {
            $months = $period === '1y' ? 12 : 6;
            for ($m = $months - 1; $m >= 0; $m--) {
                $start = $today->copy()->startOfMonth()->subMonthsNoOverflow($m);
                $end = $m === 0 ? $today->copy() : $start->copy()->endOfMonth()->startOfDay();
                $prevStart = $start->copy()->subMonthsNoOverflow($months);
                $prevEnd = $m === 0
                    ? $prevStart->copy()->addDays(min($today->day - 1, $prevStart->daysInMonth - 1))
                    : $prevStart->copy()->endOfMonth()->startOfDay();
                $ranges[] = [$start,$end,$prevStart,$prevEnd,$start->format($period === '1y' ? 'M y' : 'M Y')];
            }
        } else {
            $days = $period === '90d' ? 90 : 30;
            $step = $period === '90d' ? 7 : 1;
            $first = $today->copy()->subDays($days - 1);
            for ($offset = 0; $offset < $days; $offset += $step) {
                $start = $first->copy()->addDays($offset);
                $end = $start->copy()->addDays(min($step - 1, $days - 1 - $offset));
                $ranges[] = [$start,$end,$start->copy()->subDays($days),$end->copy()->subDays($days),$start->format('d M')];
            }
        }

        // Derive coverage transitions from the recorded inclusive membership dates.
        // Merge contiguous/overlapping renewals, so a plan ending is not itself a member loss.
        $firstDate = $ranges[0][0]->toDateString();
        $memberIds = (clone $membersQuery)->select('members.id');
        $coverage = (clone $membershipsQuery)->whereIn('member_id',$memberIds)
            ->whereNotIn('status',['CANCELLED','TRANSFERRED','PENDING'])
            ->whereNotNull('start_date')->whereNotNull('end_date')
            ->where('start_date','<=',$todayDate)
            ->orderBy('member_id')->orderBy('start_date')->orderBy('end_date')
            ->get(['member_id','start_date','end_date'])->groupBy('member_id');
        $currentlyExpiredIds = (clone $expiredMemberQuery)->pluck('id')->flip();
        $lossByDate = [];
        $reactivatedByDate = [];
        foreach ($coverage as $memberId => $plans) {
            $merged = [];
            foreach ($plans as $plan) {
                $start = $plan->start_date->toDateString();
                $end = $plan->end_date->toDateString();
                if ($end < $start) continue;
                $last = count($merged) - 1;
                if ($last >= 0 && $start <= \Carbon\Carbon::parse($merged[$last][1])->addDay()->toDateString()) {
                    $merged[$last][1] = max($merged[$last][1],$end);
                } else {
                    $merged[] = [$start,$end];
                }
            }
            foreach ($merged as $index => [$start,$end]) {
                $loss = \Carbon\Carbon::parse($end)->addDay()->toDateString();
                if ($index === count($merged) - 1 && $currentlyExpiredIds->has($memberId) && $loss >= $firstDate && $loss <= $todayDate) $lossByDate[$loss] = ($lossByDate[$loss] ?? 0) + 1;
                if ($index > 0 && $start >= $firstDate && $start <= $todayDate) $reactivatedByDate[$start] = ($reactivatedByDate[$start] ?? 0) + 1;
            }
        }
        $reactivated = [];
        $daysInPeriod = 0;
        foreach ($ranges as [$start,$end,$prevStart,$prevEnd,$label]) {
            $from = $start->toDateString();
            $to = $end->toDateString();
            $labels[] = $label;
            $prevLabels[] = $prevStart->format('d M Y') . ($prevStart->eq($prevEnd) ? '' : ' – '.$prevEnd->format('d M Y'));
            $revenue[] = round((float)(clone $paymentsQuery)->whereBetween('payment_date',[$from,$to])->sum('amount'),2);
            $prevRevenue[] = round((float)(clone $paymentsQuery)->whereBetween('payment_date',[$prevStart->toDateString(),$prevEnd->toDateString()])->sum('amount'),2);
            $joins[] = (clone $membersQuery)->whereRaw('COALESCE(join_date, DATE(created_at)) BETWEEN ? AND ?',[$from,$to])->count();
            $losses = 0;
            $returns = 0;
            for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
                $date = $day->toDateString();
                $losses += $lossByDate[$date] ?? 0;
                $returns += $reactivatedByDate[$date] ?? 0;
                $daysInPeriod++;
            }
            $expired[] = $losses;
            $reactivated[] = $returns;
            $attendance[] = (clone $baseAttendanceQuery)->whereBetween('date',[$from,$to])->count();
        }

        $totalRev = round(array_sum($revenue), 2);
        $prevTotalRev = round(array_sum($prevRevenue), 2);
        $revChangePct = $prevTotalRev > 0
            ? round((($totalRev - $prevTotalRev) / $prevTotalRev) * 100, 1)
            : null;
        $totalJoins = array_sum($joins);
        $totalExpired = array_sum($expired);
        $totalAtt = array_sum($attendance);
        $avgAtt = $daysInPeriod > 0 ? round($totalAtt / $daysInPeriod, 1) : 0;

        return [
            'labels' => $labels,
            'revenue' => $revenue,
            'prev_revenue' => $prevRevenue,
            'prev_labels' => $prevLabels,
            'joins' => $joins,
            'expired' => $expired,
            'attendance' => $attendance,
            'total_revenue' => $totalRev,
            'prev_total_revenue' => $prevTotalRev,
            'rev_change_pct' => $revChangePct,
            'total_joins' => $totalJoins,
            'total_expired' => $totalExpired,
            'reactivated' => $reactivated,
            'total_reactivated' => array_sum($reactivated),
            'net_growth' => $totalJoins + array_sum($reactivated) - $totalExpired,
            'avg_attendance' => $avgAtt,
        ];
    }
}
