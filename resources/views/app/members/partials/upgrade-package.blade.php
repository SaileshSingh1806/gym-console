@if($canUpgradePackage)
<div x-show="showUpgradeModal" x-cloak role="dialog" aria-modal="true" aria-label="Upgrade package"
     @keydown.escape.window="if (!upgradeSubmitting) showUpgradeModal = false"
     @click.self="if (!upgradeSubmitting) showUpgradeModal = false"
     class="fixed inset-0 z-50 flex items-center justify-center p-3 bg-black/60">
    <form method="POST" action="{{ route('app.members.upgrade-package', $member->id) }}"
          @submit="upgradeSubmitting = true"
          class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-xl border border-line bg-surface text-fg p-5 space-y-4">
        @csrf
        <input type="hidden" name="source_membership_id" value="{{ $upgradeSource->id }}">
        <input type="hidden" name="credit_request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <header class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">Upgrade / Downgrade Package</h2>
            <button type="button" aria-label="Close upgrade" @click="showUpgradeModal = false" :disabled="upgradeSubmitting" class="min-h-11 min-w-11 text-fg-muted">×</button>
        </header>
        <section class="rounded-lg bg-raised p-3 space-y-2 text-sm">
            <p class="text-xs text-fg-muted">Current package</p>
            <h3 class="font-semibold">{{ $upgradeSource->plan?->name }}</h3>
            <div class="flex justify-between"><span>Package price</span><span>{{ $currency }}{{ number_format($upgradeSource->price, 2) }}</span></div>
            <div class="flex justify-between"><span>Previous discount</span><span>{{ $currency }}{{ number_format($upgradeSource->discount, 2) }}</span></div>
            <div class="flex justify-between font-semibold"><span>Paid amount</span><span>{{ $currency }}{{ number_format($upgradeSource->paid_amount, 2) }}</span></div>
        </section>
        <label class="block space-y-1 text-sm"><span class="font-semibold">New package</span>
            <select required name="membership_plan_id" x-model="upgradePlanId" @change="refreshUpgrade()" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2">
                <option value="">Select a new package (Upgrade or Downgrade)</option>
                @foreach($membershipPlans as $plan)
                    @php
                        $upgradeStart = $upgradeSource->start_date->copy();
                        $upgradeEnd = match($plan->duration_type) {
                            'days' => $upgradeStart->copy()->addDays($plan->duration_value),
                            'years' => $upgradeStart->copy()->addYears($plan->duration_value),
                            default => $upgradeStart->copy()->addMonths($plan->duration_value),
                        };
                    @endphp
                    @if($plan->id != $upgradeSource->membership_plan_id && $upgradeEnd->gte(today()))
                        @php $isUpgradeOption = $upgradeEnd->gt($upgradeSource->end_date); @endphp
                        <option value="{{ $plan->id }}">{{ $plan->name }} — {{ $currency }}{{ number_format($plan->price, 2) }} ({{ $isUpgradeOption ? 'Upgrade' : 'Downgrade' }})</option>
                    @endif
                @endforeach
            </select>
        </label>
        <p class="text-xs text-fg-muted">New validity starts from {{ $upgradeSource->start_date->format('d M Y') }}. Previous receipts remain unchanged.</p>
        <label class="block space-y-1 text-sm"><span>New discount ({{ $currency }})</span>
            <input type="number" name="discount" min="0" step="0.01" :max="upgradePrice" x-model="upgradeDiscount" @input="refreshUpgrade()" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2">
        </label>
        <section class="rounded-lg border border-line p-3 space-y-2 text-sm">
            <div class="flex justify-between"><span>New fee including tax</span><span>{{ $currency }}<span x-text="upgradeTotal.toFixed(2)"></span></span></div>
            <div class="flex justify-between"><span>Previous payment credit</span><span>− {{ $currency }}<span x-text="Math.min(upgradeTotal, upgradeCredit).toFixed(2)"></span></span></div>
            <div class="border-t border-line pt-2 flex justify-between items-center font-semibold">
                <span x-text="upgradeExcess > 0 ? 'Excess credit (No extra due)' : 'Additional payable'"></span>
                <span class="text-xl" :class="upgradeExcess > 0 ? 'text-emerald-500' : ''">{{ $currency }}<span x-text="(upgradeExcess > 0 ? upgradeExcess : upgradeDue).toFixed(2)"></span></span>
            </div>
        </section>
        <div class="grid grid-cols-2 gap-3 text-sm" x-show="upgradeDue > 0">
            <label class="block space-y-1"><span>Collect now</span><input :required="upgradeDue > 0" :disabled="upgradeDue <= 0" type="number" name="initial_payment_amount" x-model="upgradePaid" step="0.01" min="0" :max="upgradeDue" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2"></label>
            <label class="block space-y-1"><span>Payment method</span><select name="payment_method" class="w-full min-h-11 rounded-lg border border-line bg-raised text-fg p-2"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="netbanking">Net banking</option><option value="cheque">Cheque</option></select></label>
        </div>
        <input type="hidden" name="initial_payment_amount" value="0" :disabled="upgradeDue > 0">
        <div class="flex justify-between text-sm" x-show="upgradeDue > 0"><span>Remaining balance</span><strong>{{ $currency }}<span x-text="Math.max(0, upgradeDue - Number(upgradePaid || 0)).toFixed(2)"></span></strong></div>
        <button type="submit" :disabled="upgradeSubmitting || !upgradePlanId || Number(upgradePaid) > upgradeDue || Number(upgradeDiscount) > upgradePrice" class="w-full min-h-11 rounded-lg bg-accent text-accent-on ops-primary font-semibold disabled:opacity-50" x-text="upgradeSubmitting ? 'Saving…' : (upgradeExcess > 0 ? 'Confirm Downgrade' : 'Confirm Package Change')"></button>
    </form>
</div>
@endif
