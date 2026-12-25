<x-app-layout header="Member notifications">
    @php $ready = \App\Services\MemberPush::ready(); @endphp
    @php
        $directory = $members->map(fn ($person) => [
            'id' => (string) $person->id,
            'branch' => (string) $person->branch_id,
            'name' => $person->full_name,
            'code' => $person->member_code,
        ])->values();
    @endphp
    <style>
        .alerts-ui {
            --edge: color-mix(in srgb,currentColor 15%,transparent);
            --wash: color-mix(in srgb,currentColor 5%,transparent);
            --accent: #db3543;
            accent-color: var(--accent);
            font-size: 14px;
        }
        .alerts-ui :is(nav,article,.panel,.divider) { border-color: var(--edge) }
        .alerts-ui .compose > * { min-width:0 }
        .alerts-ui .compose { display:grid; grid-template-columns:minmax(0,1.55fr) minmax(320px,1fr); gap:24px; align-items:start }
        .alerts-ui .panel { padding:24px; border:1px solid var(--edge); border-radius:16px; background:color-mix(in srgb,currentColor 2%,transparent) }
        .alerts-ui fieldset { min-width:0; display:grid; gap:18px; grid-template-columns:minmax(0,1fr) }
        .alerts-ui .pair { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px }
        .alerts-ui label { font-weight:500; min-width:0 }
        .alerts-ui :is(select,textarea,input:not([type=checkbox],[type=radio],[type=hidden])) {
            width:100%; min-height:44px; padding:10px 12px; margin-top:6px; font:inherit; font-weight:400;
            color:inherit; background-color:var(--wash); border:1px solid var(--edge); border-radius:9px;
        }
        .alerts-ui select { padding-right:32px }
        .alerts-ui option { background:Canvas; color:CanvasText }
        .alerts-ui :focus-visible { outline:2px solid var(--accent); outline-offset:2px }
        .alerts-ui h2 { font-size:17px; font-weight:650; letter-spacing:-.02em }
        .alerts-ui .divider { border-top:1px solid var(--edge); padding-top:20px; margin-top:4px }
        .alerts-ui .line { display:flex; align-items:center; justify-content:space-between; gap:8px }
        .alerts-ui small { font-size:12px; opacity:.72; font-weight:400 }
        .alerts-ui .results { max-height:245px; overflow:auto; border:1px solid var(--edge); border-radius:10px; margin-top:10px }
        .alerts-ui .person { display:flex; align-items:center; gap:12px; padding:12px; cursor:pointer; min-height:52px }
        .alerts-ui .person + .person { border-top:1px solid var(--edge) }
        .alerts-ui .person:hover,.alerts-ui .choice label:hover { background:var(--wash) }
        .alerts-ui .person:has(:checked),.alerts-ui .chip { background:rgba(219,53,67,.10) }
        .alerts-ui .person span { overflow-wrap:anywhere }
        .alerts-ui .person small { margin-left:auto }
        .alerts-ui .chips { display:flex; flex-wrap:wrap; gap:6px; max-height:135px; overflow:auto }
        .alerts-ui .chip { padding:6px 10px; border-radius:8px; font-size:13px; text-align:left }
        .alerts-ui .choice label { flex:1; display:flex; align-items:center; gap:9px; padding:12px; border:1px solid var(--edge); border-radius:9px; cursor:pointer }
        .alerts-ui .choice label:has(:checked) { border-color:var(--accent) }
        .alerts-ui .choice label:has(:disabled),.alerts-ui button:disabled { opacity:.55; cursor:not-allowed }
        .alerts-ui input:is([type=checkbox],[type=radio]) { width:17px; height:17px; flex:none; color:var(--accent) }
        .alerts-ui input[type=file] { border-style:dashed }
        .alerts-ui ::file-selector-button { background:transparent; color:inherit; font-weight:600; border:0; margin-right:12px }
        .alerts-ui button[type=submit],.alerts-ui aside button { width:100%; background:#c82030 }
        .alerts-ui aside { position:sticky; top:85px; max-height:calc(100dvh - 100px); overflow-y:auto; overflow-wrap:anywhere }
        @media(max-width:900px) {
            .alerts-ui .compose { grid-template-columns:minmax(0,1fr) }
            .alerts-ui aside { position:static; max-height:none; overflow:visible }
            .alerts-ui .panel { padding:16px }
        }
        @media(max-width:540px) {
            .alerts-ui .pair { grid-template-columns:minmax(0,1fr) }
            .alerts-ui .choice { flex-direction:column; gap:8px }
            .alerts-ui :is(input,textarea,select) { font-size:16px!important }
        }
    </style>
    <main class="alerts-ui max-w-6xl mx-auto p-4 space-y-5" x-data="{
        mode:@js($mode), title:'', body:'', group:'specific', branch:'', timing:'now', inbox:true, push:@js($ready),
        review:null, error:'', busy:false, image:'',
        directory:@js($directory), chosen:[], query:'', limit:30,
        get portalCount() {
            return this.directory.filter(person => !this.branch || person.branch === this.branch).length;
        },
        get matches() {
            const term = this.query.trim().toLowerCase();
            return this.directory.filter(person => (!this.branch || person.branch === this.branch)
                && (person.name + ' ' + person.code).toLowerCase().includes(term));
        },
        resetMembers() {
            this.chosen = [];
            this.query = '';
            this.limit = 30;
            this.review = null;
            this.error = '';
        },
        toggle(person) {
            this.review = null;
            this.error = '';
            if (this.chosen.some(item => item.id === person.id)) {
                this.chosen = this.chosen.filter(item => item.id !== person.id);
            } else if (this.chosen.length < 200) {
                this.chosen.push(person);
            }
        },
        async preview() {
            this.busy=true; this.error='';
            const data=new FormData(this.$refs.form);
            data.set('preview','1');
            try {
                const res=await fetch(this.$refs.form.action,{method:'POST',headers:{Accept:'application/json'},body:data});
                const result=await res.json();
                if(!res.ok) throw Error(result.message || 'Check your audience and timing.');
                this.review=result;
                this.$nextTick(() => this.$refs.summary.focus());
            } catch (error) { this.error=error.message; }
            finally { this.busy=false; }
        }
    }">
        <h1 class="text-2xl font-bold">Member notifications</h1>
        @if(session('saved'))<p role="status">{{ session('saved') }}</p>@endif
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <nav class="flex flex-wrap gap-5 border-b">
            @foreach(['Compose','Scheduled','History','Automatic reminders'] as $tab)
                @if(in_array($tab, ['History','Scheduled']))
                    <a href="{{ route('gym.alerts', ['view'=>$tab]) }}" class="py-3 text-sm font-semibold" :class="mode===@js($tab) && 'border-b-2 border-red-500'">{{ $tab }}</a>
                @else
                    <button class="py-3 text-sm font-semibold" :class="mode===@js($tab) && 'border-b-2 border-red-500'" @click="mode=@js($tab)">{{ $tab }}</button>
                @endif
            @endforeach
        </nav>
        <section x-show="mode==='Compose'" x-cloak class="compose">
            <form x-ref="form" class="panel space-y-4" method="POST" action="{{ route('gym.alerts.publish') }}" enctype="multipart/form-data"
                @input="review=null" @change="review=null" @submit.prevent="if (!busy) preview()">
                @csrf
                <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <fieldset :disabled="busy">
                    <div>
                        <h2>Recipients</h2>
                        <small aria-live="polite" x-text="'Portal access enabled · ' + portalCount + (portalCount === 1 ? ' member' : ' members')"></small>
                        <p class="text-sm mt-1">Only members with portal access enabled can receive announcements.</p>
                    </div>
                    <div class="pair">
                        <label>Branch
                            <select name="branch" x-model="branch" @change="resetMembers()" class="w-full mt-1 rounded-lg">
                                <option value="">All branches</option>
                                @foreach($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Audience
                            <select name="audience" x-model="group" @change="resetMembers()" class="w-full mt-1 rounded-lg">
                                @foreach(\App\Services\MemberAlerts::GROUPS as $key=>$label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div x-show="group==='specific'" x-cloak>
                        <div class="line">
                            <label for="recipient-search">Members · <span aria-live="polite" x-text="chosen.length + ' selected'"></span></label>
                            <button type="button" x-show="chosen.length" class="underline text-xs" @click="resetMembers()">Clear all</button>
                        </div>
                        <input id="recipient-search" type="search" autocomplete="off" placeholder="Search by name or member ID"
                            x-model="query" @keydown.enter.prevent @input="limit=30; $refs.results.scrollTop=0">
                        <div class="chips mt-2" x-show="chosen.length">
                            <template x-for="person in chosen" :key="person.id">
                                <button type="button" class="chip" @click="toggle(person)" :aria-label="'Remove ' + person.name + ' ' + person.code">
                                    <span x-text="person.name"></span> <small x-text="person.code"></small> ×
                                </button>
                            </template>
                        </div>
                        <template x-for="person in chosen" :key="person.id">
                            <input type="hidden" name="selected[]" :value="person.id" :disabled="group!=='specific'">
                        </template>
                        <p x-show="chosen.length===200">200 members selected. Remove one to add another.</p>
                        <div class="results" x-ref="results" role="group" aria-label="Matching members">
                            <template x-for="person in matches.slice(0,limit)" :key="person.id">
                                <label class="person">
                                    <input type="checkbox" :checked="chosen.some(item => item.id===person.id)"
                                        :disabled="chosen.length===200 && !chosen.some(item => item.id===person.id)" @change="toggle(person)">
                                    <span x-text="person.name"></span>
                                    <small x-text="person.code"></small>
                                </label>
                            </template>
                            <button type="button" class="w-full py-3 underline" x-show="matches.length>limit" @click="limit+=30">Show more members</button>
                            <p class="p-4 text-center" x-show="!matches.length">No matching members. Check the branch or enable portal access in the member profile.</p>
                        </div>
                    </div>
                    <h2 class="divider">Announcement</h2>
                    <label class="block">Category
                        <select name="category" class="block mt-1 w-full rounded-lg"><option value="announcement">Gym announcement</option><option value="offer">Offer</option></select>
                    </label>
                    <label class="block">Title <small x-text="title.length + '/70'"></small><input placeholder="Enter a short title" required maxlength="70" name="title" class="block w-full rounded-lg mt-1" x-model="title"></label>
                    <label class="block">Message <small x-text="body.length + '/240'"></small><textarea placeholder="Write your message…" required maxlength="240" rows="4" name="body" class="block w-full rounded-lg mt-1" x-model="body"
                        @input="$el.style.height='auto'; $el.style.height=($el.scrollHeight + 2)+'px'"></textarea></label>
                    <label class="block text-sm">Public image (optional, up to 2 MB)
                        <input type="file" name="image" class="block mt-2 max-w-full" accept="image/png,image/jpeg,image/webp" @change="if (image) URL.revokeObjectURL(image); image=$event.target.files.length ? URL.createObjectURL($event.target.files[0]) : ''">
                    </label>
                    <h2 class="divider">Delivery</h2>
                    <div class="choice flex gap-4">
                        <label><input type="checkbox" name="inbox" value="1" x-model="inbox"> In-app</label>
                        <label><input type="checkbox" name="push" value="1" x-model="push" @disabled(!$ready)> Push notification</label>
                    </div>
                    @unless($ready)<p class="text-sm">Web Push setup is pending. In-app delivery is available.</p>@endunless
                    <div class="choice flex gap-4">
                        <label><input name="timing" type="radio" value="now" x-model="timing"> Send now</label>
                        <label><input name="timing" type="radio" value="later" x-model="timing"> Schedule</label>
                    </div>
                    <label x-show="timing==='later'" class="block">Delivery time ({{ $zone }})
                        <input type="datetime-local" name="schedule" class="block rounded-lg mt-1" :required="timing==='later'" :disabled="timing!=='later'">
                    </label>
                </fieldset>
                <p role="alert" x-text="error"></p>
                <button type="submit" :disabled="busy || !(inbox || push) || (group==='specific' && !chosen.length)" class="rounded-lg bg-red-600 text-white font-semibold px-4 py-3" x-text="busy ? 'Checking recipients…' : 'Review announcement'">Review announcement</button>
            </form>
            <aside class="space-y-4">
                <div class="panel space-y-3">
                    <h2 class="font-semibold">Live preview</h2>
                    @include('app.alerts.card', ['live'=>true, 'gymName'=>$gym->name, 'announcement'=>null])
                    <div class="line divider">
                        <small>Audience</small>
                        <strong x-text="group==='specific' ? chosen.length + (chosen.length===1 ? ' member' : ' members') : @js(\App\Services\MemberAlerts::GROUPS)[group]"></strong>
                    </div>
                    <p x-show="group==='specific' && !chosen.length">Select at least one member to continue.</p>
                </div>
                <div x-ref="summary" tabindex="-1" x-show="review" x-cloak class="panel space-y-3" role="status" style="scroll-margin-top:100px">
                    <h2 class="font-semibold">Estimated audience</h2>
                    <p x-show="inbox">In-app · <span x-text="review?.inbox"></span> members</p>
                    <p x-show="push">Push enabled · <span x-text="review?.push"></span> members</p>
                    <p class="text-sm">Eligibility is checked again at delivery.</p>
                    <button type="button" :disabled="busy || !(inbox && review?.inbox || push && review?.push)" class="px-4 py-3 rounded-lg bg-red-600 text-white font-semibold"
                        @click="const field=document.createElement('input'); field.type='hidden'; field.name='confirmed'; field.value='1'; $refs.form.append(field); $refs.form.submit()"
                        x-text="timing==='later' ? 'Confirm schedule' : 'Confirm send'"></button>
                </div>
            </aside>
        </section>
        <section x-show="mode==='History'||mode==='Scheduled'" x-cloak class="space-y-3">
            @forelse($history as $row)
                @php
                    $total = $counts->get($row->id)?->total ?? 0;
                    $pending = $row->state === 'scheduled' && $row->due <= time();
                    $status = match (true) {
                        (bool) $row->delivery_error => 'Failed',
                        $pending => $row->cursor ? 'Partially processed' : 'Pending',
                        $row->state === 'scheduled' => 'Scheduled',
                        !$total => 'No eligible recipients',
                        (bool) $row->inbox => 'Sent in-app',
                        default => 'Push only · see job counts',
                    };
                @endphp
                <article class="p-4 rounded-xl border space-y-2">
                    <strong>{{ $row->title }}</strong>
                    <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $row->body }}</p>
                    <p class="text-sm">{{ \Carbon\CarbonImmutable::createFromTimestamp($row->due,$zone)->format('d M Y, g:i A') }} · {{ $row->audience }} · {{ $status }}</p>
                    <p class="text-sm">Recipients {{ $counts->get($row->id)?->total ?? 0 }} · Read {{ $counts->get($row->id)?->opened ?? 0 }}
                        @foreach($delivery->get($row->id,[]) as $result)
                            · Push {{ $result->state }} {{ $result->total }}
                        @endforeach
                    </p>
                    @if($row->delivery_error)
                        <p role="alert">{{ $row->delivery_error }}</p>
                    @elseif($pending && $row->due < time() - 120)
                        <p>Delivery is overdue. Check the scheduler or continue manually.</p>
                    @endif
                    @if($pending)
                        <form method="POST" action="{{ route('gym.alerts.retry', $row->id) }}">
                            @csrf
                            <button class="rounded-lg px-4 py-3 text-white font-semibold" type="submit">
                                {{ $row->delivery_error ? 'Retry delivery' : ($row->cursor ? 'Continue delivery' : 'Send now') }}
                            </button>
                        </form>
                    @endif
                </article>
            @empty
                <p>No announcements yet.</p>
            @endforelse
            {{ $history->links() }}
        </section>
        <section x-show="mode==='Automatic reminders'" x-cloak class="space-y-4">
            <h2 class="font-semibold">Automatic reminders · {{ $zone }}</h2>
            @foreach(['Membership'=>'7, 3 and 1 day before expiry, then the following day','Outstanding balance'=>'Every three days while unpaid','Personal training'=>'30 minutes before a scheduled session','Workouts and diet'=>'When a new plan is assigned','Measurements'=>'When a report is recorded'] as $name=>$timing)
                <div class="border-b py-3"><strong>{{ $name }}</strong><p>{{ $timing }}</p></div>
            @endforeach
        </section>
    </main>
</x-app-layout>
