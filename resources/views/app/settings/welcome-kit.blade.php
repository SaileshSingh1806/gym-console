@php($kit = $tenantSettings['welcome_kit'] ?? [])
<form x-show="tab === 'welcome_kit'" x-cloak method="post" action="{{ route('welcome.save') }}"
      x-data="{ mode: @js(old('mode', $kit['mode'] ?? 'disabled')) }"
      class="rounded-2xl bg-surface border border-line p-5 space-y-5 text-fg">
    @csrf
    <h2 class="text-lg font-semibold">Member Welcome Kit</h2>
    <p class="text-sm text-fg-muted">Share from a member’s WhatsApp menu. Leave the app link empty to use the member portal.</p>
    <label class="block text-sm">WhatsApp group
        <select name="mode" x-model="mode" class="mt-2 block w-full bg-raised rounded-xl border border-line p-3">
            <option value="disabled">Disabled</option>
            <option value="common">Common group</option>
            <option value="separate">Separate groups</option>
        </select>
    </label>
    <p x-show="mode === 'separate'" class="text-sm text-fg-muted">Only the matching invite appears. Leave a field empty to skip that group.</p>
    @foreach(['common'=>'Common group','male'=>'Male group','female'=>'Female group','app_url'=>'Member app'] as $key=>$label)
        <label class="block text-sm" x-show="{{ $key === 'app_url' ? 'true' : ($key === 'common' ? "mode === 'common'" : "mode === 'separate'") }}">
            {{ $label }} link
            <input type="url" name="{{ $key }}" value="{{ old($key, $kit[$key] ?? '') }}" maxlength="512"
                   class="block w-full mt-2 bg-raised rounded-xl border border-line p-3"
                   placeholder="{{ $key === 'app_url' ? 'https://' : 'https://chat.whatsapp.com/…' }}">
        </label>
        @error($key)<p class="text-red-500">{{ $message }}</p>@enderror
    @endforeach
    <button class="rounded-xl bg-indigo-600 text-white px-5 py-3 font-semibold">Save Welcome Kit</button>
</form>