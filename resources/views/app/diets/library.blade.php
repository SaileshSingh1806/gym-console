<x-app-layout header="Nutrition Library">
    <div class="max-w-5xl mx-auto space-y-6 pb-24">
        <a href="{{ route('app.diets.index') }}" class="text-sm text-fg-muted">← Diet Plans</a>
        <div><h1 class="text-2xl font-semibold text-fg">Nutrition Library</h1><p class="text-sm text-fg-muted mt-1">Publish reusable meal plans for your members and manage personalized nutrition access.</p></div>
        @if(session('success'))<p role="status" class="text-sm text-success">{{ session('success') }}</p>@endif
        @if($errors->any())<div class="text-sm text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-fg">General Diet Plans</h2>
            <p class="text-sm text-fg-muted">Choose a reviewed meal template or upload a general diet PDF. Never upload a member-specific document here.</p>
            <div class="grid gap-3 md:grid-cols-3">
            @foreach(['weight_loss'=>'Weight Loss','weight_gain'=>'Weight Gain','muscle_gain'=>'Muscle Gain'] as $goal=>$label)
                <div class="rounded-xl border border-line bg-surface p-4 space-y-4"><h3 class="font-semibold text-fg">{{ $label }}</h3>
                @foreach(['veg'=>'Vegetarian','nonveg'=>'Non-Vegetarian'] as $preference=>$food)
                    <form method="POST" enctype="multipart/form-data" action="{{ route('nutrition-library.publish') }}" class="space-y-2 border-t border-line pt-3" x-data="{ format: @js($slots->get($goal.':'.$preference)?->pdf_path ? 'pdf' : 'template') }">
                        @csrf
                        <input type="hidden" name="goal" value="{{ $goal }}"><input type="hidden" name="preference" value="{{ $preference }}">
                        <div class="flex justify-between gap-2"><span class="text-sm font-semibold text-fg">{{ $food }}</span><span class="text-xs text-fg-muted">{{ $slots->has($goal.':'.$preference) ? 'Published' : 'Not published' }}</span></div>
                        <select x-model="format" class="w-full rounded-lg border border-line bg-surface p-2 text-sm text-fg"><option value="template">Meal template</option><option value="pdf">Upload PDF</option></select>
                        <label x-show="format === 'template'" class="block text-sm text-fg">Meal template
                            <select :disabled="format !== 'template'" name="diet_plan_id" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-fg"><option value="">Not published</option>
                            @foreach($templates as $template)<option value="{{ $template->id }}" @selected((int)($slots->get($goal.':'.$preference)?->diet_plan_id ?? 0)===$template->id)>{{ $template->title }}</option>@endforeach
                            </select>
                        </label>
                        <div x-show="format === 'pdf'" class="space-y-2">
                            @if($slot = $slots->get($goal.':'.$preference))@if($slot->pdf_path)<a class="text-sm text-fg underline" href="{{ route('nutrition-library.document', $slot->id) }}">{{ $slot->title }}</a>@endif @endif
                            <input :disabled="format !== 'pdf'" name="title" maxlength="160" placeholder="Diet plan title" class="w-full rounded-lg border border-line bg-surface p-2 text-sm text-fg">
                            <input :disabled="format !== 'pdf'" type="file" name="pdf" accept="application/pdf,.pdf" class="w-full text-xs text-fg-muted">
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button name="action" :value="format" class="rounded-lg px-3 py-2 text-sm font-semibold" style="background:#F5A524;color:#16130B">Publish</button>
                            @if($slots->has($goal.':'.$preference))<button name="action" value="unpublish" class="rounded-lg border border-line px-3 py-2 text-sm text-fg-muted">Unpublish</button>@endif
                        </div>
                    </form>
                @endforeach
                </div>
            @endforeach
            </div>
        </section>
        <section class="rounded-xl border border-line bg-surface p-4 space-y-4">
            <h2 class="text-lg font-semibold text-fg">Personalized Nutrition Access</h2>
            <p class="text-sm text-fg-muted">Active PT packages qualify automatically. For separately paid or complimentary diet services, choose the member's recorded paid nutrition booking or complimentary approval, and set an access expiry. Payment amounts are not changed. Existing assigned plans remain available as history.</p>
            <form method="POST" action="{{ route('nutrition-library.grant') }}" class="grid gap-3 sm:grid-cols-2" x-data="{ member: '', source: 'paid' }">
                @csrf
                <label class="text-sm text-fg">Member<select x-model="member" required name="member_id" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"><option value="">Select member</option>@foreach($members as $member)<option value="{{ $member->id }}">{{ $member->full_name }} · {{ $member->member_code }}</option>@endforeach</select></label>
                <label class="text-sm text-fg">Access type<select x-model="source" name="source" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"><option value="paid">Paid nutrition service</option><option value="complimentary">Complimentary</option><option value="revoke">Revoke separate access</option></select></label>
                <label x-show="source === 'paid'" class="text-sm text-fg">Verified nutrition payment<select :disabled="source !== 'paid'" :required="source === 'paid'" name="gym_service_booking_id" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"><option value="">Select recorded paid booking</option>@foreach($bookings as $booking)<option x-show="member === '{{ $booking->member_id }}'" :disabled="member !== '{{ $booking->member_id }}'" value="{{ $booking->id }}">{{ $booking->service?->name ?? 'Service' }} · ₹{{ number_format($booking->amount_paid, 2) }} · {{ $booking->booking_date?->format('d M Y') }}</option>@endforeach</select><span class="block text-xs text-fg-muted mt-1">Choose only a booking for personalized nutrition.</span></label>
                <label class="text-sm text-fg">Valid through<input type="date" name="ends_on" min="{{ now()->toDateString() }}" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"></label>
                <div class="flex items-end"><button class="rounded-lg px-4 py-3 text-sm font-semibold" style="background:#F5A524;color:#16130B">Save access</button></div>
            </form>
            <div class="divide-y divide-line">@foreach($members as $member)@if($grant=$grants->get($member->id))<div class="py-2 flex flex-wrap justify-between gap-2 text-sm"><span>{{ $member->full_name }}</span><span class="text-fg-muted">{{ ucfirst($grant->source) }} · {{ $grant->ends_on }} · {{ $grant->ends_on >= now()->toDateString() ? 'Active' : 'Expired' }}</span></div>@endif @endforeach</div>
        </section>
    </div>
</x-app-layout>
