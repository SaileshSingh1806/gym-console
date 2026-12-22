@if($canUpgradePackage)
<div x-show="showUpgradeModal" x-cloak role="dialog" aria-modal="true" aria-label="Change membership package"
     @keydown.escape.window="if (!upgradeSubmitting) showUpgradeModal = false"
     @click.self="if (!upgradeSubmitting) showUpgradeModal = false"
     class="fixed inset-0 z-50 flex items-center justify-center p-3 bg-black/60">
    <form method="POST" action="{{ route('app.members.upgrade-package', $member->id) }}" @submit="upgradeSubmitting = true"
          class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-xl border border-line bg-surface text-fg p-5 space-y-4">
        @csrf
        <input type="hidden" name="source_membership_id" value="{{ $upgradeSource->id }}">
        <input type="hidden" name="request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <header class="flex items-start justify-between gap-4">
            <div><h2 class="text-lg font-semibold">Change Membership Package</h2><p class="text-xs text-fg-muted mt-1">Upgrade or downgrade without changing previous receipts.</p></div>
            <button type="button" aria-label="Close" @click="showUpgradeModal = false" :disabled="upgradeSubmitting" class="min-h-11 min-w-11 text-fg-muted">×</button>
        </header>
        <section class="rounded-lg bg-raised p-3 space-y-2 text-sm">
            <div class="flex justify-between gap-3"><span>Current package</span><strong>{{ $upgradeSource->plan?->name }}</strong></div>
            <div class="flex justify-between gap-3"><span>Original start date</span><strong>{{ $upgradeSource->start_date->format('d M Y') }}</strong></div>
            <div class="flex justify-between gap-3"><span>Amount already paid</span><strong>{{ $currency }}{{ number_format($upgradeSource->paid_amount, 2) }}</strong></div>
        </section>
        <label class="block space-y-1 text-sm"><span class="font-semibold">New package</span>
            <select required name="membership_plan_id" x-model="upgradePlanId" @change="refreshUpgrade()" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2">
                <option value="">Select package</option>
                @foreach($membershipPlans as $plan)
                    @if($plan->id != $upgradeSource->membership_plan_id)
                        <option value="{{ $plan->id }}">{{ $plan->name }} — {{ $currency }}{{ number_format($plan->price, 2) }}</option>
                    @endif
                @endforeach
            </select>
        </label>
        <p class="text-xs text-fg-muted">New validity will use the original start date. No daily usage deduction will be made.</p>
        <label class="block space-y-1 text-sm"><span>New package discount ({{ $currency }})</span><input type="number" name="discount" min="0" step="0.01" :max="upgradePrice" x-model="upgradeDiscount" @input="refreshUpgrade()" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2"></label>
        @if($memberCreditBalance > 0)
            <label class="flex items-center gap-2 rounded-lg border border-line p-3 text-sm"><input type="checkbox" name="use_member_credit" value="1" x-model="upgradeUseWallet"><span>Use available member credit ({{ $currency }}{{ number_format($memberCreditBalance, 2) }})</span></label>
        @endif
        <section class="rounded-lg border border-line p-3 space-y-2 text-sm">
            <div class="flex justify-between"><span>New package fee</span><span>{{ $currency }}<span x-text="upgradeTotal.toFixed(2)"></span></span></div>
            <div class="flex justify-between"><span>Already paid adjustment</span><span>− {{ $currency }}<span x-text="Math.min(upgradeCredit, upgradeTotal).toFixed(2)"></span></span></div>
            <div x-show="upgradeAppliedWallet > 0" class="flex justify-between"><span>Member credit used</span><span>− {{ $currency }}<span x-text="upgradeAppliedWallet.toFixed(2)"></span></span></div>
            <div class="border-t border-line pt-2 flex justify-between font-semibold"><span>Amount still due</span><span class="text-xl">{{ $currency }}<span x-text="upgradeDue.toFixed(2)"></span></span></div>
            <p x-show="upgradeSurplus > 0" class="text-emerald-600">Extra {{ $currency }}<span x-text="upgradeSurplus.toFixed(2)"></span> will be saved as Member Credit.</p>
        </section>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
            <label class="block space-y-1"><span>Collect now</span><input type="number" name="paid_now" x-model="upgradePaid" step="0.01" min="0" :max="upgradeDue" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2"></label>
            <label class="block space-y-1"><span>Payment method</span><select name="payment_method" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="netbanking">Net banking</option><option value="cheque">Cheque</option></select></label>
            <label class="block space-y-1"><span>Payment date</span><input type="date" name="payment_date" value="{{ now()->toDateString() }}" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2"></label>
        </div>
        <label class="block space-y-1 text-sm"><span>Reason</span><textarea required name="reason" maxlength="500" rows="2" placeholder="Requested by member" class="w-full rounded-lg border border-line bg-raised text-fg p-2"></textarea></label>
        <div class="flex justify-between text-sm"><span>Due after this payment</span><strong>{{ $currency }}<span x-text="Math.max(0, upgradeDue - Number(upgradePaid || 0)).toFixed(2)"></span></strong></div>
        <button type="submit" :disabled="upgradeSubmitting || !upgradePlanId || Number(upgradePaid) > upgradeDue || Number(upgradeDiscount) > upgradePrice" class="w-full min-h-11 rounded-lg bg-accent text-accent-on ops-primary font-semibold disabled:opacity-50" x-text="upgradeSubmitting ? 'Saving…' : 'Confirm Package Change'"></button>
    </form>
</div>
@endif
