<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Payslip;
use App\Models\Tenant;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class PayrollService
{
    /**
     * Generate unique sequential payslip number for a tenant and month (e.g. PAY-202611-001).
     */
    public function generatePayslipNumber(Tenant $tenant, int $year, int $month): string
    {
        $prefix = sprintf('PAY-%04d%02d-', $year, $month);

        $lastPayslip = Payslip::withoutGlobalScopes()->withTrashed()
            ->where('tenant_id', $tenant->id)
            ->where('payslip_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->first();

        if ($lastPayslip) {
            $lastSequence = (int) substr($lastPayslip->payslip_number, strlen($prefix));
            $nextSequence = $lastSequence + 1;
        } else {
            $nextSequence = 1;
        }

        return $prefix . sprintf('%03d', $nextSequence);
    }

    /**
     * Get all eligible active staff and trainers for a tenant.
     */
    public function getEligibleStaff(Tenant $tenant, ?int $branchId = null): Collection
    {
        $query = User::activeStaffForTenant($tenant->id)
            ->with(['branches', 'trainerProfile']);

        if ($branchId) {
            $query->whereHas('branches', fn($b) => $b->where('branches.id', $branchId));
        }

        return $query->get()->filter(function (User $user) {
            // Exclude platform super admins or external entities
            return $user->isStaff() && !$user->isGymOwner();
        });
    }

    /**
     * Extract default salary configuration from staff metadata or trainer profile.
     */
    public function getStaffSalaryConfig(User $user): array
    {
        $meta = (array) ($user->metadata ?? []);
        $trainer = $user->trainerProfile ?? Trainer::where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->first();

        $baseSalary = 0.00;
        if (! empty($meta['monthly_salary']) && is_numeric($meta['monthly_salary'])) {
            $baseSalary = (float) $meta['monthly_salary'];
        } elseif ($trainer && is_numeric($trainer->salary)) {
            $baseSalary = (float) $trainer->salary;
        }

        return [
            'base_salary' => $baseSalary,
            'payout_type' => $meta['payout_type'] ?? ($trainer?->salary_type ?? 'Fixed Monthly'),
            'bank_name' => $meta['bank_name'] ?? null,
            'account_number' => $meta['bank_account_no'] ?? ($meta['account_number'] ?? null),
            'ifsc_code' => $meta['bank_ifsc'] ?? ($meta['ifsc_code'] ?? null),
            'upi_id' => $meta['upi_id'] ?? null,
            'designation' => $meta['designation'] ?? ($user->role ? ucwords(str_replace('_', ' ', $user->role)) : 'Staff Member'),
        ];
    }

    /**
     * Create or update a single staff payslip.
     */
    public function monthlySchedule(User $staff, int $month, int $year): array
    {
        $meta = (array) ($staff->metadata ?? []);
        $mode = $meta['weekly_off_mode'] ?? 'none';
        $days = array_map('intval', (array) ($meta['weekly_off_days'] ?? []));
        $date = Carbon::createFromDate($year, $month, 1);
        $calendar = $date->daysInMonth;
        $offs = [];
        if ($mode === 'fixed') {
            for ($i = 1; $i <= $calendar; $i++) {
                if (in_array($date->copy()->day($i)->dayOfWeek, $days, true)) $offs[] = $i;
            }
        }
        $approved = \App\Models\StaffScheduleRequest::where('tenant_id',$staff->tenant_id)->where('user_id',$staff->id)->where('status','APPROVED')
            ->whereDate('start_date','<=',$date->copy()->endOfMonth()->toDateString())->whereDate('end_date','>=',$date->copy()->startOfMonth()->toDateString())->get();
        foreach ($approved->where('type','OFF_CHANGE') as $change) {
            $offs=array_values(array_diff($offs,[$change->start_date->day]));
            if ($change->replacement_date && $change->replacement_date->isSameMonth($date)) $offs[]=$change->replacement_date->day;
        }
        $offs=array_values(array_unique($offs)); sort($offs);
        $counts=['paid_leaves'=>0,'leaves_taken'=>0,'half_days'=>0];
        foreach ($approved->where('type','LEAVE') as $leave) {
            $from=$leave->start_date->copy()->max($date->copy()->startOfMonth());
            $to=$leave->end_date->copy()->min($date->copy()->endOfMonth());
            for ($day=$from->copy(); $day->lte($to); $day->addDay()) {
                if (in_array($day->day,$offs,true)) continue;
                $key=match($leave->leave_kind) {'PAID'=>'paid_leaves','HALF_DAY'=>'half_days',default=>'leaves_taken'};
                $counts[$key]++;
            }
        }
        return ['calendar_days'=>$calendar, 'weekly_off_dates'=>$offs, 'weekly_off_mode'=>$mode]+$counts;
    }

    public function createOrUpdatePayslip(Tenant $tenant, User $staff, int $month, int $year, array $data, ?User $creator = null): Payslip
    {
        return DB::transaction(function () use ($tenant, $staff, $month, $year, $data, $creator) {
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        abort_unless((int)$staff->tenant_id === (int)$tenant->id && $staff->isStaff() && !$staff->isGymOwner() && !$staff->isMember(), 422, 'Select eligible staff.');
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = (clone $startDate)->endOfMonth();
        $daysInMonth = $startDate->daysInMonth;

        $salaryConfig = $this->getStaffSalaryConfig($staff);

        $basicSalary = isset($data['basic_salary']) ? (float) $data['basic_salary'] : $salaryConfig['base_salary'];
        $allowances = (array) ($data['allowances'] ?? []);
        $deductions = (array) ($data['deductions'] ?? []);

        // Filter empty entries
        $cleanAllowances = [];
        $totalAllowances = 0.00;
        foreach ($allowances as $item) {
            if (! empty($item['name']) && isset($item['amount']) && is_numeric($item['amount']) && (float) $item['amount'] > 0) {
                $amt = round((float) $item['amount'], 2);
                $cleanAllowances[] = ['name' => trim($item['name']), 'amount' => $amt];
                $totalAllowances += $amt;
            }
        }

        $cleanDeductions = [];
        $totalDeductions = 0.00;
        foreach ($deductions as $item) {
            if (! empty($item['name']) && isset($item['amount']) && is_numeric($item['amount']) && (float) $item['amount'] > 0) {
                $amt = round((float) $item['amount'], 2);
                $cleanDeductions[] = ['name' => trim($item['name']), 'amount' => $amt];
                $totalDeductions += $amt;
            }
        }

        $schedule = $this->monthlySchedule($staff, $month, $year);
        $offs = array_values(array_unique(array_map('intval', $data['weekly_off_dates'] ?? $schedule['weekly_off_dates'])));
        sort($offs);
        foreach ($offs as $day) abort_unless($day >= 1 && $day <= $daysInMonth, 422, 'Weekly off date is outside the selected month.');
        $holidays = (int)($data['paid_holidays'] ?? 0);
        $paidLeaves = (int)($data['paid_leaves'] ?? $schedule['paid_leaves'] ?? 0);
        $halfDays = (int)($data['half_days'] ?? $schedule['half_days'] ?? 0);
        $workingDays = (int)($data['working_days'] ?? ($daysInMonth - count($offs) - $holidays));
        abort_unless($holidays >= 0 && $paidLeaves >= 0 && $halfDays >= 0 && $workingDays + count($offs) + $holidays <= $daysInMonth, 422, 'Working days, weekly offs and holidays exceed calendar days.');
        $leavesTaken = (int)($data['leaves_taken'] ?? $schedule['leaves_taken'] ?? 0);
        $lateDays = (int)($data['late_days'] ?? 0);
        abort_unless($workingDays >= 1 && $workingDays <= 31 && $leavesTaken >= 0 && $leavesTaken <= $workingDays && $lateDays >= 0 && $lateDays <= $workingDays - $leavesTaken - $paidLeaves && $paidLeaves + $leavesTaken + $halfDays <= $workingDays, 422, 'Invalid attendance days.');
        // Explicit opt-in for leave deductions; legacy drafts retain their existing manual deductions.
        foreach (['Unpaid leave / half-day' => !empty($data['deduct_unpaid_leave']) ? round($basicSalary / $workingDays * ($leavesTaken + $halfDays / 2), 2) : 0, 'Late marks' => round((float)($data['late_deduction'] ?? 0), 2)] as $name => $amount) {
            if ($amount > 0) { $cleanDeductions[] = ['name'=>$name,'amount'=>$amount,'kind'=>$name === 'Late marks' ? 'late' : 'leave']; $totalDeductions += $amount; }
        }
        $grossSalary = round($basicSalary + $totalAllowances, 2);
        $netSalary = max(0.00, round($grossSalary - $totalDeductions, 2));

        $presentDays = max(0, $workingDays - $leavesTaken - $paidLeaves);

        $payslip = Payslip::where('tenant_id', $tenant->id)
            ->where('user_id', $staff->id)
            ->where('month', $month)
            ->where('year', $year)
            ->lockForUpdate()->first();
        if ($payslip) {
            abort_unless($payslip->status === Payslip::STATUS_DRAFT, 409, 'Only draft payslips can be edited.');
            abort_unless((int)($data['payslip_id'] ?? 0) === (int)$payslip->id, 409, 'A payslip already exists. Use Edit.');
        } else { abort_if(!empty($data['payslip_id']), 409, 'Draft no longer exists.'); }

        if (! $payslip) {
            $payslip = new Payslip();
            $payslip->tenant_id = $tenant->id;
            $payslip->user_id = $staff->id;
            $payslip->month = $month;
            $payslip->year = $year;
            $payslip->payslip_number = $this->generatePayslipNumber($tenant, $year, $month);
            $payslip->created_by = $creator?->id;
            $payslip->status = Payslip::STATUS_DRAFT;
        }

        $payslip->branch_id = $payslip->branch_id ?? $data['branch_id'] ?? $staff->branches->first()?->id ?? null;
        $payslip->pay_period_start = $startDate->toDateString();
        $payslip->pay_period_end = $endDate->toDateString();
        $payslip->basic_salary = $basicSalary;
        $payslip->allowances = $cleanAllowances;
        $payslip->deductions = $cleanDeductions;
        $payslip->gross_salary = $grossSalary;
        $payslip->total_deductions = $totalDeductions;
        $payslip->net_salary = $netSalary;
        $payslip->work_schedule = ['calendar_days'=>$daysInMonth,'weekly_off_dates'=>$offs,'weekly_off_mode'=>$schedule['weekly_off_mode'],'paid_holidays'=>$holidays,'paid_leaves'=>$paidLeaves,'half_days'=>$halfDays];
        $payslip->working_days = $workingDays;
        $payslip->present_days = $presentDays;
        $payslip->leaves_taken = $leavesTaken;
        $payslip->late_days = isset($data['late_days']) ? (int) $data['late_days'] : 0;

        // Bank / UPI details
        $payslip->bank_name = $data['bank_name'] ?? $salaryConfig['bank_name'];
        $payslip->account_number = $data['account_number'] ?? $salaryConfig['account_number'];
        $payslip->ifsc_code = $data['ifsc_code'] ?? $salaryConfig['ifsc_code'];
        $payslip->upi_id = $data['upi_id'] ?? $salaryConfig['upi_id'];
        $payslip->notes = $data['notes'] ?? $payslip->notes;

        $payslip->status = Payslip::STATUS_DRAFT;

        $payslip->save();

        return $payslip;
        });
    }

    /**
     * One-click Bulk Run to generate drafts for all eligible staff for a specific month.
     */
    public function bulkGeneratePayroll(Tenant $tenant, int $month, int $year, ?int $branchId = null, ?User $creator = null): array
    {
        $staffMembers = $this->getEligibleStaff($tenant, $branchId);
        $created = 0;
        $skipped = 0;

        foreach ($staffMembers as $staff) {
            $existing = Payslip::where('tenant_id', $tenant->id)
                ->where('user_id', $staff->id)
                ->where('month', $month)
                ->where('year', $year)
                ->exists();

            if ($existing) {
                $skipped++;
                continue;
            }

            $salaryConfig = $this->getStaffSalaryConfig($staff);

            $this->createOrUpdatePayslip($tenant, $staff, $month, $year, [
                'basic_salary' => $salaryConfig['base_salary'],
                'allowances' => [],
                'deductions' => [],
                'branch_id' => $branchId,
                'status' => Payslip::STATUS_DRAFT,
            ], $creator);

            $created++;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'total_staff' => $staffMembers->count(),
        ];
    }

    /**
     * Mark a payslip as Paid and automatically record it in Gym's Expenses.
     */
    public function markAsPaid(Payslip $payslip, array $paymentData, User $paidByUser, bool $recordExpense = true): Payslip
    {
        return DB::transaction(function () use ($payslip, $paymentData, $paidByUser, $recordExpense) {
            $payslip = Payslip::where('tenant_id', $payslip->tenant_id)->lockForUpdate()->findOrFail($payslip->id);
            abort_unless(in_array($payslip->status, [Payslip::STATUS_DRAFT, Payslip::STATUS_APPROVED], true), 409, 'Payslip is already settled or cancelled.');
            $payslip->status = Payslip::STATUS_PAID;
            $payslip->paid_at = Carbon::parse($paymentData['paid_at'] ?? now());
            $payslip->payment_method = strtoupper((string) ($paymentData['payment_method'] ?? Payslip::METHOD_UPI));
            $payslip->transaction_reference = $paymentData['transaction_reference'] ?? null;
            if (! empty($paymentData['notes'])) {
                $payslip->notes = $paymentData['notes'];
            }

            // Sync with Gym Expenses if enabled and not already linked
            if ($recordExpense && ! $payslip->expense_id && $payslip->net_salary > 0) {
                // Find or create 'Trainer & Staff Salaries' expense category for this tenant
                $category = ExpenseCategory::firstOrCreate(
                    [
                        'tenant_id' => $payslip->tenant_id,
                        'name' => 'Trainer & Staff Salaries',
                    ],
                    [
                        'description' => 'Monthly staff, trainer and employee payroll payouts',
                        'is_active' => true,
                    ]
                );

                $staffName = $payslip->user?->name ?? 'Staff';
                $period = $payslip->formatted_period;

                $expense = Expense::create([
                    'tenant_id' => $payslip->tenant_id,
                    'branch_id' => $payslip->branch_id,
                    'expense_category_id' => $category->id,
                    'title' => "Salary - {$staffName} ({$period})",
                    'amount' => $payslip->net_salary,
                    'expense_date' => $payslip->paid_at->toDateString(),
                    'payment_method' => $payslip->payment_method,
                    'notes' => "Payslip: {$payslip->payslip_number}" . ($payslip->transaction_reference ? " | Ref: {$payslip->transaction_reference}" : ''),
                ]);

                $payslip->expense_id = $expense->id;
            }

            $payslip->save();

            return $payslip;
        });
    }

    /**
     * Calculate monthly overview metrics for Gym Owner dashboard.
     */
    public function getMonthlyMetrics(Tenant $tenant, int $month, int $year, ?int $branchId = null): array
    {
        $query = Payslip::where('tenant_id', $tenant->id)
            ->where('month', $month)
            ->where('year', $year);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $payslips = $query->get();

        $totalPayroll = (float) $payslips->where('status', '!=', Payslip::STATUS_CANCELLED)->sum('net_salary');
        $paidAmount = (float) $payslips->where('status', Payslip::STATUS_PAID)->sum('net_salary');
        $pendingAmount = max(0.00, $totalPayroll - $paidAmount);

        $paidCount = $payslips->where('status', Payslip::STATUS_PAID)->count();
        $pendingCount = $payslips->whereIn('status', [Payslip::STATUS_DRAFT, Payslip::STATUS_APPROVED])->count();
        $totalCount = $payslips->count();

        $eligibleStaffCount = $this->getEligibleStaff($tenant, $branchId)->count();
        $unprocessedStaffCount = max(0, $eligibleStaffCount - $totalCount);

        return [
            'total_payroll' => $totalPayroll,
            'paid_amount' => $paidAmount,
            'pending_amount' => $pendingAmount,
            'paid_count' => $paidCount,
            'pending_count' => $pendingCount,
            'total_count' => $totalCount,
            'eligible_staff_count' => $eligibleStaffCount,
            'unprocessed_staff_count' => $unprocessedStaffCount,
        ];
    }
}
