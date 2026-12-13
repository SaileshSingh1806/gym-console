<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\InventoryLog;
use App\Models\MemberPayment;
use App\Models\MemberPtPackage;
use App\Models\Scopes\BranchScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class FinancialCalculationService
{
    public function receipts(int $tenant, ?int $branch = null)
    {
        return MemberPayment::withoutGlobalScope(BranchScope::class)->where('tenant_id', $tenant)
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch))->collected();
    }

    public function merchandise(int $tenant, ?int $branch, ?string $start, ?string $end): array
    {
        $end ??= now()->toDateString();
        $pos = InventoryLog::where('tenant_id', $tenant)->where('type', 'OUT')->where('is_sale', true)
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch))
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start.' 00:00:00'))
            ->where('created_at', '<', Carbon::parse($end)->addDay()->startOfDay());
        $posSales = (float) ($pos->selectRaw('SUM(quantity * unit_price) as total')->value('total') ?? 0);
        $fuelIncome = 0.0;
        if (Schema::hasTable('fuel_orders')) {
            $base = DB::table('fuel_orders')->where('tenant_id', $tenant)
                ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch));
            $paid = (clone $base)->whereNotNull('gateway_payment_id')
                ->whereIn('status', ['paid', 'preparing', 'ready', 'collected', 'refunded'])
                ->when($start, fn ($q) => $q->where('paid_at', '>=', $start.' 00:00:00'))
                ->where('paid_at', '<', Carbon::parse($end)->addDay()->startOfDay())->sum('amount_paise');
            $refund = Schema::hasColumn('fuel_orders', 'refunded_at')
                ? (clone $base)->whereNotNull('paid_at')->whereNotNull('refund_id')
                    ->when($start, fn ($q) => $q->where('refunded_at', '>=', $start.' 00:00:00'))
                    ->where('refunded_at', '<', Carbon::parse($end)->addDay()->startOfDay())->sum('amount_paise') : 0;
            $fuelIncome = ((int) $paid - (int) $refund) / 100;
        }

        return ['posSales' => $posSales, 'fuelIncome' => $fuelIncome];
    }

    public function resolvePtPackage(MemberPayment $payment): ?MemberPtPackage
    {
        $query = MemberPtPackage::withoutGlobalScope(BranchScope::class)->withTrashed()
            ->where('tenant_id', $payment->tenant_id)->where('member_id', $payment->member_id);
        if ($payment->member_pt_package_id) {
            return $query->find($payment->member_pt_package_id);
        }
        $label = trim(explode('|', preg_replace('/^\\[REVERSED\\]\\s*/i', '', $payment->notes ?? ''))[0]);
        $matches = $query->where('branch_id', $payment->branch_id)->with('trainer')->get()->filter(function ($pkg) use ($label) {
            $name = trim($pkg->package_name);
            return strcasecmp($label, 'PT Package: '.$name) === 0
                || strcasecmp($label, 'Personal Training: '.$name) === 0
                || strcasecmp($label, 'PT Package: '.$name.' ('.($pkg->trainer?->full_name ?? 'Trainer').')') === 0;
        });
        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function reversePackageBalance(MemberPayment $payment): bool
    {
        if (! $payment->member_pt_package_id) {
            // Legacy PT receipts are not safe to mutate without a verified package link.
            if (preg_match('/PT Package|Personal Training/i', $payment->notes ?? '')) {
                throw ValidationException::withMessages(['payment' => 'Link this legacy PT receipt to its verified package before reversing or deleting it.']);
            }
            return false;
        }

        $package = MemberPtPackage::withoutGlobalScope(BranchScope::class)->withTrashed()
            ->where('tenant_id', $payment->tenant_id)->where('member_id', $payment->member_id)
            ->lockForUpdate()->findOrFail($payment->member_pt_package_id);
        $package->update(['paid_amount' => max(0, round((float) $package->paid_amount - (float) $payment->amount, 2))]);

        return true;
    }

    public function averageSessionMinutes(int $tenant, ?int $branch, string $start, string $end): ?int
    {
        $rows = Attendance::where('tenant_id', $tenant)
            ->when($branch !== null, fn ($q) => $q->where('branch_id', $branch))
            ->whereBetween('date', [$start, $end])->whereNotNull('check_in')->whereNotNull('check_out')
            ->get(['check_in', 'check_out']);
        $minutes = $rows->filter(fn ($row) => $row->check_out->gt($row->check_in))
            ->map(fn ($row) => $row->check_in->diffInMinutes($row->check_out));

        return $minutes->isEmpty() ? null : (int) round($minutes->avg());
    }
}
