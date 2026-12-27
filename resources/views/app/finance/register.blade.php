@php
    $print = $format === 'pdf';
    $category = $category ?? 'all';
    $method = $method ?? 'all';
    $params = compact('from','to') + ['branch' => $branch ?? 'all', 'category' => $category, 'method' => $method];
    $active = is_string(request('tab')) && array_key_exists(request('tab'),$sheets) ? request('tab','Overview') : 'Overview';
    $money = ['Gross','Discount','Tax','Credit','Billed','Net Billed','Collected','Received','Refunds','Net','Net Collection','OpEx','CapEx','Operating Profit','Net Surplus','Opening','Bill','Paid','Paid to date','Credits','Closing','Due','Amount','Refund','Value','Difference','Target Revenue'];

    $overviewMap    = collect($sheets['Overview'][1] ?? [])->mapWithKeys(fn ($r) => [$r[0] => (float) $r[1]]);
    $grossSales     = $overviewMap['Gross sales before recorded tax'] ?? 0;
    $discountsVal   = $overviewMap['Discounts'] ?? 0;
    $taxVal         = $overviewMap['Recorded tax'] ?? 0;
    $netBilling     = $overviewMap['Net billing incl. credits and cancellations'] ?? 0;
    $grossReceipts  = $overviewMap['Gross receipts'] ?? 0;
    $refundsVal     = $overviewMap['Refunds'] ?? 0;
    $netCollection  = $overviewMap['Net collection'] ?? 0;
    $opexVal        = $overviewMap['Operating expenses (OpEx)'] ?? 0;
    $capexVal       = $overviewMap['Capital expenditure (CapEx)'] ?? 0;
    $expensesVal    = $overviewMap['Recorded expenses'] ?? 0;
    $opProfit       = $overviewMap['Operating profit (EBITDA)'] ?? ($netCollection - $opexVal);
    $cashSurplus    = $overviewMap['Cash surplus'] ?? 0;
    $openingDues    = $overviewMap['Opening dues'] ?? 0;
    $closingDues    = $overviewMap['Closing dues'] ?? 0;
    $ptCommVal      = $overviewMap['Earned PT commissions'] ?? 0;

    $opMargin       = $netCollection > 0 ? round(($opProfit / $netCollection) * 100, 1) : 0;
    $netMargin      = $netCollection > 0 ? round(($cashSurplus / $netCollection) * 100, 1) : 0;
    $expenseRatio   = $netCollection > 0 ? min(100, round(($opexVal / $netCollection) * 100, 1)) : ($opexVal > 0 ? 100 : 0);

    $serviceRows    = collect($sheets['Breakdown'][1] ?? [])->where(0, 'Service')->values();
    $collectorRows  = collect($sheets['Breakdown'][1] ?? [])->where(0, 'Collector')->values();
    $modeRows       = collect($sheets['Payment modes'][1] ?? []);
    $expenseByCat   = collect($sheets['Expenses'][1] ?? [])
        ->groupBy(fn ($r) => $r[2] ?: 'Uncategorized')
        ->map(fn ($grp, $cat) => [
            'category' => $cat,
            'type' => $grp->first()[7] ?? 'OpEx',
            'total' => (float) $grp->sum(fn ($r) => (float) ($r[5] ?? 0)),
            'count' => $grp->count(),
        ])
        ->sortByDesc('total')
        ->values();

    $ageingSummary = collect($sheets['Ageing'][1] ?? [])
        ->groupBy(fn ($r) => $r[4] ?? '0-30 days')
        ->map(fn ($grp) => (float) $grp->sum(fn ($r) => (float) ($r[8] ?? 0)));
    $ageingBuckets = [
        '0-30 days' => (float) ($ageingSummary['0-30 days'] ?? 0),
        '31-60 days' => (float) ($ageingSummary['31-60 days'] ?? 0),
        '61-90 days' => (float) ($ageingSummary['61-90 days'] ?? 0),
        '90+ days' => (float) ($ageingSummary['90+ days'] ?? 0),
    ];

    $monthlyRows = collect($sheets['Monthly P&L'][1] ?? []);
    $kpiRows     = collect($sheets['Membership KPIs'][1] ?? [])->mapWithKeys(fn ($r) => [$r[0] => $r[1]]);

    // Quick Date Presets
    $todayStr      = $today->toDateString();
    $weekFrom      = $today->copy()->subDays(6)->toDateString();
    $thisMonthFrom = $today->copy()->startOfMonth()->toDateString();
    $lastMonthFrom = $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
    $lastMonthTo   = $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString();
    $qtrFrom       = $today->copy()->firstOfQuarter()->toDateString();
    $yearFrom      = $today->copy()->startOfYear()->toDateString();
@endphp
@if($print)
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Financial Report - {{ $tenant->name }} ({{ $from }} to {{ $to }})</title>
    <style>
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:#f3f4f6;color:#111827;font-size:12px;line-height:1.45;padding:18px}
        .a4-page{max-width:277mm;margin:0 auto;background:#fff;padding:10mm;border:1px solid #e5e7eb;border-radius:8px}
        .top-bar{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;padding-bottom:10px;border-bottom:2px solid #111827}
        .brand{display:flex;align-items:center;gap:12px}
        .brand img{height:52px;width:52px;object-fit:contain;border:1px solid #e5e7eb;border-radius:8px;padding:3px;background:#fff}
        .brand h1{font-size:22px;font-weight:800;letter-spacing:-.02em}
        .brand p{font-size:11.5px;color:#4b5563;margin-top:3px}
        .btn-print{background:#111827;color:#fff;border:none;border-radius:6px;padding:8px 14px;font-size:12px;font-weight:600;cursor:pointer}
        .kpi-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:8px;margin-bottom:10px}
        .kpi{border:1px solid #d1d5db;border-radius:6px;padding:8px 10px}
        .kpi .lbl{font-size:10px;color:#6b7280;font-weight:600;text-transform:uppercase}
        .kpi .val{font-size:14px;font-weight:700;margin-top:3px;font-variant-numeric:tabular-nums}
        .kpi .sub{font-size:9.5px;color:#6b7280;margin-top:2px}
        .kpi.profit{background:#f0fdf4;border-color:#86efac}
        .strip{display:grid;grid-template-columns:repeat(6,1fr);gap:6px;margin-bottom:14px}
        .strip div{border:1px solid #e5e7eb;border-radius:5px;padding:5px 8px;font-size:10px;display:flex;justify-content:space-between;gap:4px}
        .strip span{color:#6b7280}
        .cols-3{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:14px}
        .card{border:1px solid #d1d5db;border-radius:6px;padding:10px}
        .card h3{font-size:13px;font-weight:700;margin-bottom:7px;padding-bottom:4px;border-bottom:1px solid #e5e7eb}
        .kv{display:flex;justify-content:space-between;font-size:10.5px;padding:2.5px 0;border-bottom:1px dashed #f3f4f6}
        .kv:last-child{border-bottom:none}
        .sheet{margin-top:18px}
        .sheet h2{font-size:15px;font-weight:700;margin-bottom:7px;padding-bottom:3px;border-bottom:1px solid #e5e7eb;display:flex;justify-content:space-between;break-after:avoid}
        table{width:100%;border-collapse:collapse;font-size:9.5px;table-layout:auto}
        th,td{border:1px solid #e5e7eb;padding:4px 5px;text-align:left;vertical-align:top;overflow-wrap:anywhere}
        th{background:#f9fafb;font-weight:700;white-space:nowrap}
        .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
        .notes{margin-top:14px;border-top:1px solid #d1d5db;padding-top:8px;font-size:9.5px;color:#4b5563}
        .sig{margin-top:26px;display:flex;justify-content:space-between;font-size:10.5px;font-weight:600}
        @page{size:A4 landscape;margin:12mm}
        @media print{
            body{background:#fff;padding:0}
            .a4-page{border:none;border-radius:0;padding:6mm 8mm;max-width:100%}
            .no-print{display:none!important}
            tr{break-inside:avoid}
            thead{display:table-header-group}
        }
    </style>
</head>
<body>
<div class="a4-page">
    <div class="top-bar">
        <div class="brand">
            @if(!empty($tenant?->logo_url))
                <img src="{{ $tenant->logo_url }}" alt="{{ $tenant->name }}">
            @endif
            <div>
                <h1>{{ $tenant->name }} — Financial &amp; Business Report</h1>
                <p>Branch: <strong>{{ $label }}</strong> &bull; Period: <strong>{{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</strong> &bull; Currency: INR @if($tenant->gstin) &bull; GSTIN: {{ $tenant->gstin }} @endif &bull; Generated {{ $today->format('d M Y, g:i A') }}</p>
            </div>
        </div>
        <button type="button" class="btn-print no-print" onclick="window.print()">Print / Save A4 PDF</button>
    </div>

    <div class="kpi-grid">
        <div class="kpi"><div class="lbl">Cash Collected</div><div class="val">₹{{ number_format($netCollection,2) }}</div><div class="sub">Gross ₹{{ number_format($grossReceipts,0) }} · Ref ₹{{ number_format($refundsVal,0) }}</div></div>
        <div class="kpi"><div class="lbl">Operating Exp (OpEx)</div><div class="val">₹{{ number_format($opexVal,2) }}</div><div class="sub">{{ $expenseRatio }}% of cash collected</div></div>
        <div class="kpi profit"><div class="lbl">Operating Profit</div><div class="val">₹{{ number_format($opProfit,2) }}</div><div class="sub">{{ $opMargin }}% Operating Margin</div></div>
        <div class="kpi"><div class="lbl">Net Cash Surplus</div><div class="val">₹{{ number_format($cashSurplus,2) }}</div><div class="sub">After CapEx ₹{{ number_format($capexVal,0) }}</div></div>
        <div class="kpi"><div class="lbl">Closing Dues</div><div class="val">₹{{ number_format($closingDues,2) }}</div><div class="sub">Opening ₹{{ number_format($openingDues,0) }}</div></div>
    </div>

    <div class="strip">
        <div><span>Gross Billed</span><strong>₹{{ number_format($grossSales,0) }}</strong></div>
        <div><span>Discounts</span><strong>₹{{ number_format($discountsVal,0) }}</strong></div>
        <div><span>Net Billed</span><strong>₹{{ number_format($netBilling,0) }}</strong></div>
        <div><span>GST / Tax</span><strong>₹{{ number_format($taxVal,0) }}</strong></div>
        <div><span>PT Comm.</span><strong>₹{{ number_format($ptCommVal,0) }}</strong></div>
        <div><span>Active (Ret.)</span><strong>{{ $kpiRows['Total Active Members'] ?? 0 }} ({{ $kpiRows['Retention Rate (%)'] ?? '0%' }})</strong></div>
    </div>

    <div class="cols-3">
        <div class="card">
            <h3>Revenue by Source</h3>
            @forelse($serviceRows as $sRow)
                <div class="kv"><span>{{ $sRow[1] }}</span><strong>₹{{ number_format((float)($sRow[3] ?? 0), 0) }}</strong></div>
            @empty
                <p style="font-size:10px;color:#6b7280">No revenue</p>
            @endforelse
            @if($collectorRows->isNotEmpty())
                <h3 style="margin-top:8px">Collected By Staff</h3>
                @foreach($collectorRows as $cRow)
                    <div class="kv"><span>{{ $cRow[1] }}</span><strong>₹{{ number_format((float)($cRow[3] ?? 0), 0) }}</strong></div>
                @endforeach
            @endif
        </div>
        <div class="card">
            <h3>Payment Mode Split</h3>
            @forelse($modeRows as $mRow)
                <div class="kv"><span>{{ $mRow[0] }}</span><strong>₹{{ number_format((float)($mRow[3] ?? 0), 0) }}</strong></div>
            @empty
                <p style="font-size:10px;color:#6b7280">No payments</p>
            @endforelse
            <h3 style="margin-top:8px">Outstanding Ageing</h3>
            @foreach($ageingBuckets as $bLbl => $bAmt)
                <div class="kv"><span>{{ $bLbl }}</span><strong>₹{{ number_format($bAmt, 0) }}</strong></div>
            @endforeach
        </div>
        <div class="card">
            <h3>Expenses by Category</h3>
            @forelse($expenseByCat as $expCat)
                <div class="kv"><span>{{ $expCat['category'] }} ({{ $expCat['type'] }})</span><strong>₹{{ number_format($expCat['total'], 0) }}</strong></div>
            @empty
                <p style="font-size:10px;color:#6b7280">No expenses</p>
            @endforelse
        </div>
    </div>

    @foreach($sheets as $name => [$columns, $rows])
        <div class="sheet">
            <h2><span>{{ $name }}</span><span style="font-weight:400;color:#6b7280">{{ count($rows) }} row(s)</span></h2>
            <table>
                <thead><tr>@foreach($columns as $col)<th class="{{ in_array($col,$money) ? 'num' : '' }}">{{ $col }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr>@foreach($row as $i => $cell)
                        @if(in_array($columns[$i],$money) && $name !== 'Membership KPIs' && ($cell === null || is_int($cell) || is_float($cell) || is_numeric($cell)))
                            <td class="num">{{ $cell === null ? '—' : '₹'.number_format((float)$cell,2) }}</td>
                        @elseif(in_array($columns[$i],$money))
                            <td class="num">{{ is_numeric($cell) && in_array($row[0] ?? '', ['Avg Membership Sale Value', 'Revenue per Active Member'], true) ? '₹'.number_format((float)$cell, 2) : ($cell ?? '—') }}</td>
                        @else
                            <td>{{ $cell ?? '—' }}</td>
                        @endif
                    @endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" style="text-align:center;color:#6b7280">No records for this period.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endforeach

    <div class="notes">
        <strong>Basis of Preparation:</strong>
        @foreach(\App\Services\FinanceRegister::NOTES as $note)
            <div>&bull; {{ $note }}</div>
        @endforeach
    </div>
    <div class="sig">
        <span>Prepared by: ________________________</span>
        <span>Authorised Signatory / CA Review: ________________________</span>
    </div>
</div>
</body>
</html>
@else
<x-app-layout header="Financial &amp; Business Performance Report">
<style>
.fr{max-width:1420px;margin:auto}
.fr-print-only{display:none}
@media print{
    @page{size:A4 landscape;margin:8mm}
    html,body{margin:0!important;padding:0!important;background:white!important;width:100%!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body *:not(:has(.fr),.fr,.fr *){display:none!important}
    body:has(.fr),body *:has(.fr):not(.fr-kpi-grid):not(.fr-strip-grid):not(.fr-breakdown-grid):not(.fr-insights-grid){display:block!important;margin:0!important;padding:0!important;width:100%!important;max-width:100%!important;height:auto!important;overflow:visible!important;background:white!important}
    .fr *{color:#111827!important;background:white!important;border-color:#d1d5db!important;box-shadow:none!important}
    .fr .screen{display:none!important}
    .fr-print-only{display:block!important}
    .fr .fr-kpi-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:8px!important}
    .fr .fr-strip-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:6px!important}
    .fr .fr-breakdown-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:10px!important}
    .fr .fr-insights-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}
    .fr .fr-exp-scroll{max-height:none!important;overflow:visible!important}
    .fr .fr-sheet{break-before:page;padding:0!important;border:1px solid #d1d5db!important;margin-top:8px!important}
    .fr td,.fr th{white-space:normal;overflow-wrap:anywhere;padding:4px 6px!important;font-size:9.5px!important}
    .fr tr{break-inside:avoid}.fr thead{display:table-header-group}
}
</style>

<main class="fr space-y-5">
    <!-- Top Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-3 border-b border-line">
        <div class="flex items-center gap-3.5">
            @if(!empty($tenant?->logo_url))
                <img src="{{ $tenant->logo_url }}" alt="{{ $tenant->name }}" class="h-12 w-12 rounded-xl object-contain bg-white border border-line p-1 shrink-0">
            @endif
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h1 class="text-xl sm:text-2xl font-bold text-fg dark:text-white tracking-tight">Financial &amp; Business Performance</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-accent/15 text-accent border border-accent/25">{{ $label }}</span>
                    @if($category !== 'all')
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-sky-500/15 text-sky-400 border border-sky-500/25">{{ $category }}</span>
                    @endif
                    @if($method !== 'all')
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-500/15 text-indigo-400 border border-indigo-500/25">{{ $method }}</span>
                    @endif
                </div>
                <p class="text-xs text-fg-muted mt-1">
                    {{ $tenant->name }} &bull; Period: <strong class="text-fg dark:text-white">{{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</strong> &bull; INR
                    @if($tenant->gstin) &bull; GSTIN: {{ $tenant->gstin }} @endif
                    &bull; Generated {{ $today->format('d M Y, g:i A') }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2 flex-wrap screen">
            @if($print)
                <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-accent text-white text-xs font-semibold cursor-pointer">Print / Save A4 PDF</button>
            @else
                <a href="{{ route('app.finance.balance-sheet') }}" class="px-3 py-2 rounded-xl bg-surface border border-line text-xs font-semibold text-fg-muted hover:text-fg transition-colors">Legacy Summary</a>
                <a target="_blank" href="{{ route('app.finance.register',$params+['format'=>'pdf']) }}" class="px-3.5 py-2 rounded-xl bg-surface border border-line text-xs font-semibold text-fg hover:bg-raised transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    A4 Print / PDF
                </a>
                <a href="{{ route('app.finance.register',$params+['format'=>'xlsx']) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Export CA Excel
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
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-xs font-semibold text-fg-muted mr-1">Period:</span>
                @foreach([
                    ['Today', $todayStr, $todayStr],
                    ['7 Days', $weekFrom, $todayStr],
                    ['This Month', $thisMonthFrom, $todayStr],
                    ['Last Month', $lastMonthFrom, $lastMonthTo],
                    ['This Quarter', $qtrFrom, $todayStr],
                    ['This Year', $yearFrom, $todayStr],
                ] as [$pLabel, $pFrom, $pTo])
                    <a href="{{ route('app.finance.register', ['tab'=>$active,'from'=>$pFrom,'to'=>$pTo,'branch'=>$branch ?? 'all','category'=>$category,'method'=>$method]) }}"
                       class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors {{ ($from === $pFrom && $to === $pTo) ? 'bg-accent text-white border-accent' : 'bg-raised border-line text-fg-muted hover:text-fg' }}">{{ $pLabel }}</a>
                @endforeach
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-2.5 items-end">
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
                        <option value="">Custom</option>
                        @for($y=$today->year-($today->month<4?1:0);$y>=2020;$y--)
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
                    <label class="block text-[11px] font-semibold text-fg-muted mb-1">Revenue Category</label>
                    <select name="category" aria-label="Revenue Category" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                        @foreach(['all'=>'All Categories','Membership'=>'Membership','PT'=>'Personal Training','POS'=>'Supplements / POS','Services'=>'Services','Fuel Bar'=>'Fuel Bar'] as $cVal=>$cLbl)
                            <option value="{{ $cVal }}" @selected($category===$cVal)>{{ $cLbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-fg-muted mb-1">Payment Mode</label>
                    <select name="method" aria-label="Payment Method" class="w-full rounded-xl bg-raised border border-line px-3 py-2 text-xs text-fg dark:text-white">
                        @foreach(['all'=>'All Modes','UPI'=>'UPI','CASH'=>'Cash','CARD'=>'Card','BANK_TRANSFER'=>'Bank Transfer','CHEQUE'=>'Cheque','ONLINE'=>'Online','RAZORPAY'=>'Razorpay'] as $mVal=>$mLbl)
                            <option value="{{ $mVal }}" @selected($method===$mVal)>{{ $mLbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-accent hover:opacity-90 text-white text-xs font-semibold cursor-pointer">Apply Filter</button>
                </div>
            </div>
        </form>

        <!-- Navigation Tabs -->
        <nav class="flex items-center gap-1 overflow-x-auto pb-1 border-b border-line screen">
            @foreach($sheets as $tab=>$sheet)
                @php
                    $rowCount = count($sheet[1] ?? []);
                    $showBadge = !in_array($tab, ['Overview', 'Breakdown', 'Payment modes', 'Membership KPIs', 'Monthly P&L'], true) && $rowCount > 0;
                @endphp
                <a href="{{ route('app.finance.register',$params+['tab'=>$tab]) }}"
                   class="px-3 py-2 rounded-t-xl text-xs font-semibold whitespace-nowrap transition-colors flex items-center gap-1.5 {{ $active===$tab ? 'bg-surface text-accent border border-b-0 border-line' : 'text-fg-muted hover:text-fg' }}"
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
        <div class="fr-kpi-grid grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <!-- Net Collection -->
            <a href="{{ route('app.finance.register',$params+['tab'=>'Collections']) }}" class="rounded-2xl bg-surface border border-line p-4 hover:border-emerald-500/40 transition-colors block">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Actual Cash Collected</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/15 text-emerald-400">Net In</span>
                </div>
                <div class="text-xl font-bold text-emerald-400 mt-2 tabular-nums">₹{{ number_format($netCollection, 2) }}</div>
                <div class="text-[11px] text-fg-muted mt-1.5 flex justify-between">
                    <span>Gross: ₹{{ number_format($grossReceipts, 0) }}</span>
                    <span class="{{ $refundsVal > 0 ? 'text-amber-400' : '' }}">Ref: −₹{{ number_format($refundsVal, 0) }}</span>
                </div>
            </a>

            <!-- Operating Expenses -->
            <a href="{{ route('app.finance.register',$params+['tab'=>'Expenses']) }}" class="rounded-2xl bg-surface border border-line p-4 hover:border-rose-500/40 transition-colors block">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Operating Expenses</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-400">OpEx</span>
                </div>
                <div class="text-xl font-bold text-rose-400 mt-2 tabular-nums">₹{{ number_format($opexVal, 2) }}</div>
                <div class="text-[11px] text-fg-muted mt-1.5 flex justify-between">
                    <span>CapEx: ₹{{ number_format($capexVal, 0) }}</span>
                    <span>{{ $expenseRatio }}% of cash</span>
                </div>
            </a>

            <!-- Operating Profit (EBITDA) -->
            <div class="rounded-2xl border p-4 {{ $opProfit >= 0 ? 'bg-emerald-500/10 border-emerald-500/30' : 'bg-rose-500/10 border-rose-500/30' }}">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold {{ $opProfit >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">Operating Profit</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $opProfit >= 0 ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300' }}">{{ $opMargin }}%</span>
                </div>
                <div class="text-xl font-extrabold mt-2 tabular-nums {{ $opProfit >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">
                    {{ $opProfit < 0 ? '−' : '' }}₹{{ number_format(abs($opProfit), 2) }}
                </div>
                <div class="text-[11px] text-fg-muted mt-1.5">Net Collection − OpEx</div>
            </div>

            <!-- Net Cash Surplus (after CapEx) -->
            <div class="rounded-2xl bg-surface border border-line p-4">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Net Cash Surplus</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-sky-500/15 text-sky-400">{{ $netMargin }}%</span>
                </div>
                <div class="text-xl font-bold mt-2 tabular-nums {{ $cashSurplus >= 0 ? 'text-fg dark:text-white' : 'text-rose-400' }}">
                    {{ $cashSurplus < 0 ? '−' : '' }}₹{{ number_format(abs($cashSurplus), 2) }}
                </div>
                <div class="text-[11px] text-fg-muted mt-1.5">After OpEx + CapEx (₹{{ number_format($expensesVal, 0) }})</div>
            </div>

            <!-- Outstanding Dues -->
            <a href="{{ route('app.finance.register',$params+['tab'=>'Ageing']) }}" class="rounded-2xl bg-surface border border-line p-4 hover:border-amber-500/40 transition-colors block">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-fg-muted">Closing Dues</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-500/15 text-amber-400 screen">Ageing &rarr;</span>
                </div>
                <div class="text-xl font-bold text-amber-400 mt-2 tabular-nums">₹{{ number_format($closingDues, 2) }}</div>
                <div class="text-[11px] text-fg-muted mt-1.5 flex justify-between">
                    <span>Open: ₹{{ number_format($openingDues, 0) }}</span>
                    <span>90+d: ₹{{ number_format($ageingBuckets['90+ days'], 0) }}</span>
                </div>
            </a>
        </div>

        <!-- Secondary Accounting Strip -->
        <div class="fr-strip-grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 text-xs">
            <div class="rounded-xl bg-surface border border-line px-3 py-2 flex items-center justify-between">
                <span class="text-fg-muted">Gross Billed</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($grossSales, 0) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3 py-2 flex items-center justify-between">
                <span class="text-fg-muted">Discounts</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($discountsVal, 0) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3 py-2 flex items-center justify-between">
                <span class="text-fg-muted">Net Billed</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($netBilling, 0) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3 py-2 flex items-center justify-between">
                <span class="text-fg-muted">Tax (GST)</span>
                <strong class="text-fg dark:text-white tabular-nums">₹{{ number_format($taxVal, 0) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3 py-2 flex items-center justify-between">
                <span class="text-fg-muted">PT Commissions</span>
                <strong class="text-amber-400 tabular-nums">₹{{ number_format($ptCommVal, 0) }}</strong>
            </div>
            <div class="rounded-xl bg-surface border border-line px-3 py-2 flex items-center justify-between">
                <span class="text-fg-muted">Active / Retention</span>
                <strong class="text-emerald-400 tabular-nums">{{ $kpiRows['Total Active Members'] ?? 0 }} ({{ $kpiRows['Retention Rate (%)'] ?? '0%' }})</strong>
            </div>
        </div>

        @unless($print)
        <!-- Visual Charts Row -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 screen">
            <!-- Monthly Income vs Expense & Profit Chart -->
            <div class="lg:col-span-2 rounded-2xl bg-surface border border-line p-4">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white">6-Month Income vs Expenses &amp; Operating Profit</h3>
                        <p class="text-[11px] text-fg-muted">Net cash collected vs operating expenses (excludes CapEx)</p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Monthly P&L']) }}" class="text-[11px] font-semibold text-accent hover:underline">Full P&amp;L Table &rarr;</a>
                </div>
                <div class="h-56">
                    <canvas id="frMonthlyChart"></canvas>
                </div>
            </div>

            <!-- Outstanding Ageing & Revenue Mix Chart -->
            <div class="rounded-2xl bg-surface border border-line p-4 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <h3 class="text-sm font-semibold text-fg dark:text-white">Outstanding Ageing</h3>
                        <p class="text-[11px] text-fg-muted">Pending dues by age bucket</p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Ageing']) }}" class="text-[11px] font-semibold text-accent hover:underline">Ageing Report &rarr;</a>
                </div>
                <div class="h-56">
                    <canvas id="frAgeingChart"></canvas>
                </div>
            </div>
        </div>
        @endunless

        <!-- Visual Breakdown: Income Sources, Payment Modes, Expense Categories -->
        <div class="fr-breakdown-grid grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Revenue by Service -->
            <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Revenue by Source</h3>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Package Sales']) }}" class="text-[11px] font-semibold text-accent hover:underline screen">By Package &rarr;</a>
                </div>
                <div class="space-y-2.5 text-xs">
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
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Payment modes']) }}" class="text-[11px] font-semibold text-accent hover:underline screen">Details &rarr;</a>
                </div>
                <div class="space-y-2.5 text-xs">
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

            <!-- Top Expense Categories (OpEx vs CapEx tagged) -->
            <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Expenses by Category</h3>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Expenses']) }}" class="text-[11px] font-semibold text-accent hover:underline screen">All Expenses &rarr;</a>
                </div>
                <div class="fr-exp-scroll space-y-2 text-xs max-h-64 overflow-y-auto pr-1">
                    @forelse($expenseByCat as $expCat)
                        @php
                            $ePct = $expensesVal > 0 ? round(($expCat['total'] / $expensesVal) * 100, 1) : 0;
                        @endphp
                        <div>
                            <div class="flex items-center justify-between mb-1 gap-2">
                                <span class="font-semibold text-fg dark:text-white truncate">
                                    {{ $expCat['category'] }}
                                    <span class="px-1 py-0.2 rounded text-[9px] font-semibold {{ $expCat['type'] === 'CapEx' ? 'bg-sky-500/15 text-sky-400' : 'bg-raised text-fg-muted' }}">{{ $expCat['type'] }}</span>
                                </span>
                                <span class="tabular-nums text-fg-muted shrink-0"><strong class="text-rose-400">₹{{ number_format($expCat['total'], 0) }}</strong> ({{ $ePct }}%)</span>
                            </div>
                            <div class="w-full h-1.5 rounded-full bg-raised overflow-hidden">
                                <div class="h-full rounded-full {{ $expCat['type'] === 'CapEx' ? 'bg-sky-500/80' : 'bg-rose-500/80' }}" style="width: {{ max(2, $ePct) }}%"></div>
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
            $projectedWithHalfDues = $opProfit + ($closingDues * 0.5);
        @endphp

        <!-- Growth & Actionable Focus Insights -->
        <div class="rounded-2xl bg-surface border border-line p-4 space-y-3">
            <div class="flex items-center justify-between flex-wrap gap-2">
                <div>
                    <h3 class="text-sm font-semibold text-fg dark:text-white">Growth &amp; Focus Insights</h3>
                    <p class="text-[11px] text-fg-muted">Actionable levers to improve operating margin, dues recovery, and member retention</p>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-500/15 text-sky-400 border border-sky-500/30">
                    Avg Ticket: ₹{{ number_format($avgReceipt, 0) }} ({{ $collectionCnt }} receipts)
                </span>
            </div>

            <div class="fr-insights-grid grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                <div class="rounded-xl bg-amber-500/10 border border-amber-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-400">Cash Recovery Focus</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">₹{{ number_format($closingDues, 0) }} Pending Dues</div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            Across <strong>{{ $outstandingCnt }}</strong> member(s). Collecting 50% lifts Operating Profit to <strong class="text-emerald-400">₹{{ number_format($projectedWithHalfDues, 0) }}</strong>.
                        </p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Ageing']) }}" class="text-[11px] font-semibold text-amber-400 hover:underline screen">Follow up Dues &rarr;</a>
                </div>

                <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">High-Margin Upsell</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">PT Share: {{ $ptShare }}% (₹{{ number_format($ptRec, 0) }})</div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            @if($posRec <= 0)
                                Supplements / POS sales are ₹0 this period — pitching whey &amp; add-ons adds high-margin revenue.
                            @else
                                Supplements / POS added <strong>₹{{ number_format($posRec, 0) }}</strong>. Target 25–30% PT + POS share.
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('app.pt.index') }}" class="text-[11px] font-semibold text-emerald-400 hover:underline screen">Open Personal Training &rarr;</a>
                </div>

                <div class="rounded-xl bg-rose-500/10 border border-rose-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-rose-400">Cost Control</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">
                            {{ $topExpCat ? \Illuminate\Support\Str::limit($topExpCat['category'], 24) : 'No Expenses Yet' }}
                        </div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            @if($topExpCat)
                                {{ $topExpPct }}% (₹{{ number_format($topExpCat['total'], 0) }}) of total spend. OpEx ratio is <strong>{{ $expenseRatio }}%</strong> of collection.
                            @else
                                Record rent, salaries &amp; utilities to track true operating margin.
                            @endif
                        </p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Expenses']) }}" class="text-[11px] font-semibold text-rose-400 hover:underline screen">Review Expenses &rarr;</a>
                </div>

                <div class="rounded-xl bg-indigo-500/10 border border-indigo-500/25 p-3.5 flex flex-col justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-bold uppercase tracking-wider text-indigo-400">Retention &amp; Refunds</span>
                        <div class="font-bold text-fg dark:text-white text-sm mt-1">Refund Rate: {{ $refundRate }}% &bull; Churn: {{ $kpiRows['Churn Rate (%)'] ?? '0%' }}</div>
                        <p class="text-[11px] text-fg-muted mt-1 leading-relaxed">
                            New: <strong>{{ $kpiRows['New Memberships Sold'] ?? 0 }}</strong> &bull; Renewals: <strong>{{ $kpiRows['Renewals'] ?? 0 }}</strong> &bull; Expiring (30d): <strong>{{ $kpiRows['Upcoming Expirations (30d)'] ?? 0 }}</strong>.
                        </p>
                    </div>
                    <a href="{{ route('app.finance.register',$params+['tab'=>'Membership KPIs']) }}" class="text-[11px] font-semibold text-indigo-400 hover:underline screen">View Membership KPIs &rarr;</a>
                </div>
            </div>
        </div>

        @if(count($sheets['Review'][1]))
            <div class="p-3.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs flex items-center justify-between gap-3">
                <span><strong>{{ count($sheets['Review'][1]) }}</strong> record(s) need reconciliation review.</span>
                <a href="{{ route('app.finance.register',$params+['tab'=>'Review']) }}" class="font-semibold underline shrink-0 screen">View Review Tab &rarr;</a>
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
                                    @foreach(['Cash','UPI','Card','Bank','Razorpay','Other'] as $mOpt)<option>{{ $mOpt }}</option>@endforeach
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
                                @if(in_array($columns[$i],$money) && $name !== 'Membership KPIs' && ($cell === null || is_int($cell) || is_float($cell) || is_numeric($cell)))
                                    <td class="py-2.5 px-3 text-right tabular-nums font-medium text-fg dark:text-white whitespace-nowrap">{{ $cell === null ? '—' : '₹'.number_format((float) $cell,2) }}</td>
                                @elseif(in_array($columns[$i],$money))
                                    <td class="py-2.5 px-3 text-right tabular-nums font-medium text-fg dark:text-white whitespace-nowrap">{{ is_numeric($cell) && in_array($row[0] ?? '', ['Avg Membership Sale Value', 'Revenue per Active Member'], true) ? '₹'.number_format((float) $cell, 2) : ($cell ?? '—') }}</td>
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
        <h2 class="text-xs font-semibold uppercase tracking-wider text-fg-muted mb-2">Basis of Preparation (Accounting Policy)</h2>
        @foreach(\App\Services\FinanceRegister::NOTES as $note)
            <p class="text-[11px] text-fg-muted leading-relaxed">&bull; {{ $note }}</p>
        @endforeach
        @if($print)
            <div class="mt-8 pt-6 border-t border-line flex justify-between text-xs">
                <span>Prepared by: ________________________</span>
                <span>Authorised Signatory / CA Review: ________________________</span>
            </div>
        @endif
    </div>
</main>

@if(!$print && $active === 'Overview')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;
    const isDark = document.documentElement.classList.contains('dark');
    const gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.08)';
    const textColor = isDark ? '#9ca3af' : '#4b5563';

    const monthlyCtx = document.getElementById('frMonthlyChart');
    if (monthlyCtx) {
        const mRows = @json($monthlyRows->values());
        new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: mRows.map(r => r[0]),
                datasets: [
                    { label: 'Net Collection', data: mRows.map(r => r[3]), backgroundColor: 'rgba(16, 185, 129, 0.75)', borderRadius: 4 },
                    { label: 'Operating Expenses', data: mRows.map(r => r[4]), backgroundColor: 'rgba(244, 63, 94, 0.75)', borderRadius: 4 },
                    { label: 'Operating Profit', data: mRows.map(r => r[6]), type: 'line', borderColor: '#38bdf8', backgroundColor: '#38bdf8', tension: 0.25, borderWidth: 2, pointRadius: 3 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { labels: { color: textColor, boxWidth: 12, font: { size: 11 } } } },
                scales: {
                    x: { ticks: { color: textColor, font: { size: 11 } }, grid: { display: false } },
                    y: { ticks: { color: textColor, font: { size: 11 }, callback: v => '₹' + Number(v).toLocaleString('en-IN') }, grid: { color: gridColor } }
                }
            }
        });
    }

    const ageingCtx = document.getElementById('frAgeingChart');
    if (ageingCtx) {
        const aData = @json(array_values($ageingBuckets));
        new Chart(ageingCtx, {
            type: 'bar',
            data: {
                labels: ['0–30d', '31–60d', '61–90d', '90+d'],
                datasets: [{
                    label: 'Due (₹)',
                    data: aData,
                    backgroundColor: ['#f59e0b', '#f97316', '#ef4444', '#991b1b'],
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { color: textColor, font: { size: 11 } }, grid: { display: false } },
                    y: { ticks: { color: textColor, font: { size: 11 }, callback: v => '₹' + Number(v).toLocaleString('en-IN') }, grid: { color: gridColor } }
                }
            }
        });
    }
});
</script>
@endif
</x-app-layout>
@endif