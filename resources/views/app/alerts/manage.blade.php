<x-app-layout header="Member notifications">
    @php $ready = \App\Services\MemberPush::ready(); @endphp
    <main class="max-w-6xl mx-auto p-4 space-y-5" x-data="{
        mode:'Compose', title:'', body:'', group:'active', branch:'', timing:'now', inbox:true, push:@js($ready),
        review:null, error:'', busy:false, image:'',
        async preview() {
            this.busy=true; this.error='';
            const data=new FormData(this.$refs.form);
            data.set('preview','1');
            try {
                const res=await fetch(this.$refs.form.action,{method:'POST',headers:{Accept:'application/json'},body:data});
                const result=await res.json();
                if(!res.ok) throw Error(result.message || 'Check your audience and timing.');
                this.review=result;
            } catch (error) { this.error=error.message; }
            finally { this.busy=false; }
        }
    }">
        <h1 class="text-2xl font-bold">Member notifications</h1>
        @if(session('saved'))<p role="status">{{ session('saved') }}</p>@endif
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <nav class="flex flex-wrap gap-5 border-b">
            @foreach(['Compose','Scheduled','History','Automatic reminders'] as $mode)
                <button class="py-3 text-sm font-semibold" :class="mode===@js($mode) && 'border-b-2 border-red-500'" @click="mode=@js($mode)">{{ $mode }}</button>
            @endforeach
        </nav>
        <section x-show="mode==='Compose'" class="grid lg:grid-cols-2 gap-5">
            <form x-ref="form" class="rounded-xl border p-5 space-y-4" method="POST" action="{{ route('gym.alerts.publish') }}" enctype="multipart/form-data"
                @input="review=null" @change="review=null" @submit.prevent="if (!busy) preview()">
                @csrf
                <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <h2 class="text-lg font-semibold">New announcement</h2>
                <fieldset class="space-y-4" :disabled="busy">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <label>Branch
                            <select name="branch" x-model="branch" class="w-full mt-1 rounded-lg">
                                <option value="">All branches</option>
                                @foreach($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Audience
                            <select name="audience" x-model="group" class="w-full mt-1 rounded-lg">
                                @foreach(\App\Services\MemberAlerts::GROUPS as $key=>$label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label x-show="group==='specific'" class="block">Members
                        <select multiple name="selected[]" class="w-full rounded-lg" :disabled="group!=='specific'" :required="group==='specific'">
                            @foreach($members as $person)
                                <option value="{{ $person->id }}" :disabled="branch && branch!='{{ (int)$person->branch_id }}'">{{ $person->member_code }} · {{ $person->full_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">Category
                        <select name="category" class="block mt-1 w-full rounded-lg"><option value="announcement">Gym announcement</option><option value="offer">Offer</option></select>
                    </label>
                    <label class="block">Title<input required maxlength="70" name="title" class="block w-full rounded-lg mt-1" x-model="title"></label>
                    <label class="block">Message<textarea required maxlength="240" rows="4" name="body" class="block w-full rounded-lg mt-1" x-model="body"></textarea></label>
                    <label class="block text-sm">Public image (optional, up to 2 MB)
                        <input type="file" name="image" class="block mt-2 max-w-full" accept="image/png,image/jpeg,image/webp" @change="image=$event.target.files.length ? URL.createObjectURL($event.target.files[0]) : ''">
                    </label>
                    <div class="flex flex-wrap gap-4">
                        <label><input type="checkbox" name="inbox" value="1" x-model="inbox"> In-app</label>
                        <label><input type="checkbox" name="push" value="1" x-model="push" @disabled(!$ready)> Push notification</label>
                    </div>
                    @unless($ready)<p class="text-sm">Web Push setup is pending. In-app delivery is available.</p>@endunless
                    <div class="flex gap-4">
                        <label><input name="timing" type="radio" value="now" x-model="timing"> Send now</label>
                        <label><input name="timing" type="radio" value="later" x-model="timing"> Schedule</label>
                    </div>
                    <label x-show="timing==='later'" class="block">Delivery time ({{ $zone }})
                        <input type="datetime-local" name="schedule" class="block rounded-lg mt-1" :required="timing==='later'" :disabled="timing!=='later'">
                    </label>
                </fieldset>
                <p role="alert" x-text="error"></p>
                <button type="submit" :disabled="busy || !(inbox || push)" class="rounded-lg bg-red-600 text-white font-semibold px-4 py-3">Review announcement</button>
            </form>
            <aside class="space-y-4">
                <div class="rounded-xl border p-5 space-y-3">
                    <h2 class="font-semibold">Notification preview</h2>
                    <div class="rounded-xl p-4 bg-zinc-800 text-white break-words">
                        <p class="text-xs uppercase">{{ $gym->name }}</p>
                        <strong class="block mt-2" x-text="title || 'Announcement title'"></strong>
                        <p class="text-sm" x-text="body || 'Your message will appear here.'"></p>
                        <template x-if="image"><img :src="image" class="rounded-xl w-full mt-2" alt="Preview"></template>
                    </div>
                </div>
                <div x-show="review" x-cloak class="rounded-xl border p-5 space-y-3" role="status">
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
                <article x-show="mode===@js($row->state==='scheduled'?'Scheduled':'History')" class="p-4 rounded-xl border space-y-2">
                    <strong>{{ $row->title }}</strong>
                    <p>{{ $row->body }}</p>
                    <p class="text-sm">{{ \Carbon\CarbonImmutable::createFromTimestamp($row->due,$zone)->format('d M Y, g:i A') }} · {{ $row->audience }} · {{ $row->state }}</p>
                    <p class="text-sm">Recipients {{ $counts->get($row->id)?->total ?? 0 }} · Read {{ $counts->get($row->id)?->opened ?? 0 }}
                        @foreach($delivery->get($row->id,[]) as $result)
                            · Push {{ $result->state }} {{ $result->total }}
                        @endforeach
                    </p>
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
