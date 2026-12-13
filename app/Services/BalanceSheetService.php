<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\GymServiceBooking;
use App\Models\InventoryLog;
use App\Models\MemberPayment;
use App\Models\MemberPtPackage;
use App\Models\Membership;
use App\Models\Scopes\BranchScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BalanceSheetService
{
    private function scoped(string $model, int $tenantId, ?int $branchId)
    {
        return $model::withoutGlobalScope(BranchScope::class)
            ->where('tenant_id', $tenantId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));
    }

    private function income(int $tenantId, ?int $branchId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $payments = $this->scoped(MemberPayment::class, $tenantId, $branchId)
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
            ->where(fn ($q) => $q->whereNull('notes')->orWhere(fn ($q) => $q
                ->where('notes', 'not like', '%REVERSED%')
                ->where('notes', 'not like', '%CANCELLED%')
                ->where('notes', 'not like', '%TRANSFERRED%')
                ->where('notes', 'not like', '%[REFUNDED]%')));
        $pt = (clone $payments)->where(fn ($q) => $q->where('notes', 'like', '%PT Package%')
            ->orWhere('notes', 'like', '%Personal Training%'));
        $ptIncome = (float) $pt->sum('amount');
        $membershipIncome = (float) (clone $payments)->sum('amount') - $ptIncome;

        // Legacy services have no immutable payment date or branch. Use creation date
        // only as the documented legacy approximation; do not guess a historical branch.
        $serviceIncome = (float) $this->scoped(GymServiceBooking::class, $tenantId, $branchId)
            ->whereIn('status', ['active', 'completed'])
            ->whereRaw('COALESCE(paid_at, created_at) >= ?', [$start->startOfDay()->toDateTimeString()])
            ->whereRaw('COALESCE(paid_at, created_at) < ?', [$end->addDay()->startOfDay()->toDateTimeString()])
            ->sum('amount_paid');

        // A stock movement is not a receipt. Only explicitly recorded sales qualify.
        $posSales = (float) ($this->scoped(InventoryLog::class, $tenantId, $branchId)
            ->where('type', 'OUT')->where('is_sale', true)
            ->where('created_at', '>=', $start->startOfDay())
            ->where('created_at', '<', $end->addDay()->startOfDay())
            ->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total')->value('total') ?? 0);

        $fuelIncome = 0.0;
        if (Schema::hasTable('fuel_orders')) {
            $fuel = DB::table('fuel_orders')->where('tenant_id', $tenantId)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));
            $paid = (clone $fuel)->whereNotNull('gateway_payment_id')
                ->whereIn('status', ['paid', 'preparing', 'ready', 'collected', 'refunded'])
                ->where('paid_at', '>=', $start->startOfDay())
                ->where('paid_at', '<', $end->addDay()->startOfDay())->sum('amount_paise');
            $refunds = Schema::hasColumn('fuel_orders', 'refunded_at')
                ? (clone $fuel)->whereNotNull('paid_at')->whereNotNull('refund_id')
                    ->where('refunded_at', '>=', $start->startOfDay())
                    ->where('refunded_at', '<', $end->addDay()->startOfDay())->sum('amount_paise')
                : 0;
            $fuelIncome = ((int) $paid - (int) $refunds) / 100;
        }

        $otherIncome = $serviceIncome + $ptIncome + $fuelIncome;
        $totalIncome = round($membershipIncome + $posSales + $otherIncome, 2);

        return compact('membershipIncome', 'ptIncome', 'serviceIncome', 'posSales', 'fuelIncome', 'otherIncome', 'totalIncome');
    }

    private function expenses(int $tenantId, ?int $branchId, CarbonImmutable $start, CarbonImmutable $end)
    {
        return $this->scoped(Expense::class, $tenantId, $branchId)
            ->whereBetween('expense_date', [$start->toDateString(), $end->toDateString()]);
    }

    private function dues(string $model, int $tenantId, ?int $branchId): float
    {
        return (float) ($this->scoped($model, $tenantId, $branchId)
            ->whereNotIn('status', ['CANCELLED', 'CANCELED', 'TRANSFERRED'])
            ->whereRaw('COALESCE(final_amount, price) > COALESCE(paid_amount, 0)')
            ->selectRaw('SUM(COALESCE(final_amount, price) - COALESCE(paid_amount, 0)) as due')->value('due') ?? 0);
    }

    public function report(int $tenantId, ?int $branchId, string $period, int $year, int $month, int $quarter, bool $trend = true): array
    {
        $anchor = CarbonImmutable::create($year, $period === 'quarter' ? ($quarter - 1) * 3 + 1 : $month, 1)->startOfDay();
        [$start, $end, $periodLabel] = match ($period) {
            'year' => [$anchor->startOfYear(), $anchor->endOfYear(), "Year {$year}"],
            'quarter' => [$anchor->startOfQuarter(), $anchor->endOfQuarter(), "Q{$quarter} {$year}"],
            default => [$anchor->startOfMonth(), $anchor->endOfMonth(), $anchor->format('F Y')],
        };
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();
        $income = $this->income($tenantId, $branchId, $start, $end);
        $totalIncome = $income['totalIncome'];
        $expenses = $this->expenses($tenantId, $branchId, $start, $end);
        $rawExpenses = (clone $expenses)->with('category')->get();
        $totalExpenses = round((float) $rawExpenses->sum('amount'), 2);
        $netProfit = round($totalIncome - $totalExpenses, 2);
        $marginPercent = $totalIncome > 0 ? round($netProfit / $totalIncome * 100, 1) : null;
        $expenseRatio = $totalIncome > 0 ? round($totalExpenses / $totalIncome * 100, 1) : null;
        $percent = fn ($value) => $totalIncome > 0 ? max(0, min(100, round($value / $totalIncome * 100, 1))) : 0;
        $membershipPercent = $percent($income['membershipIncome']);
        $ptPercent = $percent($income['ptIncome']);
        $servicePercent = $percent($income['serviceIncome']);
        $posPercent = $percent($income['posSales']);
        $fuelPercent = $percent($income['fuelIncome']);
        $otherPercent = $percent($income['otherIncome']);
        $membershipDues = $this->dues(Membership::class, $tenantId, $branchId);
        $ptDues = $this->dues(MemberPtPackage::class, $tenantId, $branchId);
        $totalDues = round($membershipDues + $ptDues, 2);
        $itemizedExpenses = [];
        foreach ($rawExpenses as $expense) {
            $name = $expense->category->name ?? $expense->title ?? 'General Overhead';
            $itemizedExpenses[$name] = ($itemizedExpenses[$name] ?? 0) + (float) $expense->amount;
        }
        $categoryCount = count($itemizedExpenses);
        $topSuppliers = (clone $expenses)->with('category')
            ->selectRaw('title, expense_category_id, sum(amount) as total_amount, count(*) as count')
            ->groupBy('title', 'expense_category_id')->orderByDesc('total_amount')->take(5)->get();

        $trendMonths = $trendIncome = $trendExpenses = [];
        if ($trend) {
            $lastMonth = $end->startOfMonth();
            if ($lastMonth->isFuture() && $year === now()->year) {
                $lastMonth = CarbonImmutable::now()->startOfMonth();
            }
            for ($i = 5; $i >= 0; $i--) {
                $date = $lastMonth->subMonthsNoOverflow($i);
                $trendMonths[] = $date->format('M Y');
                $trendIncome[] = $this->income($tenantId, $branchId, $date, $date->endOfMonth())['totalIncome'];
                $trendExpenses[] = round((float) $this->expenses($tenantId, $branchId, $date, $date->endOfMonth())->sum('amount'), 2);
            }
        }

        return $income + compact('startDate', 'endDate', 'periodLabel', 'totalExpenses', 'netProfit',
            'marginPercent', 'expenseRatio', 'membershipPercent', 'ptPercent', 'servicePercent', 'posPercent',
            'fuelPercent', 'otherPercent', 'membershipDues', 'ptDues', 'totalDues', 'itemizedExpenses',
            'categoryCount', 'topSuppliers', 'trendMonths', 'trendIncome', 'trendExpenses');
    }
}
