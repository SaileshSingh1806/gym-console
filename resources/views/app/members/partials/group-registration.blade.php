@php
    $fields = [
        'Personal details' => [
            'first_name' => ['First name', 'text', true],
            'last_name' => ['Last name', 'text', true],
            'phone' => ['Mobile number', 'tel', true],
            'alternate_phone' => ['Alternate phone', 'tel'],
            'email' => ['Email', 'email'],
            'gender' => ['Gender', ['male' => 'Male', 'female' => 'Female', 'other' => 'Other']],
            'dob' => ['Date of birth', 'date'],
            'blood_group' => ['Blood group', 'text'],
            'city' => ['City', 'text'],
            'address' => ['Address', 'textarea'],
            'relation' => ['Relationship to primary member', 'text'],
            'member_code' => ['Member ID (blank for automatic)', 'text'],
        ],
        'Gym details' => [
            'trainer_id' => ['Assigned trainer', $trainers->pluck('full_name', 'id')->all()],
            'sales_rep_id' => ['Sales representative', $staff->pluck('name', 'id')->all()],
            'lead_source' => ['Lead source', 'text'],
            'locker_number' => ['Locker number', 'text'],
            'max_daily_entries' => ['Max daily entries', 'number'],
        ],
        'Fitness information' => [
            'weight' => ['Weight (kg)', 'number'],
            'target_weight' => ['Target weight (kg)', 'number'],
            'height' => ['Height', 'text'],
            'height_unit' => ['Height unit', ['cm' => 'cm', 'ft' => 'ft']],
            'fitness_goal' => ['Fitness goal', 'text'],
            'medical_history' => ['Medical history', 'textarea'],
            'notes' => ['Notes', 'textarea'],
        ],
        'Emergency contact' => [
            'emergency_contact_name' => ['Name', 'text'],
            'emergency_contact_phone' => ['Phone', 'tel'],
            'emergency_relation' => ['Relationship', 'text'],
        ],
    ];
    $previousPartners = collect((array) old('group_members', []))->values()->map(
        fn ($row) => \Illuminate\Support\Arr::except((array) $row, ['photo_data', 'photo'])
    );
@endphp
<section x-show="maxMembers > 1" x-cloak class="space-y-4"
         x-data="{ previous: {{ Js::from($previousPartners) }}, count: {{ max(1, $previousPartners->count()) }} }">
    <p role="status" class="text-sm font-medium text-fg" x-show="selectedPlan?.full_group"
       x-text="'This package requires exactly ' + maxMembers + ' members, including the primary member. Complete all profiles to continue.'"></p>
    <template x-for="(slot, i) in (selectedPlan?.full_group ? maxMembers - 1 : Math.min(count, maxMembers - 1))" :key="i">
        <fieldset class="rounded-xl border border-line bg-surface p-4 sm:p-6 space-y-5 min-w-0"
                  x-data="{ person: previous[i] || {}, preview: '', snapshot: '', docs: previous[i]?.id_documents || [] }">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-fg" x-text="'Member ' + (i + 2) + ' of ' + maxMembers"></h2>
                <button type="button" class="text-xs text-fg-muted" x-show="!selectedPlan?.full_group && i > 0 && i === count - 1" @click="count--">Remove member</button>
            </div>
            <div class="flex items-center gap-3 flex-wrap text-xs">
                <template x-if="preview"><img :src="preview" alt="Member photo" class="rounded-full w-16 h-16 object-cover"></template>
                <input type="hidden" :name="'group_members[' + i + '][photo_data]'" :value="snapshot">
                <label class="rounded-lg border border-line px-3 py-2 cursor-pointer">Upload photo
                    <input type="file" accept="image/*" class="hidden" x-ref="partnerPhoto" :name="'group_members[' + i + '][photo]'"
                           @change="if ($el.files.length) { snapshot = ''; preview = URL.createObjectURL($el.files[0]) }">
                </label>
                <button type="button" class="rounded-lg border border-line px-3 py-2"
                        @click="openWebcam(data => { $refs.partnerPhoto.value = ''; snapshot = data; preview = data })">Use camera</button>
                <button type="button" x-show="preview" @click="$refs.partnerPhoto.value = ''; preview = snapshot = ''">Remove photo</button>
            </div>
            @foreach($fields as $title => $section)
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 border-t border-line pt-4">
                    <h3 class="col-span-full text-sm font-semibold">{{ $title }}</h3>
                    @foreach($section as $key => $field)
                        @php
                            $inputClass = 'block mt-1 w-full rounded-xl border border-line bg-raised text-fg text-xs px-3 py-2.5';
                        @endphp
                        <label class="text-xs font-medium text-fg-muted">
                            {{ $field[0] }} {{ !empty($field[2]) ? '*' : '' }}
                            @if(is_array($field[1]))
                                <select class="{{ $inputClass }}" :name="'group_members[' + i + '][{{ $key }}]'" x-model="person.{{ $key }}">
                                    <option value="">Select</option>
                                    @foreach($field[1] as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            @elseif($field[1] === 'textarea')
                                <textarea class="{{ $inputClass }}" :name="'group_members[' + i + '][{{ $key }}]'" x-model="person.{{ $key }}"></textarea>
                            @else
                                <input type="{{ $field[1] }}" class="{{ $inputClass }}" :name="'group_members[' + i + '][{{ $key }}]'"
                                       x-model="person.{{ $key }}" @required(!empty($field[2])) @if($field[1] === 'number') min="0" step="any" @endif>
                            @endif
                        </label>
                    @endforeach
                </div>
            @endforeach
            <label class="flex gap-2 items-center text-xs">
                <input type="checkbox" value="1" :name="'group_members[' + i + '][whatsapp_disabled]'" x-model="person.whatsapp_disabled">
                Disable WhatsApp messages
            </label>
            <div class="space-y-3 border-t border-line pt-4 text-xs">
                <button type="button" class="font-semibold" @click="docs.push({})" :disabled="docs.length >= 10">+ Add ID document</button>
                <template x-for="(doc, j) in docs" :key="j">
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach(['type', 'number'] as $part)
                            <label>Document {{ $part }}
                                <input class="{{ $inputClass }}" required x-model="doc.{{ $part }}" :name="'group_members[' + i + '][id_documents][' + j + '][{{ $part }}]'">
                            </label>
                        @endforeach
                        @foreach(['front', 'back'] as $side)
                            <label>Upload {{ $side }}
                                <input type="file" class="block w-full" accept="image/*,application/pdf" :name="'group_members[' + i + '][id_documents][' + j + '][{{ $side }}]'">
                            </label>
                        @endforeach
                        <button type="button" x-show="j === docs.length - 1" @click="docs.pop()">Remove document</button>
                    </div>
                </template>
            </div>
        </fieldset>
    </template>
    <button type="button" x-show="!selectedPlan?.full_group && count < maxMembers - 1" @click="count++" class="text-sm font-semibold rounded-xl border border-line px-4 py-3">
        + Add another member
    </button>
</section>
