@php
    $print = $format === 'pdf';
    $params = compact('from','to') + ['branch' => $branch ?? 'all'];
    $active = is_string(request('tab')) && array_key_exists(request('tab'),$sheets) ? request('tab','Overview') : 'Overview';
    $money = ['Gross','Discount','Tax','Credit','Billed','Received','Refunds','Net','Opening','Bill','Paid to date','Credits','Closing','Amount','Refund','Value','Difference'];

    $overviewMap = collect($sheets['Overview'][1] ?? [])->mapWithKeys(fn ($r) => [$r[0] => (float) $r[1]]);
    $grossSales     = $overviewMap['Gross sales before recorded tax'] ?? 0;
    $discountsVal   = $overviewMap['Discounts'] ?? 0;
    $netBilling     = $overviewMap['Net billing incl. credits and cancellations'] ?? 0;
    $grossReceipts  = $overviewMap['Gross receipts'] ?? 0;
    $refundsVal     = $overviewMap['Refunds'] ?? 0;
    $netCollection  = $overviewMap['Net collection'] ?? 0;
    $expensesVal    = $overviewMap['Recorded expenses'] ?? 0;
    $cashSurplus    = $overviewMap['Cash surplus'] ?? 0;
    $openingDues    = $overviewMap['Opening dues'] ?? 0;
    $closingDues    = $overviewMap['Closing dues'] ?? 0;
    $profitMargin   = $netCollection > 0 ? round(($cashSurplus / $netCollection) * 100, 1) : 0;
    $expenseRatio   = $netCollection > 0 ? min(100, round(($expensesVal / $netCollection) * 100, 1)) : ($expensesVal > 0 ? 100 : 0);

    $serviceRows = collect($sheets['Breakdown'][1] ?? [])->where(0, 'Service')->values();
    $collectorRows = collect($sheets['Breakdown'][1] ?? [])->where(0, 'Collector')->values();
    $modeRows = collect($sheets['Payment modes'][1] ?? []);
    $expenseByCat = collect($sheets['Expenses'][1] ?? [])
        ->groupBy(fn ($r) => $r[2] ?: 'Uncategorized')
        ->map(fn ($grp, $cat) => ['category' => $cat, 'total' => (float) $grp->sum(fn ($r) => (float) ($r[5] ?? 0)), 'count' => $grp->count()])
        ->sortByDesc('total')
        ->values();

    $thisMonthFrom = $today->copy()->startOfMonth()->toDateString();
    $thisMonthTo   = $today->toDateString();
    $lastMonthFrom = $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
    $lastMonthTo   = $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString();
    $last7From     = $today->copy()->subDays(6)->toDateString();
@endphp
<x-app-layout header="Financial Report">
<style>
.fr{max-width:1400px;margin:auto}
.fr-print-only{display:none}
@media print{
    @page{size:A4 landscape;margin:12mm}
    body *:not(:has(.fr),.fr,.fr *){display:none!important}
    body:has(.fr),body *:has(.fr){display:block!important;margin:0!important;padding:0!important;overflow:visible!important;width:100%!important;height:auto!important}
    .fr,.fr *{color:black!important;background:white!important;overflow:visible!important;border-color:#d1d5db!important}
    .fr .screen{display:none!important}
    .fr-print-only{display:block!important}
    .fr .fr-sheet{break-before:page;padding:0!important;border:none!important}
    .fr td,.fr th{white-space:normal;overflow-wrap:anywhere;padding:5px;font-size:10px}
    .fr tr{break-inside:avoid}.fr thead{display:table-header-group}
}
</style>

<main class="fr space-y-5">
    <!-- Top Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl sm:text-2xl font-bold text-fg dark:text-white tracking-tight">Financial Report &amp; P&amp;L</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-accent/15 text-accent border border-accent/25">{{ $label }}</span>
            </div>
            <p class="text-xs text-fg-muted mt-1">
                {{ $tenant->name }} &bull; Period: <strong class="text-fg dark:text-white">{{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</strong> &bull; Currency: INR
                @if($tenant->gstin) &bull; GSTIN: {{ $tenant->gstin }} @endif
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap screen">
            @if($print)
                <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-accent text-white text-xs font-semibold cursor-pointer">Print / Save PDF</button>
            @else
                <a href="{{ route('app.finance.balance-sheet') }}" class="px-3 py-2 rounded-xl bg-surface border border-line text-xs font-semibold text-fg-muted hover:text-fg transition-colors">Legacy Summary</a>
                <a target="_blank" href="{{ route('app.finance.register',$params+['format'=>'pdf']) }}" class="px-3.5 py-2 rounded-xl bg-surface border border-line text-xs font-semibold text-fg hover:bg-raised transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print / PDF
                </a>
                <a href="{{ route('app.finance.register',$params+['format'=>'xlsx']) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Export Excel
                </a>
            @endif
        </div>
    </div>

    @if(session('finance_saved'))
        <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-xs font-semibold" role="status">{{ session('finance_saved') }}</div>
    @endif
    @if($errors->any())
        <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-400 text-xs font-semibold" role="alert">{{ $errors->first() }}</div>
    @endif

    @unless($print)
        <!-- Filter Bar + Quick Presets -->
        <form method="get" class="rounded-2xl bg-surface border border-line p-4 space-y-3 screen">
            <input type="hidden" name="tab" value="{{ $active }}">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-fg-muted mr-1">Quick Range:</span>
                <a href="{{ route('app.finance.register', ['tab'=>$active,'from'=>$thisMonthFrom,'to'=>$thisMonthTo,'branch'=>$branch ?? 'all']) }}"
                   class="px-3 py-1 rounded-lg text-xs font-semibold border transition-colors {{ ($from === $thisMonthFrom && $to === $thisMonthTo) ? 'bg-accent text-white border-accent' : 'bg-raised border-line text-fg-muted hover:text-fg' }}">This Month</a>
                <a href="{{ route('app.finance.register', ['tab'=>$active,'from'=>$lastMonthFrom,'to'=>$lastMonthTo,'branch'=>$branch ?? 'all']) }}"
                   class="px-3 py-1 rounded-lg text-xs font-semibold border transition-colors {{ ($from === $lastMonthFrom && $to === $lastMonthTo) ? 'bg-accent text-white border-accent' : 'bg-raised border-line text-fg-muted hover:text-fg' }}">Last Month</a>
                <a href="{{ route('app.finance.register', ['tab'=>$active,'from'=>$last7From,'to'=>$thisMonthTo,'branch'=>$branch ?? 'all']) }}"
                   class="px-3 py-1 rounded-lg text-xs font-semibold border transition-colors {{ ($from === $last7From && $to === $thisMonthTo) ? 'bg-accent text-white border-accent' : 'bg-raised border-line text-fg-muted hover:text-fg' }}">Last 7 Days</a>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <div>
                    <label class="block text-[11px] font-semibold text-fg-muted mb-1">From Date</label>
                    <input type="date" name="from" required value="{{ $from }}" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-fg-muted mb-1">To Date</label>
                    <input type="date" name="to" required value="{{ $to }}" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-fg-muted mb-1">Financial Year</label>
                    <select name="fy" aria-label="Financial year" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                        <option value="">Custom dates</option>
                        @for($y=$today->year-($today->month<4?1:0);$y>=2000;$y--)
                            <option value="{{ $y }}" @selected((string) request('fy') === (string) $y)>FY {{ $y }}–{{ $y+1 }}</option>
                        @endfor
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-fg-muted mb-1">Branch</label>
                    <select name="branch" aria-label="Branch" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                        <option value="all" @selected(!$branch)>All branches</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" @selected($branch==$b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-accent hover:opacity-90 text-white text-xs font-semibold cursor-pointer">Apply Filter</button>
                </div>
            </div>
        </form>

        <!-- Navigation Tabs -->
        <nav class="flex items-center gap-1.5 overflow-x-auto pb-1 border-b border-line screen">
            @foreach($sheets as $tab=>$sheet)
                @php
                    $rowCount = count($sheet[1] ?? []);
                    $showBadge = !in_array($tab, ['Overview', 'Breakdown', 'Payment modes'], true) && $rowCount > 0;
                @endphp
                <a href="{{ route('app.finance.register',$params+['tab'=>$tab]) }}"
                   class="px-3.5 py-2 rounded-t-xl text-xs font-semibold whitespace-nowrap transition-colors flex items-center gap-1.5 {{ $active===$tab ? 'bg-surface text-accent border border-b-0 border-line' : 'text-fg-muted hover:text-fg' }}"
                   @if($active===$tab) aria-current="page" @endif>
                    <span>{{ $tab }}</span>
                    @if($showBadge)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $tab === 'Review' ? 'bg-amber-500/20 text-amber-400' : 'bg-raised text-fg-muted' }}">{{ $rowCount }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    @endunless

    @if($active==='Overview' || $print)
        <!-- Executive P&L KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <!-- Net Collection -->
            <a href="{{ route('app.finance.register',$params+['tab'=>'Collections']) }}" class="rounded-2xl bg-surface border border-line p-4 hover:border-emerald-500/40 transition-colors block">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Net Collection</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/15 text-emerald-400">Cash In</span>
                </div>
                <div class="text-2xl font-bold text-emerald-400 mt-2 tabular-nums">₹{{ number_format($netCollection, 2) }}</div>
                <div class="text-[11px] text-fg-muted mt-1.5 flex items-center justify-between">
                    <span>Gross: ₹{{ number_format($grossReceipts, 0) }}</span>
                    @if($refundsVal > 0)
                        <span class="text-amber-400">Refunds: −₹{{ number_format($refundsVal, 0) }}</span>
                    @else
                        <span>Refunds: ₹0</span>
                    @endif
                </div>
            </a>

            <!-- Total Expenses -->
            <a href="{{ route('app.finance.register',$params+['tab'=>'Expenses']) }}" class="rounded-2xl bg-surface border border-line p-4 hover:border-rose-500/40 transition-colors block">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Total Expenses</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-400">Cash Out</span>
                </div>
                <div class="text-2xl font-bold text-rose-400 mt-2 tabular-nums">₹{{ number_format($expensesVal, 2) }}</div>
                <div class="text-[11px] text-fg-muted mt-1.5 flex items-center justify-between">
                    <span>{{ count($sheets['Expenses'][1] ?? []) }} expense entries</span>
                    <span>{{ $expenseRatio }}% of collection</span>
                </div>
            </a>

            <!-- Net Profit / Cash Surplus -->
            <div class="rounded-2xl border p-4 {{ $cashSurplus >= 0 ? 'bg-emerald-500/10 border-emerald-500/30' : 'bg-rose-500/10 border-rose-500/30' }}">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold {{ $cashSurplus >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">Net Profit (Cash Surplus)</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $cashSurplus >= 0 ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">{{ $profitMargin }}% Margin</span>
                </div>
                <div class="text-2xl font-extrabold mt-2 tabular-nums {{ $cashSurplus >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                    {{ $cashSurplus < 0 ? '−' : '' }}₹{{ number_format(abs($cashSurplus), 2) }}
                </div>
                <div class="w-full h-1.5 rounded-full bg-black/20 mt-2.5 overflow-hidden">
                    <div class="h-full rounded-full {{ $cashSurplus >= 0 ? 'bg-emerald-500' : 'bg-rose-500' }}" style="width: {{ max(4, min(100, 100 - $expenseRatio)) }}%"></div>
                </div>
            </div>

            <!-- Outstanding Dues -->
            <a href="{{ route('app.finance.register',$params+['tab'=>'Outstanding']) }}" class="rounded-2xl bg-surface border border-line p-4 hover:border-amber-500/40 transition-colors block">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Closing Dues (Receivable)</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-500/15 text-amber-400">Pending</span>
                </div>
                <div class="text-2xl font-bold text-amber-400 mt-2 tabular-nums">₹{{ number_format($closingDues, 2) }}</div>
                <div class="text-[11px] text-fg-muted mt-1.5 flex items-center justify-between">
                    <span>Opening: ₹{{ number_format($openingDues, 0) }}</span>
                    <span>Net Billing: ₹{{ number_format($netBilling, 0) }}</span>
                </div>
            </a>
        </div>

        <!-- Secondary Summary Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
            <div class="rounded-xl bg-surface border border-line px-3.5 py-2.5 flex items-center justify-between">
                <span class="text-fg-muted">Gross Sales</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($grossSales, 2) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3.5 py-2.5 flex items-center justify-between">
                <span class="text-fg-muted">Discounts Given</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($discountsVal, 2) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3.5 py-2.5 flex items-center justify-between">
                <span class="text-fg-muted">Net Billed</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($netBilling, 2) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3.5 py-2.5 flex items-center justify-between">
                <span class="text-fg-muted">Refunds Issued</span>
                <strong class="text-amber-400 tabular-nums">₹{{ number_format($refundsVal, 2) }}</strong>
            </div>
        </div>

        <!-- Visual Breakdown: Income Sources, Payment Modes, Expense Categories -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Revenue by Service -->
            <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Revenue by Source</h3>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Collections']) }}" class="text-[11px] font-semibold text-accent hover:underline">View Collections &rarr;</a>
                </div>
                <div class="space-y-3 text-xs">
                    @forelse($serviceRows as $sRow)
                        @php
                            $sName = $sRow[1];
                            $sRec  = (float) ($sRow[3] ?? 0);
                            $sPct  = $grossReceipts > 0 ? round(($sRec / $grossReceipts) * 100, 1) : 0;
                            $barColor = match($sName) {
                                'PT' => 'bg-amber-500',
                                'POS' => 'bg-sky-500',
                                default => 'bg-emerald-500',
                            };
                        @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="font-semibold text-fg dark:text-white">{{ $sName }}</span>
                                <span class="tabular-nums text-fg-muted"><strong class="text-fg dark:text-white">₹{{ number_format($sRec, 0) }}</strong> ({{ $sPct }}%)</span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-raised overflow-hidden">
                                <div class="h-full rounded-full {{ $barColor }}" style="width: {{ max(2, $sPct) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-fg-muted">No revenue recorded in this period.</p>
                    @endforelse
                </div>

                @if($collectorRows->isNotEmpty())
                    <div class="pt-3 border-t border-line space-y-1.5 text-xs">
                        <span class="text-[11px] font-semibold text-fg-muted uppercase tracking-wider">Collected By Staff</span>
                        @foreach($collectorRows as $cRow)
                            <div class="flex items-center justify-between">
                                <span class="text-fg-muted truncate">{{ $cRow[1] }}</span>
                                <span class="font-semibold text-fg dark:text-white tabular-nums">₹{{ number_format((float) ($cRow[3] ?? 0), 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Collection by Payment Mode -->
            <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Payment Mode Split</h3>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Payment modes']) }}" class="text-[11px] font-semibold text-accent hover:underline">Details &rarr;</a>
                </div>
                <div class="space-y-3 text-xs">
                    @forelse($modeRows as $mRow)
                        @php
                            $mName = $mRow[0];
                            $mNet  = (float) ($mRow[3] ?? 0);
                            $mRef  = (float) ($mRow[2] ?? 0);
                            $mPct  = $netCollection > 0 ? round(($mNet / $netCollection) * 100, 1) : 0;
                        @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="font-semibold text-fg dark:text-white">{{ $mName }}</span>
                                <span class="tabular-nums text-fg-muted">
                                    <strong class="text-fg dark:text-white">₹{{ number_format($mNet, 0) }}</strong> ({{ $mPct }}%)
                                    @if($mRef > 0)<span class="text-amber-400 text-[10px]"> · −₹{{ number_format($mRef, 0) }}</span>@endif
                                </span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-raised overflow-hidden">
                                <div class="h-full rounded-full bg-indigo-500" style="width: {{ max(2, $mPct) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-fg-muted">No payments in this period.</p>
                    @endforelse
                </div>
            </div>

            <!-- Top Expense Categories -->
            <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Expenses by Category</h3>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Expenses']) }}" class="text-[11px] font-semibold text-accent hover:underline">All Expenses &rarr;</a>
                </div>
                <div class="space-y-2.5 text-xs max-h-64 overflow-y-auto pr-1">
                    @forelse($expenseByCat as $expCat)
                        @php
                            $ePct = $expensesVal > 0 ? round(($expCat['total'] / $expensesVal) * 100, 1) : 0;
                        @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1 gap-2">
                                <span class="font-semibold text-fg dark:text-white truncate">{{ $expCat['category'] }} <span class="text-fg-muted font-normal">({{ $expCat['count'] }})</span></span>
                                <span class="tabular-nums text-fg-muted shrink-0"><strong class="text-rose-400">₹{{ number_format($expCat['total'], 0) }}</strong> ({{ $ePct }}%)</span>
                            </div>
                            <div class="w-full h-1.5 rounded-full bg-raised overflow-hidden">
                                <div class="h-full rounded-full bg-rose-500/80" style="width: {{ max(2, $ePct) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-fg-muted">No expenses recorded in this period.</p>
                    @endforelse
                </div>
            </div>
        </div>

        @php
            $ptRow          = $serviceRows->firstWhere(1, 'PT');
            $posRow         = $serviceRows->firstWhere(1, 'POS');
            $ptRec          = (float) ($ptRow[3] ?? 0);
            $posRec         = (float) ($posRow[3] ?? 0);
            $ptShare        = $grossReceipts > 0 ? round(($ptRec / $grossReceipts) * 100, 1) : 0;
            $outstandingCnt = count($sheets['Outstanding'][1] ?? []);
            $collectionCnt  = count($sheets['Collections'][1] ?? []);
            $avgReceipt     = $collectionCnt > 0 ? round($grossReceipts / $collectionCnt, 0) : 0;
            $refundRate     = $grossReceipts > 0 ? round(($refundsVal / $grossReceipts) * 100, 1) : 0;
            $topExpCat      = $expenseByCat->first();
            $topExpPct      = ($topExpCat && $expensesVal > 0) ? round(($topExpCat['total'] / $expensesVal) * 100, 1) : 0;
            $projectedWithHalfDues = $cashSurplus + ($closingDues * 0.5);
        @endphp

        <!-- Growth & Actionable Focus Insights -->
        <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <div>
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Growth &amp; Focus Insights</h3>
                    <p class="text-[11px] text-fg-muted">Key levers to boost profit, recover dues, and control costs this period</p>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-500/15 text-sky-400 border border-sky-500/30">
                    Avg Ticket: ₹{{ number_format($avgReceipt, 0) }} ({{ $collectionCnt }} receipts)
                </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                <!-- 1. Dues Recovery Opportunity -->
                <div class="rounded-xl bg-amber-500/10 border border-amber-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-400">Cash Recovery Focus</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">₹{{ number_format($closingDues, 0) }} Pending Dues</div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            Across <strong>{{ $outstandingCnt }}</strong> member(s). Collecting just 50% boosts Net Profit to <strong class="text-emerald-400">₹{{ number_format($projectedWithHalfDues, 0) }}</strong>.
                        </p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Outstanding']) }}" class="text-[11px] font-semibold text-amber-400 hover:underline">Follow up Dues &rarr;</a>
                </div>

                <!-- 2. PT & Upsell Mix -->
                <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">High-Margin Upsell</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">PT Share: {{ $ptShare }}% (₹{{ number_format($ptRec, 0) }})</div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            @if($posRec <= 0)
                                Supplements / POS sales are ₹0 this period — pitching whey &amp; add-ons to active members can add pure extra margin.
                            @else
                                Supplements / POS added <strong>₹{{ number_format($posRec, 0) }}</strong>. Aim for 25–30% PT + POS share for higher ARPU.
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('app.pt.index') }}" class="text-[11px] font-semibold text-emerald-400 hover:underline">Open Personal Training &rarr;</a>
                </div>

                <!-- 3. Top Cost Driver -->
                <div class="rounded-xl bg-rose-500/10 border border-rose-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-rose-400">Cost Control</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">
                            @if($topExpCat)
                                Top Cost: {{ \Illuminate\Support\Str::limit($topExpCat['category'], 22) }}
                            @else
                                No Expenses Yet
                            @endif
                        </div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            @if($topExpCat)
                                Accounts for <strong>{{ $topExpPct }}%</strong> (₹{{ number_format($topExpCat['total'], 0) }}) of total spend. Total expense ratio is <strong>{{ $expenseRatio }}%</strong> of collection.
                            @else
                                Record rent, salaries &amp; utilities to track your true operating margin.
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Expenses']) }}" class="text-[11px] font-semibold text-rose-400 hover:underline">Review Expenses &rarr;</a>
                </div>

                <!-- 4. Retention & Refund Health -->
                <div class="rounded-xl bg-indigo-500/10 border border-indigo-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-400">Refund &amp; Margin Health</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">Refund Rate: {{ $refundRate }}%</div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            @if($refundRate <= 2)
                                Healthy (&le;2% benchmark). Net profit margin is <strong class="text-emerald-400">{{ $profitMargin }}%</strong> — focus on renewals &amp; referrals.
                            @else
                                Above 2% (₹{{ number_format($refundsVal, 0) }} refunded). Review cancellation reasons to protect net margin ({{ $profitMargin }}%).
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Refunds']) }}" class="text-[11px] font-semibold text-indigo-400 hover:underline">View Refunds &rarr;</a>
                </div>
            </div>
        </div>

        @if(count($sheets['Review'][1]))
            <div class="p-3.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs flex items-center justify-between gap-3">
                <span><strong>{{ count($sheets['Review'][1]) }}</strong> older record(s) have a reconciliation note.</span>
                <a href="{{ route('app.finance.register',$params+['tab'=>'Review']) }}" class="font-semibold underline shrink-0">View Review Tab &rarr;</a>
            </div>
        @endif
    @endif

    @if(!$print && $active==='Refunds' && auth()->user()->hasPermission('payments.refund'))
        <section class="rounded-2xl bg-surface border border-line p-4 space-y-3">
            <div>
                <h2 class="text-sm font-semibold text-fg dark:text-white">Record Past Refund</h2>
                <p class="text-xs text-fg-muted mt-0.5">Use only for money already returned on a membership or PT receipt. Find the original invoice in Collections.</p>
            </div>
            <form method="get" class="flex flex-wrap items-center gap-2">
                @foreach($params as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <input type="hidden" name="tab" value="Refunds">
                <input name="receipt" required placeholder="Original invoice number (e.g. INV-0307)" value="{{ request('receipt') }}" class="rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white w-64">
                <button class="px-4 py-2 rounded-xl bg-accent text-white text-xs font-semibold cursor-pointer">Find Receipt</button>
            </form>
            @if($receipt)
                <p class="text-xs font-semibold text-emerald-400">{{ $receipt->member?->full_name }} &bull; {{ $receipt->payment_date?->format('d M Y') }} &bull; Original ₹{{ $receipt->amount }} &bull; Refundable ₹{{ number_format($receipt->available,2) }}</p>
                @if($receipt->available>0)
                    <form method="post" action="{{ route('app.finance.record-refund') }}" class="space-y-3 text-xs">
                        @csrf
                        <input type="hidden" name="payment_id" value="{{ $receipt->id }}">
                        <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Amount (₹)</label>
                                <input type="number" name="amount" step=".01" min=".01" max="{{ $receipt->available }}" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Refund Date</label>
                                <input type="date" name="refunded_on" min="{{ $receipt->payment_date?->toDateString() }}" max="{{ $today->toDateString() }}" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Method</label>
                                <select name="method" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                                    <option value="">Select method</option>
                                    @foreach(['Cash','UPI','Card','Bank','Razorpay','Other'] as $method)<option>{{ $method }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Reference</label>
                                <input name="reference" placeholder="UTR / cash voucher no." maxlength="100" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-fg-muted mb-1">Reason</label>
                                <input name="reason" placeholder="Refund reason" maxlength="500" required class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-fg dark:text-white">
                            </div>
                        </div>
                        <div class="flex items-center justify-between flex-wrap gap-3">
                            <label class="flex items-center gap-2 text-fg-muted"><input type="checkbox" name="confirmed" required> I have verified the money was already returned.</label>
                            <button class="px-4 py-2 rounded-xl bg-accent text-white font-semibold cursor-pointer">Record Refund</button>
                        </div>
                    </form>
                @endif
            @elseif(request('receipt'))
                <p class="text-xs text-rose-400 font-semibold">No eligible receipt found in this branch.</p>
            @endif
        </section>
    @endif

    <!-- Sheet Data Tables -->
    @foreach($sheets as $name=>[$columns,$rows])
        @continue(!$print && $active!==$name)
        <section class="fr-sheet rounded-2xl bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line flex items-center justify-between">
                <h2 class="text-sm font-semibold text-fg dark:text-white">
                    {{ $name }}
                    @if($name==='Outstanding') <span class="text-fg-muted font-normal">&middot; Reconstructed balances</span> @endif
                </h2>
                <span class="text-xs text-fg-muted">{{ count($rows) }} row(s)</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-raised text-fg-muted border-b border-line whitespace-nowrap">
                        <tr>
                            @foreach($columns as $col)
                                <th class="py-2.5 px-3 font-semibold {{ in_array($col,$money) ? 'text-right' : '' }}">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                    @forelse($rows as $row)
                        <tr class="hover:bg-raised/40 transition-colors">
                            @foreach($row as $i=>$cell)
                                @if(in_array($columns[$i],$money))
                                    <td class="py-2.5 px-3 text-right tabular-nums font-medium text-fg dark:text-white whitespace-nowrap">{{ $cell === null ? '—' : '₹'.number_format($cell,2) }}</td>
                                @else
                                    <td class="py-2.5 px-3 text-fg-muted whitespace-nowrap">
                                        @if(!$print && $name==='Collections' && $i===1 && $row[9] && auth()->user()->hasPermission('payments.refund'))
                                            <a class="text-accent font-semibold hover:underline" href="{{ route('app.finance.register',$params+['tab'=>'Refunds','receipt'=>$cell]) }}">{{ $cell }}</a>
                                        @else
                                            {{ $cell ?? '—' }}
                                        @endif
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="py-8 text-center text-fg-muted">No records for this period.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    <!-- Basis of preparation -->
    <div class="rounded-2xl bg-surface border border-line p-4 space-y-1">
        <h2 class="text-xs font-semibold uppercase tracking-wider text-fg-muted mb-2">Basis of Preparation</h2>
        @foreach(\App\Services\FinanceRegister::NOTES as $note)
            <p class="text-[11px] text-fg-muted leading-relaxed">&bull; {{ $note }}</p>
        @endforeach
        @if($print)<p class="mt-8 text-xs">Authorised signatory ____________________</p>@endif
    </div>
</main>
</x-app-layout>