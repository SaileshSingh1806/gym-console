<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Member;
use App\Models\MemberCreditTransaction;
use App\Models\MemberPackageConversion;
use App\Models\MemberPtPackage;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\PtPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackageConversionService
{
    public function __construct(
        protected MembershipService $membershipService,
        protected MemberPaymentService $paymentService,
        protected MemberCreditService $creditService,
    ) {}

    public static function cents(float|int|string|null $amount): int
    {
        return (int) round((float) $amount * 100, 0, PHP_ROUND_HALF_UP);
    }

    public function convertMembership(Member $member, Membership $source, MembershipPlan $plan, array $data): MemberPackageConversion
    {
        return DB::transaction(function () use ($member, $source, $plan, $data) {
            $member = Member::where('tenant_id', $member->tenant_id)->lockForUpdate()->findOrFail($member->id);
            $source = Membership::where('tenant_id', $member->tenant_id)->where('member_id', $member->id)->lockForUpdate()->findOrFail($source->id);
            $this->assertRequestIsNew($member, $data['request_id']);
            if ($source->status !== 'ACTIVE' || (int) $source->membership_plan_id === (int) $plan->id) {
                throw ValidationException::withMessages(['membership_plan_id' => 'Select a different package from the active membership.']);
            }

            $discount = (float) ($data['discount'] ?? 0);
            if ($discount > (float) $plan->price) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the new package price.']);
            }

            $target = $this->membershipService->assignMembership($member, $plan, [
                'start_date' => $source->start_date->toDateString(),
                'discount' => $discount,
                'notes' => 'Converted from membership #'.$source->id,
            ]);

            $conversion = $this->settle($member, 'membership', $source, $target, $data);
            $source->update(['status' => 'CANCELLED', 'notes' => trim(($source->notes ? $source->notes."\n" : '').'[CONVERTED to membership #'.$target->id.']')]);
            ActivityLog::log('membership_package_converted', ucfirst($conversion->direction).' membership package with full paid amount adjustment', $target, ['conversion_id' => $conversion->id]);

            return $conversion;
        });
    }

    public function convertPt(Member $member, MemberPtPackage $source, PtPlan $plan, array $data): MemberPackageConversion
    {
        return DB::transaction(function () use ($member, $source, $plan, $data) {
            $member = Member::where('tenant_id', $member->tenant_id)->lockForUpdate()->findOrFail($member->id);
            $source = MemberPtPackage::where('tenant_id', $member->tenant_id)->where('member_id', $member->id)->lockForUpdate()->findOrFail($source->id);
            $this->assertRequestIsNew($member, $data['request_id']);
            if ($source->status !== 'ACTIVE' || (int) $source->pt_plan_id === (int) $plan->id) {
                throw ValidationException::withMessages(['pt_plan_id' => 'Select a different package from the active PT package.']);
            }
            if ((int) $plan->total_sessions < (int) $source->used_sessions) {
                throw ValidationException::withMessages(['pt_plan_id' => 'The new PT package cannot have fewer sessions than already used.']);
            }

            $discount = (float) ($data['discount'] ?? 0);
            if ($discount > (float) $plan->default_price) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot exceed the new PT package price.']);
            }
            $finalAmount = max(0, (float) $plan->default_price - $discount);
            $target = MemberPtPackage::create([
                'tenant_id' => $member->tenant_id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'trainer_id' => $source->trainer_id,
                'pt_plan_id' => $plan->id,
                'package_name' => $plan->name,
                'total_sessions' => $plan->total_sessions,
                'used_sessions' => $source->used_sessions,
                'start_date' => $source->start_date,
                'end_date' => $source->start_date->copy()->addDays($plan->validity_days),
                'price' => $plan->default_price,
                'discount' => $discount,
                'final_amount' => $finalAmount,
                'paid_amount' => 0,
                'trainer_commission_percent' => $source->trainer_commission_percent ?? $plan->trainer_commission_percent,
                'status' => 'ACTIVE',
                'notes' => 'Converted from PT package #'.$source->id,
            ]);

            $conversion = $this->settle($member, 'pt', $source, $target, $data);
            $source->update(['status' => 'CANCELLED', 'notes' => trim(($source->notes ? $source->notes."\n" : '').'[CONVERTED to PT package #'.$target->id.']')]);
            ActivityLog::log('pt_package_converted', ucfirst($conversion->direction).' PT package with used sessions and full paid amount preserved', $target, ['conversion_id' => $conversion->id]);

            return $conversion;
        });
    }

    protected function settle(Member $member, string $type, Membership|MemberPtPackage $source, Membership|MemberPtPackage $target, array $data): MemberPackageConversion
    {
        $sourceKey = $type === 'membership' ? 'membership_id' : 'member_pt_package_id';
        if (DB::table('recorded_refunds')->where('tenant_id',$member->tenant_id)
            ->whereIn('payment_id', DB::table('member_payments')->where('tenant_id',$member->tenant_id)
                ->where('member_id',$member->id)->where($sourceKey,$source->id)->select('id'))->exists()) {
            throw ValidationException::withMessages(['paid_now'=>'Reconcile the recorded refund before transferring package credit.']);
        }
        $sourcePaid = self::cents($source->paid_amount);
        $sourceFee = self::cents($source->final_amount);
        if ($sourcePaid > $sourceFee) {
            throw ValidationException::withMessages(['paid_now' => 'The current package has an overpayment mismatch. Review its receipts before conversion.']);
        }
        $targetFee = self::cents($target->final_amount);
        $walletAvailable = $this->creditService->balanceCents($member);
        $walletRequested = ! empty($data['use_member_credit']) ? $walletAvailable : 0;
        $walletApplied = min($walletRequested, max(0, $targetFee - $sourcePaid));
        $paidNow = self::cents($data['paid_now'] ?? 0);
        $maxPayNow = max(0, $targetFee - $sourcePaid - $walletApplied);
        if ($paidNow > $maxPayNow) {
            throw ValidationException::withMessages(['paid_now' => 'Payment exceeds the remaining package balance.']);
        }

        $availableForTarget = $sourcePaid + $walletApplied + $paidNow;
        $targetPaid = min($targetFee, $availableForTarget);
        $walletCredit = max(0, $sourcePaid - $targetFee);
        $direction = $targetFee >= $sourceFee ? 'upgrade' : 'downgrade';

        $target->update(['paid_amount' => number_format($targetPaid / 100, 2, '.', '')]);
        $conversion = MemberPackageConversion::create([
            'tenant_id' => $member->tenant_id,
            'branch_id' => $member->branch_id,
            'member_id' => $member->id,
            'package_type' => $type,
            'direction' => $direction,
            'source_membership_id' => $type === 'membership' ? $source->id : null,
            'target_membership_id' => $type === 'membership' ? $target->id : null,
            'source_pt_package_id' => $type === 'pt' ? $source->id : null,
            'target_pt_package_id' => $type === 'pt' ? $target->id : null,
            'source_paid_cents' => $sourcePaid,
            'wallet_applied_cents' => $walletApplied,
            'paid_now_cents' => $paidNow,
            'target_fee_cents' => $targetFee,
            'target_paid_cents' => $targetPaid,
            'wallet_credited_cents' => $walletCredit,
            'request_id' => $data['request_id'],
            'reason' => $data['reason'] ?? null,
            'created_by_user_id' => auth()->id(),
        ]);

        if ($walletApplied > 0) {
            $this->walletTransaction($member, $conversion, 'debit', $walletApplied, 'Member credit applied to package conversion');
        }
        if ($walletCredit > 0) {
            $this->walletTransaction($member, $conversion, 'credit', $walletCredit, 'Extra paid amount saved after package downgrade');
        }
        if ($paidNow > 0) {
            $paymentDate = ! empty($data['payment_date']) ? \Carbon\Carbon::parse($data['payment_date'])->toDateString() : now()->toDateString();
            if ($type === 'membership') {
                $target->update(['paid_amount' => number_format(($targetPaid - $paidNow) / 100, 2, '.', '')]);
                $this->paymentService->recordPayment($member, $paidNow / 100, $data['payment_method'], $target, $data['transaction_reference'] ?? null, 'Package conversion payment', $paymentDate);
            } else {
                $payment = \App\Models\MemberPayment::create([
                    'tenant_id' => $member->tenant_id, 'branch_id' => $member->branch_id, 'member_id' => $member->id,
                    'member_pt_package_id' => $target->id, 'amount' => $paidNow / 100, 'payment_method' => $data['payment_method'],
                    'transaction_reference' => $data['transaction_reference'] ?? null, 'payment_date' => $paymentDate, 'notes' => 'PT package conversion payment',
                ]);
                ActivityLog::log('pt_payment_received', 'Recorded PT package conversion payment', $payment);
            }
        }

        return $conversion;
    }

    protected function assertRequestIsNew(Member $member, string $requestId): void
    {
        if (MemberPackageConversion::where('tenant_id', $member->tenant_id)->where('request_id', $requestId)->exists()) {
            throw ValidationException::withMessages(['request_id' => 'This package conversion was already recorded.']);
        }
    }

    protected function walletTransaction(Member $member, MemberPackageConversion $conversion, string $type, int $amount, string $notes): void
    {
        MemberCreditTransaction::create([
            'tenant_id' => $member->tenant_id, 'branch_id' => $member->branch_id, 'member_id' => $member->id,
            'package_conversion_id' => $conversion->id, 'type' => $type, 'amount_cents' => $amount,
            'notes' => $notes, 'created_by_user_id' => auth()->id(),
        ]);
    }
}
