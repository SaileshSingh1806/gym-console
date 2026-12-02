<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payslip — {{ $payslip->payslip_number }} &middot; {{ $payslip->user?->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:Inter,Arial,sans-serif; background:#f2f2f2; color:#171717; font-size:12px; line-height:1.5; padding:24px 16px; }
        .action-bar { max-width:210mm; margin:0 auto 16px; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; }
        .action-bar>div { display:flex; flex-wrap:wrap; gap:10px; }
        .action-btn { display:inline-flex; align-items:center; min-height:44px; padding:9px 14px; border:1px solid #d4d4d4; border-radius:4px; font:500 12px Inter,Arial,sans-serif; text-decoration:none; color:#171717; background:white; cursor:pointer; }
        .btn-primary { background:#171717; color:white; border-color:#171717; }
        :focus-visible { outline:2px solid #555; outline-offset:3px; }
        .payslip-sheet { width:210mm; max-width:100%; min-height:297mm; margin:auto; padding:12mm; background:white; border:1px solid #d4d4d4; display:flex; flex-direction:column; }
        .gym-header { padding-bottom:16px; border-bottom:1px solid #333; }
        .gym-identity { display:flex; align-items:center; gap:18px; }
        .gym-logo-box { width:100px; height:100px; flex-shrink:0; display:grid; place-items:center; font-size:26px; font-weight:600; }
        .gym-logo-box img { width:100%; height:100%; object-fit:contain; display:block; }
        .gym-brand { min-width:0; }
        .gym-brand h1 { font-size:24px; line-height:1.25; font-weight:600; overflow-wrap:anywhere; }
        .gym-brand p { font-size:11px; color:#555; overflow-wrap:anywhere; }
        .gym-brand .branch-name { font-size:14px; font-weight:500; color:#333; margin:4px 0; }
        .document-heading { display:flex; justify-content:space-between; align-items:start; gap:12px; padding:16px 0; border-bottom:1px solid #d4d4d4; }
        .document-heading h2 { font-size:24px; line-height:1.25; font-weight:500; }
        .document-heading p,.document-title-box { font-size:11px; color:#555; }
        .document-title-box { text-align:right; }
        .payslip-number { font-size:12px; font-weight:500; color:#171717; }
        .section-heading { font-size:13px; font-weight:600; margin:14px 0 8px; }
        .info-matrix,.settlement-card { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:9px 24px; }
        .info-matrix { padding-bottom:12px; border-bottom:1px solid #d4d4d4; }
        .info-item { min-width:0; }
        .info-item .label { display:block; font-size:11px; color:#666; margin-bottom:2px; }
        .info-item .value { display:block; font-size:12px; font-weight:400; overflow-wrap:anywhere; }
        .attendance-row { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); border:1px solid #d4d4d4; }
        .attendance-row .info-item { text-align:center; padding:8px 4px; border-right:1px solid #d4d4d4; }
        .attendance-row .info-item:last-child { border-right:0; }
        .attendance-row.with-schedule { grid-template-columns:repeat(6,minmax(0,1fr)); }
        .schedule-extra { font-size:11px; color:#555; margin-top:6px; }
        .attendance-row .value { font-size:17px; font-weight:500; font-variant-numeric:tabular-nums; }
        .salary-table-container { border:1px solid #d4d4d4; }
        .split-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); }
        .split-col { min-width:0; border-right:1px solid #d4d4d4; }
        .split-col:last-child { border-right:0; }
        .salary-table { width:100%; height:100%; border-collapse:collapse; }
        .salary-table th,.salary-table td { text-align:left; padding:8px 10px; border-bottom:1px solid #e5e5e5; vertical-align:top; overflow-wrap:anywhere; }
        .salary-table th { background:#f2f2f2; font-weight:600; font-size:11px; }
        .salary-table td { font-size:12px; }
        .salary-table .amount { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
        .subtotal-row { background:#f2f2f2; }
        .subtotal-row td { font-weight:600; border-top:1px solid #d4d4d4; border-bottom:0; }
        .net-salary-banner { border:1px solid #333; padding:12px 14px; margin-top:14px; break-inside:avoid; }
        .net-pay-row { display:flex; justify-content:space-between; align-items:center; gap:12px; }
        .net-salary-banner .title { font-size:13px; font-weight:600; }
        .net-salary-banner .amount { font-size:26px; font-weight:600; white-space:nowrap; font-variant-numeric:tabular-nums; }
        .net-salary-banner .words { font-size:11px; color:#555; border-top:1px solid #d4d4d4; padding-top:7px; margin-top:7px; }
        .settlement-card { padding-bottom:12px; border-bottom:1px solid #d4d4d4; break-inside:avoid; }
        .payroll-notes { margin-top:12px; font-size:11px; color:#555; overflow-wrap:anywhere; }
        .signatures-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,2fr) minmax(0,1fr); align-items:end; gap:10px; padding-top:24px; margin-top:auto; break-inside:avoid; }
        .signature-center { grid-column:2; text-align:center; font-size:10px; color:#666; }
        .authorized-signatory { grid-column:3; text-align:center; min-width:0; }
        .signature-line { height:45px; border-bottom:1px solid #777; margin-bottom:6px; }
        .signature-artwork { position:relative; display:grid; place-items:center; height:80px; margin-bottom:6px; }
        .signature-artwork img { object-fit:contain; max-width:100%; }
        .seal-image { width:74px; height:74px; }
        .signature-image { position:absolute; width:140px; height:60px; mix-blend-mode:multiply; }
        .signature-title,.signatory-name { font-size:10px; color:#555; }
        .signature-gym { font-size:11px; font-weight:600; margin-top:3px; overflow-wrap:anywhere; }
        .document-footer { margin-top:16px; padding-top:8px; border-top:1px solid #d4d4d4; color:#777; font-size:10px; display:flex; justify-content:space-between; }
        @media screen and (max-width:600px) {
            body { padding:12px 8px; }
            .payslip-sheet { min-height:0; padding:20px 16px; }
            .gym-identity { gap:12px; align-items:flex-start; }
            .gym-logo-box { width:80px; height:80px; }
            .gym-brand h1 { font-size:19px; }
            .document-heading h2 { font-size:20px; }
            .info-matrix,.settlement-card { gap:10px 12px; }
            .attendance-row,.attendance-row.with-schedule { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .attendance-row.with-schedule .info-item:nth-child(even) { border-right:0; }
            .attendance-row.with-schedule .info-item:nth-child(-n+4) { border-bottom:1px solid #d4d4d4; }
            .attendance-row .info-item:nth-child(2) { border-right:0; }
            .attendance-row .info-item:nth-child(-n+2) { border-bottom:1px solid #d4d4d4; }
            .split-grid { grid-template-columns:1fr; }
            .split-col { border-right:0; border-bottom:1px solid #d4d4d4; }
            .split-col:last-child { border-bottom:0; }
            .net-salary-banner .amount { font-size:22px; }
            .signatures-grid { grid-template-columns:minmax(0,1fr) minmax(0,1fr); }
            .signature-center { grid-column:1; }
            .authorized-signatory { grid-column:2; }
        }
        /* Keep document insets even when Chrome's print margins are set to None. */
        @page { size:A4 portrait; margin:0; }
        @media print {
            html,body { width:auto; height:auto; margin:0!important; padding:0!important; background:white; }
            body { font-size:11px; line-height:1.4; }
            .action-bar { display:none!important; }
            .payslip-sheet { display:block; width:100%; max-width:210mm; min-height:0; height:auto; padding:10mm 12mm; margin:0 auto; border:0; }
            .gym-header { padding-bottom:10px; }
            .gym-logo-box { width:100px; height:100px; }
            .document-heading { padding:10px 0; }
            .section-heading { margin:10px 0 6px; }
            .info-matrix,.settlement-card { gap:5px 20px; padding-bottom:8px; }
            .info-item .label { font-size:10px; margin-bottom:1px; }
            .info-item .value { font-size:11px; }
            .attendance-row .info-item { padding:6px 3px; }
            .attendance-row .value { font-size:16px; }
            .salary-table th,.salary-table td { padding:5px 9px; }
            .salary-table td { font-size:11px; }
            .net-salary-banner { margin-top:10px; padding:8px 12px; }
            .net-salary-banner .words { margin-top:5px; padding-top:5px; }
            .signatures-grid { margin-top:0; padding-top:12px; }
            .signature-artwork { height:74px; margin-bottom:4px; }
            .signature-line { height:38px; }
            .document-footer { margin-top:8px; padding-top:5px; }
            .gym-header,.document-heading,.info-matrix,.attendance-row,.net-salary-banner,.settlement-card,.signatures-grid,.document-footer { break-inside:avoid; }
            .section-heading { break-after:avoid; }
            .salary-table tr { break-inside:avoid; }
            .salary-table th,.subtotal-row { print-color-adjust:exact; -webkit-print-color-adjust:exact; }
        }
        .account-mask { display:inline-block; white-space:nowrap; overflow-wrap:normal; font-variant-numeric:tabular-nums; }
    </style>
</head>
<body>
    @php
        $invoiceSettings = $tenant->settings['invoice'] ?? [];
        $sealUrl = $invoiceSettings['seal_url'] ?? null;
        $signatureUrl = $invoiceSettings['signature_url'] ?? null;
        $signatoryName = $invoiceSettings['signatory_name'] ?? null;
        $bankName = trim($payslip->bank_name ?? '');
        $accountNumber = trim($payslip->account_number ?? '');
        $ifscCode = trim($payslip->ifsc_code ?? '');
        $upiId = trim($payslip->upi_id ?? '');
        $hasBankDetails = $bankName !== '' || $accountNumber !== '' || $ifscCode !== '';
    @endphp

    <!-- Top Action Bar (Hidden on Print) -->
    <div class="action-bar">
        <a href="{{ !empty($trainerDocument) ? route('trainer.payslips.index', ['year'=>$payslip->year]) : route('app.payroll.index', ['month' => $payslip->month, 'year' => $payslip->year]) }}" class="action-btn btn-secondary">
            &larr; {{ !empty($trainerDocument) ? 'My Payslips' : 'Back to Payroll' }}
        </a>

        <div style="display:flex; gap:10px;">
            @if(empty($trainerDocument))
            <a href="{{ $payslip->whatsapp_share_url }}" target="_blank" rel="noopener noreferrer" class="action-btn btn-whatsapp">
                <span>Share via WhatsApp</span>
            </a>
            @endif
            <button type="button" onclick="window.print()" class="action-btn btn-primary">
                <span>Print / Save PDF</span>
            </button>
        </div>
    </div>

    <!-- Printable Sheet -->
    <article class="payslip-sheet">
        <!-- Gym Header -->
        <header class="gym-header">
            <div class="gym-identity">
                <div class="gym-logo-box">
                    @if($tenant->logo_url)
                        <img src="{{ $tenant->logo_url }}" alt="{{ $tenant->name }}">
                    @else
                        {{ strtoupper(substr($tenant->name, 0, 1)) }}
                    @endif
                </div>
                <div class="gym-brand">
                    <h1>{{ $tenant->name }}</h1>
                    @php
                        $branchName = trim($payslip->branch?->name ?? '');
                        $branchLabel = $branchName === '' ? 'Main Branch' : (preg_match('/\\bbranch\\b/i', $branchName) ? $branchName : $branchName . ' Branch');
                    @endphp
                    <p class="branch-name">{{ $branchLabel }}</p>
                    @if($tenant->address)<p>{{ $tenant->address }}</p>@endif
                    @if($tenant->phone)<p>Phone: {{ $tenant->phone }}</p>@endif
                    @if($tenant->email)<p>Email: {{ $tenant->email }}</p>@endif
                    @if($tenant->gstin)<p>GSTIN: {{ $tenant->gstin }}</p>@endif
                </div>
            </div>
        </header>
        <div class="document-heading">
            <div><h2>Salary Statement</h2><p>{{ $payslip->formatted_period }}</p></div>
            <div class="document-title-box">
                <div>Payslip Number</div>
                <div class="payslip-number">{{ $payslip->payslip_number }}</div>
                <div>{{ $payslip->created_at?->format('d F Y') }}</div>
            </div>
        </div>
        <h3 class="section-heading">Employee Information</h3>
        <!-- Employee Summary Matrix -->
        <section class="info-matrix">
            <div class="info-item">
                <span class="label">Employee Name</span>
                <span class="value">{{ $payslip->user?->name }}</span>
            </div>
            <div class="info-item">
                <span class="label">Employee ID</span>
                <span class="value">{{ $payslip->user?->metadata['employee_id'] ?? 'Not provided' }}</span>
            </div>
            <div class="info-item">
                <span class="label">Designation</span>
                <span class="value">{{ $staffConfig['designation'] ?? 'Fitness Staff' }}</span>
            </div>
            <div class="info-item">
                <span class="label">Pay Period</span>
                <span class="value">{{ $payslip->pay_period_start->format('d M') }} &ndash; {{ $payslip->pay_period_end->format('d M Y') }}</span>
            </div>
            <div class="info-item">
                <span class="label">Mobile Number</span>
                <span class="value">{{ $payslip->user?->phone ?? 'Not provided' }}</span>
            </div>
            @if($hasBankDetails)
                <div class="info-item">
                    <span class="label">Bank Name</span>
                    <span class="value">{{ $bankName ?: 'Not provided' }}</span>
                </div>
                <div class="info-item">
                    <span class="label">Account Number</span>
                    <span class="value"><span class="account-mask">{{ $accountNumber !== '' ? 'XXXX ' . (strlen($accountNumber) > 4 ? substr($accountNumber, -4) : 'XXXX') : 'Not provided' }}</span></span>
                </div>
                <div class="info-item">
                    <span class="label">IFSC Code</span>
                    <span class="value">{{ $ifscCode ?: 'Not provided' }}</span>
                </div>
            @endif
            @if($upiId !== '')
                <div class="info-item">
                    <span class="label">UPI Payment ID</span>
                    <span class="value">{{ $upiId }}</span>
                </div>
            @endif
        </section>
        <h3 class="section-heading">Attendance Summary</h3>
        <section class="attendance-row {{ $payslip->work_schedule !== null ? 'with-schedule' : '' }}" aria-label="Attendance summary">
            @if($payslip->work_schedule !== null)
                <div class="info-item"><span class="label">Calendar Days</span><span class="value">{{ $payslip->work_schedule['calendar_days'] }}</span></div>
                <div class="info-item"><span class="label">Weekly Offs</span><span class="value">{{ count($payslip->work_schedule['weekly_off_dates'] ?? []) }}</span></div>
            @endif
            <div class="info-item"><span class="label">Working Days</span><span class="value">{{ $payslip->working_days }}</span></div>
            <div class="info-item"><span class="label">Present Days</span><span class="value">{{ $payslip->present_days }}</span></div>
            <div class="info-item"><span class="label">Unpaid Leaves</span><span class="value">{{ $payslip->leaves_taken }}</span></div>
            <div class="info-item"><span class="label">Late Marks</span><span class="value">{{ $payslip->late_days }}</span></div>
        </section>
        @if($payslip->work_schedule !== null)
            @php($schedule = $payslip->work_schedule)
            @if(($schedule['paid_holidays'] ?? 0) || ($schedule['paid_leaves'] ?? 0) || ($schedule['half_days'] ?? 0))
            <p class="schedule-extra">Paid holidays: {{ $schedule['paid_holidays'] ?? 0 }} &middot; Paid leaves: {{ $schedule['paid_leaves'] ?? 0 }} &middot; Half days: {{ $schedule['half_days'] ?? 0 }}</p>
            @endif
        @endif

        <!-- Earnings vs Deductions Table -->
        <h3 class="section-heading">Salary Breakdown</h3>
        <div class="salary-table-container">
            <div class="split-grid">
                <!-- Earnings Column -->
                <div class="split-col">
                    <table class="salary-table">
                        <thead>
                            <tr>
                                <th>Earnings</th>
                                <th class="amount">Amount (₹)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Basic Salary</td>
                                <td class="amount">{{ number_format((float)$payslip->basic_salary, 2) }}</td>
                            </tr>
                            @forelse($payslip->allowances ?? [] as $allw)
                                <tr>
                                    <td>{{ $allw['name'] }}</td>
                                    <td class="amount">{{ number_format((float)$allw['amount'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td>No additional allowances</td>
                                    <td class="amount">0.00</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="subtotal-row">
                                <td>Gross Earnings</td>
                                <td class="amount">{{ number_format((float)$payslip->gross_salary, 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Deductions Column -->
                <div class="split-col">
                    <table class="salary-table">
                        <thead>
                            <tr>
                                <th>Deductions</th>
                                <th class="amount">Amount (₹)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($payslip->deductions ?? [] as $ded)
                                <tr>
                                    <td>{{ $ded['name'] }}</td>
                                    <td class="amount">{{ number_format((float)$ded['amount'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td>No salary deductions applied</td>
                                    <td class="amount">0.00</td>
                                </tr>
                            @endforelse
                            @if(empty($payslip->deductions))
                                <tr><td colspan="2" style="height:32px;"></td></tr>
                            @endif
                        </tbody>
                        <tfoot>
                            <tr class="subtotal-row">
                                <td>Total Deductions</td>
                                <td class="amount">{{ number_format((float)$payslip->total_deductions, 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="net-salary-banner">
            <div class="net-pay-row">
                <span class="title">Net Salary Payable</span>
                <span class="amount">₹{{ number_format((float)$payslip->net_salary, 2) }}</span>
            </div>
            <div class="words">Amount in words: {{ $payslip->net_salary_in_words }}</div>
        </div>
        <h3 class="section-heading">Payment Details</h3>
        <section class="settlement-card">
            <div class="info-item"><span class="label">Payment Status</span><span class="value">{{ $payslip->isPaid() ? 'Paid' : ($payslip->isCancelled() ? 'Cancelled' : ($payslip->isApproved() ? 'Approved – Pending Payment' : 'Draft – Pending Payment')) }}</span></div>
            <div class="info-item"><span class="label">Payment Method</span><span class="value">{{ $payslip->isPaid() && $payslip->payment_method ? ucwords(strtolower(str_replace('_', ' ', $payslip->payment_method))) : '—' }}</span></div>
            <div class="info-item"><span class="label">Payment Date</span><span class="value">{{ $payslip->isPaid() && $payslip->paid_at ? $payslip->paid_at->format('d M Y') : '—' }}</span></div>
            <div class="info-item"><span class="label">Transaction Reference</span><span class="value">{{ $payslip->isPaid() ? ($payslip->transaction_reference ?: '—') : '—' }}</span></div>
        </section>
        @if($payslip->notes)
            <div class="payroll-notes"><strong>Payroll Notes:</strong> {{ $payslip->notes }}</div>
        @endif

        <!-- Signatures & Authority -->
        <footer class="signatures-grid">
            <div class="signature-center">This is a computer-generated payslip and does not require an employee signature.</div>

            <div class="signature-box authorized-signatory">
                @if($sealUrl || $signatureUrl)
                    <div class="signature-artwork">
                        @if($sealUrl)
                            <img src="{{ $sealUrl }}" alt="Gym stamp" class="seal-image">
                        @endif
                        @if($signatureUrl)
                            <img src="{{ $signatureUrl }}" alt="Authorized signature" class="signature-image">
                        @endif
                    </div>
                @else
                    <div class="signature-line"></div>
                @endif
                <div class="signature-title">Authorized Signatory</div>
                <div class="signature-gym">{{ $tenant->name }}</div>
                @if($signatoryName)
                    <div class="signatory-name">{{ $signatoryName }}</div>
                @endif
            </div>
        </footer>
        <div class="document-footer"><span>{{ $payslip->payslip_number }} &middot; {{ $payslip->formatted_period }}</span></div>
    </article>

    @if(!empty($trainerDocument) && request()->boolean('print'))
        <script>window.addEventListener('load', async () => { if (document.fonts) await document.fonts.ready; window.print(); }, {once:true});</script>
    @endif
</body>
</html>
