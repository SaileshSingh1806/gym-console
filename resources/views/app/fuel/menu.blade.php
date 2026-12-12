<x-app-layout header="Fuel Bar">
    <div class="max-w-xl mx-auto space-y-5 member-text-fg" x-data="fuelMenu(@js($items->map(fn($item)=>['id'=>$item->id,'name'=>$item->name,'category'=>$item->category,'price'=>$item->price_paise,'stock'=>filled($item->portion_label)?$item->stock:0,'portion'=>$item->portion_label,'weight'=>$item->serving_weight])->values()), @js(route('app.portal.fuel.checkout')), @js($pickupDates))">
        <div class="flex items-center justify-between gap-3">
            <a class="min-h-11 flex items-center member-text-accent" href="{{ route('app.portal') }}">← Home</a>
            <a class="min-h-11 flex items-center member-text-accent" href="{{ route('app.portal.fuel.orders') }}">My orders</a>
        </div>
        <section class="rounded-2xl border member-border-line member-bg-surface p-5 space-y-2">
            <p class="text-xs font-semibold tracking-widest member-text-accent">FUEL BAR</p>
            <h1 class="text-3xl font-semibold tracking-tight">Eat well. Train better.</h1>
            <p class="text-sm member-text-muted">Freshly prepared · Pickup at {{ $member->branch?->name ?? $tenant->name }}</p>
            <p class="text-xs member-text-muted">Refuel. Recover. Repeat.</p>
        </section>
        @if(!$paymentReady)
            <p class="rounded-xl border member-border-line p-3 text-sm member-text-muted">Online ordering is not configured for this gym yet.</p>
        @else
            <p class="rounded-xl border member-border-line p-3 text-sm member-text-muted">Preview checkout · No real payment will be collected.</p>
        @endif
        <section class="rounded-2xl border member-border-line member-bg-surface p-4 space-y-3">
            <h2 class="font-semibold">Choose pickup date</h2>
            <div class="grid grid-cols-4 gap-2" role="group" aria-label="Pickup date">
                @foreach($pickupDates as $index => $date)
                    <button type="button" @click="pickupDate = @js($date)" :aria-pressed="pickupDate === @js($date)" :class="pickupDate === @js($date) ? 'member-bg-brand member-text-on-brand' : 'member-bg-raised member-text-fg'" class="rounded-xl border member-border-line p-2 text-center min-h-20">
                        <span class="block text-xs">{{ $index === 0 ? 'Today' : ($index === 1 ? 'Tomorrow' : \Carbon\Carbon::parse($date)->format('D')) }}</span>
                        <span class="block text-xl font-semibold">{{ \Carbon\Carbon::parse($date)->format('d') }}</span>
                        <span class="block text-xs">{{ \Carbon\Carbon::parse($date)->format('M') }}</span>
                    </button>
                @endforeach
            </div>
            <p class="text-xs member-text-muted">Reserve your food for collection at the gym.</p>
        </section>
        <template x-if="!showCart">
            <div class="space-y-4">
                <input type="search" x-model="search" placeholder="Search food or drinks" aria-label="Search menu" class="w-full min-h-12 rounded-xl border member-border-line member-bg-surface member-text-fg px-4 text-base">
                <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Food categories">
                    <template x-for="c in categories" :key="c"><button type="button" @click="category=c" :aria-pressed="category===c" :class="category===c?'member-bg-brand member-text-on-brand':'member-bg-surface member-text-muted'" class="min-h-11 px-4 shrink-0 rounded-full border member-border-line text-sm font-medium" x-text="c"></button></template>
                </div>
                <h2 class="text-lg font-semibold">Fresh from the kitchen</h2>
                @forelse($items as $item)
                    <article x-show="visible({{ $item->id }})" class="flex gap-3 items-start rounded-2xl border member-border-line member-bg-surface p-4">
                        <div class="flex-1 min-w-0 space-y-2">
                            <p class="text-xs font-semibold member-text-accent">{{ ['veg'=>'VEG','non_veg'=>'NON-VEG','egg'=>'EGG'][$item->dietary_type] ?? '' }}</p>
                            <h3 class="text-base font-semibold break-words">{{ $item->name }}</h3>
                            <p class="text-sm member-text-muted break-words">{{ $item->description }}</p>
                            @if(filled($item->portion_label))
                            <p class="text-sm font-medium member-text-fg">{{ $item->portion_label }} @if($item->serving_weight) · {{ number_format($item->serving_weight, 0) }} g @endif</p>
                            @endif
                            @if($item->nutrition_verified)
                            <div class="grid grid-cols-2 gap-1 text-xs member-text-muted">
                                @foreach(['calories'=>'kcal','protein'=>'g protein','carbs'=>'g carbs','fat'=>'g fat','fiber'=>'g fiber'] as $key=>$unit)
                                    @if($item->$key !== null)<span class="rounded-md member-bg-raised px-2 py-1">{{ rtrim(rtrim(number_format($item->$key,2,'.',''),'0'),'.') }} {{ $unit }}</span>@endif
                                @endforeach
                            </div>
                            <p class="text-xs member-text-muted">Nutrition per serving · estimated</p>
                            @endif
                            <details class="text-xs member-text-muted"><summary class="cursor-pointer py-1">Ingredients &amp; allergens</summary><p class="mt-1">{{ $item->description }}</p><p class="mt-1">{{ $item->allergens ?: 'Ask the kitchen about allergens.' }}</p></details>
                            <p class="text-lg font-semibold">₹{{ number_format($item->price_paise/100,2) }}</p>
                        </div>
                        <div class="w-28 sm:w-32 shrink-0 space-y-2">
                            @if($item->photo_path)
                                <img loading="lazy" src="{{ asset('storage/'.$item->photo_path) }}" alt="{{ $item->name }}" class="w-full aspect-square rounded-xl object-cover">
                            @else
                                <div class="w-full aspect-square rounded-xl member-bg-raised flex items-center justify-center member-text-muted text-xs">Photo unavailable</div>
                            @endif
                            @if($item->stock > 0 && filled($item->portion_label))
                                <button x-show="qty({{ $item->id }})===0" type="button" @click="change({{ $item->id }},1)" class="min-h-11 w-full flex items-center justify-center gap-2 rounded-xl member-bg-brand member-text-on-brand font-semibold">ADD <span aria-hidden="true">+</span></button>
                                <div x-show="qty({{ $item->id }})>0" x-cloak class="flex items-center justify-between rounded-xl border member-border-line member-bg-raised">
                                    <button type="button" class="min-h-11 min-w-9 member-text-accent font-semibold" aria-label="Remove {{ $item->name }}" @click="change({{ $item->id }},-1)">−</button>
                                    <span class="text-sm font-semibold" x-text="qty({{ $item->id }})"></span>
                                    <button type="button" class="min-h-11 min-w-9 member-text-accent font-semibold" aria-label="Add {{ $item->name }}" @click="change({{ $item->id }},1)">+</button>
                                </div>
                            @else
                                <p class="text-center text-xs member-text-muted">{{ $item->stock <= 0 ? 'Sold out' : 'Portion details pending' }}</p>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="p-6 text-center member-text-muted">The menu is coming soon.</p>
                @endforelse
                <button x-show="count>0" type="button" @click="showCart=true;window.scrollTo(0,0)" class="w-full min-h-14 rounded-xl member-bg-brand member-text-on-brand font-semibold flex items-center justify-between px-4"><span x-text="count+' items · ₹'+money(total)"></span><span>View bag →</span></button>
            </div>
        </template>
        <template x-if="showCart">
            <section class="space-y-4">
                <div class="flex items-center justify-between"><h2 class="text-2xl font-semibold">Your bag</h2><button type="button" @click="showCart=false" class="min-h-11 member-text-accent">Add more</button></div>
                <div class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3">
                    <template x-for="item in selectedItems" :key="item.id">
                        <div class="flex items-center justify-between gap-2 border-b member-border-line pb-2"><div class="flex-1 min-w-0"><p class="font-semibold break-words" x-text="item.name"></p><p class="text-xs member-text-muted" x-text="item.portion + (item.weight ? ' · '+(Number(item.weight)*qty(item.id))+' g total' : '')"></p><p class="text-sm member-text-muted" x-text="'₹'+money(item.price*qty(item.id))"></p></div><button type="button" class="min-h-11 min-w-9 member-text-accent" @click="change(item.id,-1)">−</button><span x-text="qty(item.id)"></span><button type="button" class="min-h-11 min-w-9 member-text-accent" @click="change(item.id,1)">+</button></div>
                    </template>
                    <p x-show="count===0" class="member-text-muted">Your bag is empty.</p>
                </div>
                <fieldset class="rounded-xl border member-border-line member-bg-surface p-4 space-y-3"><legend class="text-sm font-semibold">Pickup preference</legend><label class="flex items-center gap-2"><input type="radio" x-model="pickup" value="asap"> Prepare for pickup</label><label class="flex items-center gap-2"><input type="radio" x-model="pickup" value="after"> Pickup after workout</label></fieldset>
                <label class="block text-sm font-semibold">Preparation instructions<textarea maxlength="500" x-model="note" placeholder="E.g. No salt, extra black pepper" class="block w-full mt-2 rounded-xl border member-border-line member-bg-surface member-text-fg p-3"></textarea></label>
                <div class="rounded-xl border member-border-line member-bg-surface p-4 space-y-2"><div class="flex justify-between"><span>Item total</span><span x-text="'₹'+money(total)"></span></div><div class="flex justify-between text-sm member-text-muted"><span>Pickup fee</span><span>Free</span></div><div class="flex justify-between border-t member-border-line pt-3 font-semibold text-lg"><span>To pay</span><span x-text="'₹'+money(total)"></span></div></div>
                <button type="button" @click="checkout()" :disabled="busy||count===0||!@js($paymentReady)" class="w-full min-h-12 rounded-xl member-bg-brand member-text-on-brand font-semibold disabled:opacity-50" x-text="busy?'Please wait…':'Pay ₹'+money(total)"></button>
            </section>
        </template>
        <p role="alert" x-show="error" x-text="error" class="text-sm text-rose-400"></p>
    </div>
    @include('app.fuel.checkout-script')
    <script>
    function fuelMenu(items, checkoutUrl, dates) {
        return {
            items, search:'', category:'All', basket:{}, showCart:false, pickup:'asap', pickupDate:dates[0], note:'', busy:false, error:'',
            get categories(){ return ['All',...new Set(this.items.map(i=>i.category))]; },
            get selectedItems(){ return this.items.filter(i=>this.qty(i.id)>0); },
            get count(){ return this.selectedItems.reduce((sum,i)=>sum+this.qty(i.id),0); },
            get total(){ return this.selectedItems.reduce((sum,i)=>sum+i.price*this.qty(i.id),0); },
            qty(id){return this.basket[id]||0;},
            money(value){return (value/100).toFixed(2);},
            visible(id){const i=this.items.find(i=>i.id===id);return i && (this.category==='All'||this.category===i.category)&&i.name.toLowerCase().includes(this.search.trim().toLowerCase());},
            change(id,n){const i=this.items.find(i=>i.id===id);if(i)this.basket={...this.basket,[id]:Math.max(0,Math.min(i.stock,20,this.qty(id)+n))};},
            async checkout(){if(this.busy||!this.count)return;this.busy=true;this.error='';try{await window.fuelCheckout(checkoutUrl,{items:this.selectedItems.map(i=>({id:i.id,qty:this.qty(i.id)})),pickup:this.pickup,pickup_date:this.pickupDate,note:this.note});}catch(e){this.error=e.message;}finally{this.busy=false;}}
        };
    }
    </script>
</x-app-layout>
