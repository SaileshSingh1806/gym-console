@php
    $print = $format === 'pdf';
    $params = compact('from','to','branch');
    $active = is_string(request('tab')) && array_key_exists(request('tab'),$sheets) ? request('tab','Overview') : 'Overview';
    $money = ['Gross','Discount','Tax','Credit','Billed','Received','Refunds','Net','Opening','Bill','Paid to date','Credits','Closing','Amount','Refund','Value','Difference'];
@endphp
<x-app-layout header="Financial Report">
<style>
.fr{max-width:1380px;margin:auto;padding:22px;font-size:14px;--line:color-mix(in srgb,currentColor 15%,transparent);--bg:color-mix(in srgb,currentColor 4%,transparent)}
.fr h1{font-size:26px;letter-spacing:-.03em;font-weight:700}.fr h2{font-size:18px;font-weight:650;margin:14px 0}
.fr .row{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.fr .tools{justify-content:space-between}
.fr .box{border:1px solid var(--line);border-radius:14px;padding:18px;margin:18px 0}
.fr :is(input,select,button,.btn){min-height:42px;max-width:100%;border:1px solid var(--line);border-radius:8px;padding:9px 13px;color:inherit;background-color:var(--bg);font-size:14px}
.fr select{padding-right:32px}.fr option{color:CanvasText;background:Canvas}
.fr .primary{background:#bb2332;color:white;font-weight:600}.fr .tabs{display:flex;gap:20px;overflow:auto;border-bottom:1px solid var(--line)}
.fr .tabs a{white-space:nowrap;padding:14px 1px;font-weight:600}.fr [aria-current=page]{border-bottom:3px solid #d72d43}
.fr .scroll{overflow:auto}.fr table{width:100%;font-size:13px;text-align:left;border-collapse:collapse}
.fr td,.fr th{padding:13px 12px;border-bottom:1px solid var(--line);white-space:nowrap}
.fr th{background:var(--bg);font-weight:600}.fr .num{text-align:right;font-variant-numeric:tabular-nums}
.fr .muted{opacity:.76;font-size:13px;line-height:1.65}.fr .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(205px,1fr));gap:12px;margin:18px 0}
.fr .metric{padding:16px;border:1px solid var(--line);border-radius:12px}.fr .metric strong{display:block;font-size:22px;margin-top:5px}
.fr .metric:hover{background:var(--bg)}.fr .notice{padding:12px 0;font-weight:600}
@media(max-width:600px){.fr{padding:12px}.fr .box{padding:12px}.fr .cards{grid-template-columns:1fr 1fr}.fr .metric{padding:10px;overflow-wrap:anywhere}.fr .metric strong{font-size:16px}}
@media print{
    @page{size:A4 landscape;margin:12mm}
    body *:not(:has(.fr),.fr,.fr *){display:none!important}
    body:has(.fr),body *:has(.fr){display:block!important;margin:0!important;padding:0!important;overflow:visible!important;width:100%!important;height:auto!important}
    .fr,.fr *{color:black!important;background:white!important;overflow:visible!important}
    .fr .screen{display:none!important}.fr .box{break-before:page;padding:0;border:none}
    .fr td,.fr th{white-space:normal;overflow-wrap:anywhere;padding:5px;font-size:10px}
    .fr tr{break-inside:avoid}.fr thead{display:table-header-group}
}
</style>
<main class="fr">
    <div class="row tools">
        <div><h1>Financial Report</h1>
            <p class="muted">{{ $tenant->name }} · {{ $label }} · {{ $from }} – {{ $to }} · INR</p>
            <p class="muted">Generated {{ $today->format('d M Y, g:i A T') }} @if($tenant->gstin) · GSTIN {{ $tenant->gstin }} @endif</p>
        </div>
        <div class="row screen">
            @if($print)
                <button class="primary" onclick="window.print()">Print / Save PDF</button>
            @else
                <a href="{{ route('app.finance.balance-sheet') }}">Legacy summary</a>
                <a class="btn" target="_blank" href="{{ route('app.finance.register',$params+['format'=>'pdf']) }}">Print / PDF</a>
                <a class="btn primary" href="{{ route('app.finance.register',$params+['format'=>'xlsx']) }}">Export Excel</a>
            @endif
        </div>
    </div>
    @if(session('finance_saved'))<p class="notice" role="status">{{ session('finance_saved') }}</p>@endif
    @if($errors->any())<p class="notice" role="alert">{{ $errors->first() }}</p>@endif
    @unless($print)
        <form class="row box" method="get">
            <input type="hidden" name="tab" value="{{ $active }}">
            <label>From <input type="date" name="from" required value="{{ $from }}"></label>
            <label>To <input type="date" name="to" required value="{{ $to }}"></label>
            <select name="fy" aria-label="Financial year">
                <option value="">Custom dates</option>
                @for($y=$today->year-($today->month<4?1:0);$y>=2000;$y--)
                    <option value="{{ $y }}">FY {{ $y }}–{{ $y+1 }}</option>
                @endfor
            </select>
            <select name="branch" aria-label="Branch">
                @unless(\App\Services\TenantContext::getBranchId())<option value="">All branches</option>@endunless
                @foreach($branches as $b)
                    @if(!\App\Services\TenantContext::getBranchId() || $b->id == $branch)
                        <option value="{{ $b->id }}" @selected($branch==$b->id)>{{ $b->name }}</option>
                    @endif
                @endforeach
            </select>
            <button class="primary">Apply</button>
        </form>
        <nav class="tabs">
            @foreach($sheets as $tab=>$sheet)
                <a href="{{ route('app.finance.register',$params+['tab'=>$tab]) }}" @if($active===$tab) aria-current="page" @endif>{{ $tab }}</a>
            @endforeach
        </nav>
    @endunless
    @if($active==='Overview' || $print)
        <div class="cards">
            @foreach([3=>'Sales',4=>'Collections',5=>'Refunds',6=>'Payment modes',7=>'Expenses',8=>'Expenses',9=>'Outstanding',10=>'Outstanding'] as $index=>$link)
                <a class="metric" href="{{ route('app.finance.register',$params+['tab'=>$link]) }}">
                    <span class="muted">{{ $sheets['Overview'][1][$index][0] }}</span><strong>₹{{ number_format($sheets['Overview'][1][$index][1],2) }}</strong>
                </a>
            @endforeach
        </div>
        @if(count($sheets['Review'][1]))<p class="notice">{{ count($sheets['Review'][1]) }} records need reconciliation. See Review before sharing.</p>@endif
    @endif
    @if(!$print && $active==='Refunds' && auth()->user()->hasPermission('payments.refund'))
        <section class="box">
            <h2>Record past refund</h2>
            <p>Use only for money already returned on a membership or PT receipt. Find the original invoice in Collections.</p>
            <p class="muted">This does not send money, cancel a package or reopen dues. Do not also enter an expense or reverse the receipt.</p>
            <form method="get" class="row mt-3">
                @foreach($params as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <input type="hidden" name="tab" value="Refunds">
                <input name="receipt" required placeholder="Original invoice number" value="{{ request('receipt') }}">
                <button>Find receipt</button>
            </form>
            @if($receipt)
                <p class="notice">{{ $receipt->member?->full_name }} · {{ $receipt->payment_date?->format('d M Y') }} · Original ₹{{ $receipt->amount }} · Refundable ₹{{ number_format($receipt->available,2) }}</p>
                @if($receipt->available>0)
                    <form method="post" action="{{ route('app.finance.record-refund') }}">
                        @csrf
                        <input type="hidden" name="payment_id" value="{{ $receipt->id }}">
                        <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <div class="row">
                            <label>Amount ₹ <input type="number" name="amount" step=".01" min=".01" max="{{ $receipt->available }}" required></label>
                            <label>Refund date <input type="date" name="refunded_on" min="{{ $receipt->payment_date?->toDateString() }}" max="{{ $today->toDateString() }}" required></label>
                            <select name="method" required aria-label="Refund method"><option value="">Refund method</option>
                                @foreach(['Cash','UPI','Card','Bank','Razorpay','Other'] as $method)<option>{{ $method }}</option>@endforeach
                            </select>
                            <input name="reference" placeholder="UTR / cash voucher no." maxlength="100" required>
                            <input name="reason" placeholder="Refund reason" maxlength="500" required>
                        </div>
                        <div class="row mt-3"><label><input style="min-height:0" type="checkbox" name="confirmed" required> I have verified the money was already returned.</label>
                            <button class="primary">Record refund</button>
                        </div>
                    </form>
                @endif
            @elseif(request('receipt'))<p class="notice">No eligible receipt found in this branch.</p>@endif
        </section>
    @endif
    @foreach($sheets as $name=>[$columns,$rows])
        @continue(!$print && $active!==$name)
        <section class="box">
            <h2>{{ $name }} @if($name==='Outstanding') · Reconstructed balances @endif</h2>
            <div class="scroll"><table>
                <thead><tr>@foreach($columns as $col)<th @class(['num'=>in_array($col,$money)])>{{ $col }}</th>@endforeach</tr></thead>
                <tbody>
                @forelse($rows as $row)
                    <tr>@foreach($row as $i=>$cell)
                        @if(in_array($columns[$i],$money))
                            <td class="num">{{ $cell === null ? '—' : number_format($cell,2) }}</td>
                        @else
                            <td>
                                @if(!$print && $name==='Collections' && $i===1 && $row[9] && auth()->user()->hasPermission('payments.refund'))
                                    <a class="underline" href="{{ route('app.finance.register',$params+['tab'=>'Refunds','receipt'=>$cell]) }}">{{ $cell }}</a>
                                @else
                                    {{ $cell ?? '—' }}
                                @endif
                            </td>
                        @endif
                    @endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}">No records for this period.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    @endforeach
    <h2>Basis of preparation</h2>
    @foreach(\App\Services\FinanceRegister::NOTES as $note)<p class="muted">{{ $note }}</p>@endforeach
    @if($print)<p class="mt-8">Authorised signatory ____________________</p>@endif
</main>
</x-app-layout>
