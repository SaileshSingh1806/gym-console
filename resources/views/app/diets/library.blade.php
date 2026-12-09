<x-app-layout header="Nutrition Library">
    <div class="max-w-5xl mx-auto space-y-6 pb-24">
        <a href="{{ route('app.diets.index') }}" class="text-sm text-fg-muted">← Diet Plans</a>
        <div><h1 class="text-2xl font-semibold text-fg">Nutrition Library</h1><p class="text-sm text-fg-muted mt-1">Publish reusable meal plans for your members and manage personalized nutrition access.</p></div>
        @if(session('success'))<p role="status" class="text-sm text-success">{{ session('success') }}</p>@endif
        @if($errors->any())<div class="text-sm text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-fg">General Diet Plans</h2>
            <p class="text-sm text-fg-muted">Choose an existing meal template with meals. Publish only plans reviewed by your nutrition professional. Select Not published to remove a plan from the library.</p>
            <div class="grid gap-3 md:grid-cols-3">
            @foreach(['weight_loss'=>'Weight Loss','weight_gain'=>'Weight Gain','muscle_gain'=>'Muscle Gain'] as $goal=>$label)
                <div class="rounded-xl border border-line bg-surface p-4 space-y-4"><h3 class="font-semibold text-fg">{{ $label }}</h3>
                @foreach(['veg'=>'Vegetarian','nonveg'=>'Non-Vegetarian'] as $preference=>$food)
                    <form method="POST" action="{{ route('nutrition-library.publish') }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="goal" value="{{ $goal }}"><input type="hidden" name="preference" value="{{ $preference }}">
                        <label class="block text-sm text-fg">{{ $food }}
                            <select name="diet_plan_id" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-sm text-fg"><option value="">Not published</option>
                            @foreach($templates as $template)<option value="{{ $template->id }}" @selected((int)($slots->get($goal.':'.$preference)?->diet_plan_id ?? 0)===$template->id)>{{ $template->title }}</option>@endforeach
                            </select>
                        </label>
                        <button class="rounded-lg px-3 py-2 text-sm font-semibold" style="background:#F5A524;color:#16130B">Save</button>
                    </form>
                @endforeach
                </div>
            @endforeach
            </div>
        </section>
        <section class="rounded-xl border border-line bg-surface p-4 space-y-4">
            <h2 class="text-lg font-semibold text-fg">Personalized Nutrition Access</h2>
            <p class="text-sm text-fg-muted">Active PT packages qualify automatically. For separately paid or complimentary diet services, record an access expiry after verifying payment or approval. Existing assigned plans remain available as history.</p>
            <form method="POST" action="{{ route('nutrition-library.grant') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm text-fg">Member<select required name="member_id" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"><option value="">Select member</option>@foreach($members as $member)<option value="{{ $member->id }}">{{ $member->full_name }} · {{ $member->member_code }}</option>@endforeach</select></label>
                <label class="text-sm text-fg">Access type<select name="source" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"><option value="paid">Paid nutrition service</option><option value="complimentary">Complimentary</option><option value="revoke">Revoke separate access</option></select></label>
                <label class="text-sm text-fg">Valid through<input type="date" name="ends_on" min="{{ now()->toDateString() }}" class="mt-1 w-full rounded-lg border border-line bg-surface p-2 text-fg"></label>
                <div class="flex items-end"><button class="rounded-lg px-4 py-3 text-sm font-semibold" style="background:#F5A524;color:#16130B">Save access</button></div>
            </form>
            <div class="divide-y divide-line">@foreach($members as $member)@if($grant=$grants->get($member->id))<div class="py-2 flex flex-wrap justify-between gap-2 text-sm"><span>{{ $member->full_name }}</span><span class="text-fg-muted">{{ ucfirst($grant->source) }} · {{ $grant->ends_on }} · {{ $grant->ends_on >= now()->toDateString() ? 'Active' : 'Expired' }}</span></div>@endif @endforeach</div>
        </section>
    </div>
</x-app-layout>
