@php
    $gym = \App\Services\TenantContext::getTenant() ?? auth()->user()->tenant;
    $catalog = \App\Services\CrmJourney::directory($gym->id);
    $options = [
        'instagram'=>['Sponsored ad','Organic reel','Story','Influencer reel'],
        'facebook'=>['Ad','Post','Reel'], 'google'=>['Maps','Search','Ads'],
        'member_referral'=>[], 'referral'=>['Friend','Family'], 'influencer'=>['Reel','Story','Event'],
        'outdoor'=>['Hoarding','Banner','Poster','Pamphlet'], 'signboard'=>['Passing by','Nearby resident'],
        'whatsapp'=>['Status','Group','Forward'], 'society'=>[], 'corporate'=>[], 'event'=>[],
        'website'=>[], 'walk_in'=>[], 'phone'=>[], 'expired_list'=>[], 'other'=>[],
    ];
    $sources = collect(array_keys($options))->mapWithKeys(fn ($key)=>[$key=>ucwords(str_replace('_',' ',$key))])->all();
    $sources['member_referral'] = 'Existing member referral';
    $sources['referral'] = 'Friends / family';
    foreach ($catalog->get('source',[]) as $item) $sources['custom_'.$item->id] = $item->name;
    $source = $filter ? request('source') : old('source',$record?->source ?? 'other');
    if ($source && !isset($sources[$source]) && $source !== 'all') $sources[$source]=$source;
    $input = 'mt-1 w-full rounded-lg border border-line bg-raised text-fg px-3 py-2 text-xs';
@endphp
@if($filter)
    <select name="source" aria-label="Source" onchange="this.form.submit()" class="rounded-lg bg-raised text-xs border-line">
        <option value="all">All sources</option>
        @foreach($sources as $value=>$label)
            <option value="{{ $value }}" @selected($value===$source)>{{ $label }}</option>
        @endforeach
    </select>
@else
    @php
        $meta = old('acq',$record?->acquisition ?? []);
        $when = ($record?->enquired_at ?? now())->copy()->tz($gym->timezone ?: config('app.timezone'))->format('Y-m-d\TH:i');
        $ref = $record?->referrer;
        $refLabel = $ref ? $ref->full_name.' · '.$ref->member_code : '';
    @endphp
    <div class="col-span-full grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs font-medium"
         x-data="{ source: {{ Js::from($source) }}, options: {{ Js::from($options) }}, results: [], term: {{ Js::from($refLabel) }}, selected: {{ (int) $ref?->id }}, message: '' }">
        <label>Enquiry date and time
            <input type="datetime-local" name="enquired_at" class="{{ $input }}" required value="{{ old('enquired_at',$when) }}">
        </label>
        <label>How did you hear about us?
            <select name="source" x-model="source" class="{{ $input }}">
                @foreach($sources as $value=>$label)
                    <option value="{{ $value }}" @selected($source===$value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label x-show="options[source]?.length">Source type
            <select name="acq[detail]" class="{{ $input }}" :disabled="!options[source]?.length">
                <option value="">Select type</option>
                <template x-for="item in options[source] || []"><option :value="item" :selected="item === {{ Js::from($meta['detail'] ?? '') }}" x-text="item"></option></template>
            </select>
        </label>
        <div x-show="source === 'member_referral'" x-cloak class="col-span-full">
            Referred by
            <input type="search" placeholder="Member ID, name or mobile" x-model="term" autocomplete="off" class="{{ $input }}"
                @input="selected=0; results=[]; message=''"
                @input.debounce.350ms="if(term.trim().length >= 2) {
                    const query=term; fetch('{{ route('crm.referrers') }}?q='+encodeURIComponent(query), {headers:{Accept:'application/json'}})
                    .then(r=>{ if(!r.ok) throw Error(); return r.json() }).then(data=>{if(query===term){ results=data; message=data.length?'Select the referring member':'No matching member' }}).catch(()=>message='Search unavailable')
                }">
            <input type="hidden" name="referrer_id" :disabled="source !== 'member_referral'" :value="selected || ''">
            <span x-text="message"></span>
            <template x-for="m in results" :key="m.id">
                <button type="button" class="flex gap-2 items-center p-2 hover:underline" @click="term=m.label; selected=m.id; results=[]; message='Selected'">
                    <template x-if="m.photo"><img :src="m.photo" class="w-8 h-8 rounded-full object-cover" alt=""></template>
                    <span x-text="m.label"></span>
                </button>
            </template>
        </div>
        @foreach(['campaign','influencer'] as $kind)
            <label>{{ ucfirst($kind) }}
                <select class="{{ $input }}" name="acq[{{ $kind }}]">
                    <option value="">None</option>
                    @foreach($catalog->get($kind,[]) as $item)
                        <option value="{{ $item->id }}" @selected(($meta[$kind] ?? null)==$item->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        @foreach(['mode'=>['Walk-in','Phone call','WhatsApp','Instagram DM','Website','Other'],'priority'=>['Warm','Hot','Cold'],'trial'=>['No','Yes']] as $key=>$list)
            <label>{{ ['mode'=>'Enquiry mode','priority'=>'Priority','trial'=>'Trial required'][$key] }}
                <select name="acq[{{ $key }}]" class="{{ $input }}">
                    @foreach($list as $choice)
                        <option @selected(($meta[$key] ?? '')===$choice)>{{ $choice }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        @foreach(['context'=>['Source details / location','text'],'goal'=>['Fitness goal','text'],'expected'=>['Expected joining','date'],'time'=>['Follow-up time','time'],'reason'=>['Lost reason (if applicable)','text']] as $key=>$field)
            <label>{{ $field[0] }}<input class="{{ $input }}" type="{{ $field[1] }}" name="acq[{{ $key }}]" value="{{ $meta[$key] ?? '' }}"></label>
        @endforeach
        @if($quick ?? false)
            <label>Area<input name="city" class="{{ $input }}" value="{{ old('city') }}"></label>
            <label>Gender<select name="gender" class="{{ $input }}"><option value="">Select</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
            <label>People interested<input type="number" min="1" name="acq[people]" class="{{ $input }}" value="{{ $meta['people'] ?? 1 }}"></label>
        @endif
    </div>
@endif
