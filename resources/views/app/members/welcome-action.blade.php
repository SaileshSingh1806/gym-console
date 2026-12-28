@if(auth()->user()->isGymOwner() || (!auth()->user()->isTrainer() && !auth()->user()->isMember() && auth()->user()->hasPermission('payments.view') && (auth()->user()->hasPermission('agreements.send') || auth()->user()->hasPermission('members.edit'))))
<form method="post" action="{{ route('welcome.share', $member->id) }}" class="text-xs">
    @csrf
    <button type="submit" class="w-full text-left rounded-lg px-4 py-2.5 font-semibold text-emerald-700 dark:text-emerald-400 hover:bg-raised">Share Welcome Kit</button>
    @if(\Illuminate\Support\Facades\DB::table('member_welcome_links')->where('member_id',$member->id)->where('expires_at','>',now())->exists())
        <button name="action" value="revoke" class="px-4 py-2 text-fg-muted hover:text-fg">Revoke welcome link</button>
    @endif
</form>
@endif