<div x-show="tab === 'memberships'" x-cloak class="member-screen member-screen-me space-y-4"><h1 class="text-2xl font-semibold text-white">Me</h1>
                <div class="relative overflow-hidden rounded-2xl bg-[#141518] border border-[#26282D] p-4 sm:p-6 text-white space-y-5">
                    
                    

                    <!-- Membership status -->
                <div class="relative z-10 flex items-center justify-between gap-2">
                    <span class="text-base font-semibold text-white">Membership</span>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider {{ $member->status === 'ACTIVE' ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/25' : ($member->status === 'SUSPENDED' ? 'bg-rose-500/20 text-rose-400 border border-rose-500/30' : 'bg-slate-700/50 text-slate-300 border border-slate-600/40') }}">
                            {{ $member->status }}
                        </span>
                    </div>

                    <!-- Card Middle: Member Info -->
                    <div class="relative z-10 flex items-center gap-4">
                        <div class="relative shrink-0">
                            @if($member->avatar_url)
                                <img src="{{ $member->avatar_url }}" alt="{{ $member->full_name }}" class="w-16 h-16 sm:w-20 sm:h-20 rounded-[10px] object-cover border-2 border-[#F5A524]/40 shadow-none">
                            @else
                                <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-[10px] bg-[#1B1D21] flex items-center justify-center text-[#F5A524] font-semibold text-2xl sm:text-3xl shadow-none border border-[#F5A524]/30">
                                    {{ strtoupper(substr($member->first_name ?: 'M', 0, 1)) }}{{ strtoupper(substr($member->last_name ?: '', 0, 1)) }}
                                </div>
                            @endif
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-xl sm:text-2xl font-semibold text-white tracking-tight break-words">{{ $member->full_name }}</h2>
                                <span class="px-2 py-0.5 rounded-md bg-white/10 text-slate-200 text-xs font-mono font-semibold border border-white/10">
                                    {{ $member->member_code }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-slate-300">
                                @if($activeMembership)
                                    <span class="font-semibold text-[#F5A524]">{{ $activeMembership->plan?->name ?? 'Standard Plan' }}</span>
                                @else
                                    <span class="text-slate-300">No active plan</span>
                                @endif
                                @if($member->branch)
                                    <span>• {{ $member->branch->name }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Card Validity & Days Remaining Pill -->
                    @if($activeMembership)
                        <div class="relative z-10 pt-3 border-t border-white/10 flex items-center justify-between text-xs">
                            <div>
                                <span class="text-slate-300 text-xs">Valid Until:</span>
                                <span class="font-semibold text-white ml-1">{{ $activeMembership->end_date?->format('d M, Y') ?? 'N/A' }}</span>
                            </div>
                            @if($daysLeft !== null)
                                <span class="px-3 py-1 rounded-[10px] text-xs font-semibold {{ $daysLeft > 7 ? 'bg-[#F5A524]/15 text-[#F5A524] border border-[#F5A524]/30' : ($daysLeft >= 0 ? 'bg-amber-400/15 text-amber-300 border border-amber-400/30' : 'bg-rose-500/20 text-rose-400 border border-rose-500/30') }}">
                                    {{ $daysLeft >= 0 ? ($daysLeft . ' Days Left') : ('Expired ' . abs($daysLeft) . 'd ago') }}
                                </span>
                            @endif
                        </div>
                    @endif

</div>
                <!-- Plan Summary Card -->
                <div class="rounded-[10px] bg-[#141518] border border-[#26282D] p-5 sm:p-6  space-y-4">
                    <h3 class="text-base font-semibold text-white">Active Plan & Validity</h3>

                    @if($activeMembership)
                        <div class="p-4 rounded-[10px] bg-[#0D0E10]/70 border border-[#26282D] space-y-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <span class="text-xs text-slate-300 font-medium">Enrolled Plan</span>
                                    <div class="text-base font-semibold text-white">{{ $activeMembership->plan?->name ?? 'Standard Plan' }}</div>
                                </div>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase bg-[#F5A524]/15 text-[#F5A524] border border-[#F5A524]/30">
                                    {{ $activeMembership->status }}
                                </span>
                            </div>

                            <div class="flex justify-between text-xs pt-1 border-t border-[#26282D]">
                                <span class="text-slate-300">Duration:</span>
                                <span class="font-semibold text-slate-200">{{ $activeMembership->start_date?->format('d M, Y') }} &rarr; {{ $activeMembership->end_date?->format('d M, Y') }}</span>
                            </div>

                            <div class="flex justify-between text-xs">
                                <span class="text-slate-300">Total Fee:</span>
                                <span class="font-semibold text-white">{{ $currency }}{{ number_format($activeMembership->final_amount, 2) }}</span>
                            </div>

                            <div class="flex justify-between text-xs">
                                <span class="text-slate-300">Paid:</span>
                                <span class="font-semibold text-[#F5A524] font-mono">{{ $currency }}{{ number_format($activeMembership->paid_amount, 2) }}</span>
                            </div>

                            @if($remainingAmt > 0)
                                <div class="flex justify-between text-xs pt-1 border-t border-[#26282D]">
                                    <span class="text-rose-400 font-semibold">Balance Due:</span>
                                    <span class="font-semibold text-rose-400 font-mono">{{ $currency }}{{ number_format($remainingAmt, 2) }}</span>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="py-6 text-center text-xs text-slate-300 bg-[#0D0E10]/50 rounded-[10px]">
                            No active membership found.
                        </div>
                    @endif
                </div>
                <!-- Invoices & Receipts -->
                <div class="rounded-[10px] bg-[#141518] border border-[#26282D] p-5 sm:p-6  space-y-4">
                    <h3 class="text-base font-semibold text-white">Tax Invoices & Receipts</h3>

                    @if($member->payments->isNotEmpty())
                        <div class="divide-y divide-neutral-800">
                            @foreach($member->payments as $payment)
                                <div class="py-3 flex items-center justify-between text-xs">
                                    <div class="space-y-0.5">
                                        <div class="font-mono font-semibold text-white">{{ $payment->receipt_number }}</div>
                                        <div class="text-xs text-slate-300">{{ $payment->payment_date?->format('d M, Y') ?? 'N/A' }} • {{ $payment->payment_method }}</div>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <span class="font-semibold text-white font-mono">{{ $currency }}{{ number_format($payment->amount, 2) }}</span>
                                        <a href="{{ route('app.invoices.show', $payment->id) }}" target="_blank" class="px-2.5 py-1.5 rounded-[10px] bg-[#F5A524]/15 hover:bg-[#F5A524] text-[#F5A524] hover:text-neutral-950 font-semibold text-xs transition-colors flex items-center gap-1 cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            <span>View</span>
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="py-6 text-center text-xs text-slate-300">No payment receipts found.</div>
                    @endif
                </div>
<section id="member-contact" class="rounded-xl border border-[#26282D] bg-[#141518] p-4 space-y-3"><h2 class="text-lg font-semibold text-white">Contact gym</h2><p class="text-sm text-slate-300">{{ $gymName }}</p>@include('app.portal.partials.contact')</section>
<section class="rounded-xl border border-[#26282D] bg-[#141518] p-4 space-y-3"><h2 class="text-lg font-semibold text-white">Profile</h2>@foreach(['Full name'=>$member->full_name,'Phone'=>$member->phone ?? null,'Email'=>$member->email ?? null,'Branch'=>$member->branch?->name,'Locker number'=>$assignedLocker?->locker_number ?? $metaLockerNumber] as $label=>$value)@if(filled($value))<div class="border-b border-[#26282D] pb-2"><p class="text-xs text-slate-300">{{ $label }}</p><p class="text-sm text-white break-words">{{ $value }}</p></div>@endif @endforeach<p class="text-sm text-slate-300">Contact your gym to update your profile or password.</p></section>
<section class="rounded-xl border border-[#26282D] bg-[#141518] p-4 space-y-3"><h2 class="text-lg font-semibold text-white">Help</h2>@foreach(['How do I renew?'=>'Contact your gym front desk to renew or pay.','How do I confirm a PT session?'=>'Scan your coach’s QR code or enter the PIN provided by your coach.','How do I book a class?'=>'Open Train, then Classes to choose a session.','Where are my invoices?'=>'Open Me and select View next to your invoice.'] as $q=>$a)<details class="border-b border-[#26282D] pb-2"><summary class="min-h-11 flex items-center cursor-pointer text-sm text-white">{{ $q }}</summary><p class="text-sm text-slate-300">{{ $a }}</p></details>@endforeach</section>
<form action="{{ route('logout') }}" method="POST" onsubmit="return confirm('Log out of your account?')">@csrf<button type="submit" class="min-h-11 w-full border border-[#26282D] rounded-lg text-rose-400 font-semibold">Log out</button></form></div>