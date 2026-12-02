<x-app-layout :header="$tenant->name">
    <div class="max-w-3xl mx-auto pb-28 px-1 sm:px-4 space-y-5">
        <header class="pt-2">
            <h1 class="text-2xl font-semibold text-fg tracking-tight">My Payslips</h1>
            <p class="text-sm text-fg-muted mt-1">View your salary statements and payment history.</p>
        </header>
        @if($latest)
            <section class="rounded-xl border border-line bg-surface p-4 sm:p-5 space-y-4">
                <div>
                    <p class="text-sm text-fg-muted">Latest salary · {{ $latest->formatted_period }}</p>
                    <p class="text-3xl font-semibold text-fg tabular-nums mt-1">₹{{ number_format((float) $latest->net_salary, 2) }}</p>
                    <p class="text-sm text-fg-muted mt-1">Paid{{ $latest->paid_at ? ' on '.$latest->paid_at->format('d M Y') : '' }}</p>
                </div>
                <dl class="border-t border-line pt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-fg-muted">Basic salary</dt><dd class="text-fg tabular-nums">₹{{ number_format((float) $latest->basic_salary, 2) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-fg-muted">Deductions</dt><dd class="text-fg tabular-nums">₹{{ number_format((float) $latest->total_deductions, 2) }}</dd></div>
                    @if($latest->work_schedule !== null)
                        <div class="flex justify-between gap-2"><dt class="text-fg-muted">Weekly offs</dt><dd class="text-fg">{{ count($latest->work_schedule['weekly_off_dates'] ?? []) }} days</dd></div>
                    @endif
                </dl>
                <a href="{{ route('trainer.payslips.document', ['id'=>$latest->id, 'print'=>1]) }}" class="block text-center rounded-lg px-4 py-3 text-sm font-semibold" style="background:#F5A524;color:#16130B">Save Payslip as PDF</a>
            </section>
        @endif
        <section class="space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-fg">Salary history</h2>
                <form method="GET" action="{{ route('trainer.payslips.index') }}">
                    <label class="sr-only" for="payslip-year">Salary year</label>
                    <select id="payslip-year" name="year" onchange="this.form.submit()" class="rounded-lg border border-line bg-surface text-fg text-sm px-3 py-2">
                        @foreach($years->push($year)->unique()->sortDesc() as $option)
                            <option value="{{ $option }}" @selected((int)$option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="rounded-xl border border-line bg-surface divide-y divide-line">
                @forelse($payslips as $slip)
                    <article class="p-4 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0"><h3 class="font-medium text-fg">{{ $slip->formatted_period }}</h3><p class="text-xs text-fg-muted mt-1">{{ $slip->payslip_number }} · Paid</p></div>
                            <span class="font-semibold text-fg tabular-nums whitespace-nowrap">₹{{ number_format((float)$slip->net_salary,2) }}</span>
                        </div>
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('trainer.payslips.document',$slip->id) }}" class="rounded-lg border border-line text-fg text-sm px-4 py-2.5">View</a>
                            <a href="{{ route('trainer.payslips.document',['id'=>$slip->id,'print'=>1]) }}" class="rounded-lg border border-line text-fg text-sm px-4 py-2.5">Save PDF</a>
                        </div>
                    </article>
                @empty
                    <div class="py-10 px-4 text-center"><p class="font-medium text-fg">No paid payslips yet</p><p class="text-sm text-fg-muted mt-1">Your salary statements appear here after management records payment.</p></div>
                @endforelse
            </div>
            {{ $payslips->links() }}
        </section>
        <p class="text-xs text-fg-muted">PDF saving uses your device's print dialog. Choose Save as PDF where supported.</p>
    </div>
</x-app-layout>
