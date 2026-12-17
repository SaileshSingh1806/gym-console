@php
    $trendMetrics = ['weight' => ['Weight', 'kg'], 'waist' => ['Waist', 'in'], 'body_fat' => ['Body fat', '%']];
    $validMeasurementNumber = static fn ($value) => is_numeric($value) && is_finite((float) $value) && (float) $value > 0;
    $datedMeasurements = collect($measurements)->filter(fn ($row) => is_array($row) && is_string($row['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}(?:$|[T ])/', $row['date']))->sortByDesc('date')->values();
    $exportKeys = ['weight', 'height', 'waist', 'body_fat', 'bmi'];
    $csvRows = ['Date,Weight (kg),Height (cm),Waist (in),Body fat (%),BMI'];
    foreach ($datedMeasurements as $row) {
        $csvRows[] = implode(',', array_merge([substr($row['date'], 0, 10)], array_map(fn ($key) => $validMeasurementNumber($row[$key] ?? null) ? (string) (float) $row[$key] : '', $exportKeys)));
    }
    $csv = implode("\r\n", $csvRows);
@endphp
<section class="space-y-3" aria-label="Measurement trends">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-base font-semibold member-text-fg">Measurement trends</h3>
        @if($datedMeasurements->isNotEmpty())
            <div x-data="{ csv: {{ \Illuminate\Support\Js::from($csv) }}, downloadCsv() { const url = URL.createObjectURL(new Blob([this.csv], { type: 'text/csv;charset=utf-8' })); const link = document.createElement('a'); link.href = url; link.download = 'measurements.csv'; document.body.appendChild(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(url), 1000); } }">
                <button type="button" @click="downloadCsv()" class="min-h-11 px-3 rounded-lg border member-border-line member-text-accent text-xs font-semibold">Download measurement CSV</button>
            </div>
        @endif
    </div>
    @php $hasTrends = false; @endphp
    @foreach($trendMetrics as $key => [$label, $unit])
        @php
            $series = $datedMeasurements->filter(fn ($row) => $validMeasurementNumber($row[$key] ?? null))->take(8)->reverse()->values();
        @endphp
        @if($series->count() >= 2)
            @php
                $hasTrends = true;
                $values = $series->map(fn ($row) => (float) $row[$key]);
                $low = $values->min();
                $high = $values->max();
                $points = $values->map(fn ($value, $i) => round(12 + 276 * $i / ($values->count() - 1), 2) . ',' . round($high === $low ? 40 : 68 - 56 * ($value - $low) / ($high - $low), 2))->implode(' ');
            @endphp
            <div class="rounded-xl member-bg-raised border member-border-line p-3 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-sm font-semibold member-text-fg">{{ $label }} trend</h4>
                    <span class="text-xs member-text-muted">{{ $series->count() }} recorded assessments</span>
                </div>
                <svg viewBox="0 0 300 80" class="w-full h-20 member-text-accent" role="img" aria-label="{{ $label }}: {{ $values->first() }} to {{ $values->last() }} {{ $unit }}">
                    <path d="M12 68H288 M12 40H288 M12 12H288" stroke="currentColor" opacity=".15" stroke-width="1" fill="none"/>
                    <polyline points="{{ $points }}" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" fill="none"/>
                </svg>
                <div class="flex justify-between gap-2 text-xs member-text-muted">
                    <div><strong class="member-text-fg">{{ $values->first() }} {{ $unit }}</strong><br>{{ substr($series->first()['date'], 0, 10) }}</div>
                    <div class="text-right"><strong class="member-text-fg">{{ $values->last() }} {{ $unit }}</strong><br>{{ substr($series->last()['date'], 0, 10) }}</div>
                </div>
                <p class="text-xs member-text-muted">Range: {{ $low }}–{{ $high }} {{ $unit }}</p>
            </div>
        @endif
    @endforeach
    @unless($hasTrends)
        <p class="text-sm member-text-muted">Trends appear after at least two recorded values for the same measurement.</p>
    @endunless
</section>
