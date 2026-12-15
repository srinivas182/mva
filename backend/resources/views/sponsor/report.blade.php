@php
    $f = $figures;
    $rs = fn ($inr) => 'Rs. '.number_format($inr, 2);
    $v = fn ($x, $suffix = '') => $x === null ? '—' : $x.$suffix;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $certificate ? 'Utilisation certificate' : 'Impact report' }} · {{ $s->sponsor->name }} · {{ $s->academic_year }}</title>
    <style>
        @page { margin: 32px 36px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; color: #071A24; }
        .top { width: 100%; border-bottom: 3px solid #0E6B73; padding-bottom: 10px; }
        h1 { font-size: 16pt; margin: 0 0 2px; } h2 { font-size: 12pt; margin: 18px 0 4px; color: #0E6B73; }
        .muted { color: #52707A; font-size: 9pt; }
        table.grid { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.grid th, table.grid td { border: 1px solid #D3DFE2; padding: 6px 8px; text-align: left; }
        table.grid th { background: #EEF3F4; font-size: 9pt; }
        .num { text-align: right !important; }
        .foot { margin-top: 22px; font-size: 8.5pt; color: #52707A; }
        .sign { margin-top: 36px; }
    </style>
</head>
<body>
<table class="top"><tr>
    <td>
        <h1>{{ $certificate ? 'Utilisation certificate' : 'CSR impact report' }}</h1>
        <div class="muted">Mayura Virtual Academy · {{ $seller['name'] ?? '' }}{{ !empty($seller['gstin']) ? ' · GSTIN '.$seller['gstin'] : '' }}</div>
    </td>
    <td style="text-align:right" class="muted">Issued {{ now('Asia/Kolkata')->format('d M Y') }}<br>Ref. SP-{{ $s->id }}</td>
</tr></table>

<table class="grid">
    <tr><th>Sponsor</th><td>{{ $s->sponsor->name }}</td><th>College</th><td>{{ $s->college?->name }}{{ $s->college?->is_government ? ' (government)' : '' }}</td></tr>
    <tr><th>Programme</th><td>{{ $s->package->name }}: exam preparation for NEET / JEE (education, Schedule VII)</td><th>Period</th><td>{{ $s->starts_on->format('d M Y') }} to {{ $s->ends_on->format('d M Y') }} ({{ $s->academic_year }})</td></tr>
</table>

<h2>Funds</h2>
<table class="grid">
    <tr><th>Payments received</th><th>Invoices</th><th class="num">Student places paid</th><th class="num">Places in use</th><th class="num">Amount received</th><th class="num">Amount utilised</th></tr>
    <tr>
        <td>{{ $orders->count() }}</td>
        <td>{{ $orders->map(fn ($o) => $o->invoice?->number)->filter()->implode(', ') ?: '—' }}</td>
        <td class="num">{{ $seats }}</td><td class="num">{{ $used }}</td>
        <td class="num">{{ $rs($received) }}</td><td class="num">{{ $rs($utilised) }}</td>
    </tr>
</table>
<p class="muted">Amount utilised is the price of each place in use (amount received divided by places paid, times places in use). Places not yet in use stay available to students the college confirms until {{ $s->ends_on->format('d M Y') }}.</p>

<h2>Reach and learning (college totals)</h2>
<table class="grid">
    <tr><th>Students confirmed by the college</th><td class="num">{{ $confirmed }}</td><th>Students learning on MVA</th><td class="num">{{ $f['students'] }}</td></tr>
    @if ($f['shown'])
        <tr><th>Studied in the last 7 days</th><td class="num">{{ $f['active_week'] }}</td><th>Study days a week (average)</th><td class="num">{{ $f['study_days_per_week'] }}</td></tr>
        <tr><th>Hours of practice</th><td class="num">{{ $f['hours'] }}</td><th>Questions answered</th><td class="num">{{ number_format($f['questions']) }}</td></tr>
        <tr><th>Answers right</th><td class="num">{{ $v($f['right_pct'], '%') }}</td><th>Tests taken</th><td class="num">{{ $f['tests'] }}</td></tr>
        <tr><th>Test score, first half of tests</th><td class="num">{{ $v($f['test_pct_first'], '%') }}</td><th>Test score, latest half</th><td class="num">{{ $v($f['test_pct_latest'], '%') }}</td></tr>
    @else
        <tr><td colspan="4" class="muted">Learning figures are shown once at least {{ $min }} sponsored students have started, so that no student can be identified.</td></tr>
    @endif
</table>

@if (! $certificate && $f['shown'])
    <h2>Month by month</h2>
    <table class="grid">
        <tr><th>Month</th><th class="num">Students</th><th class="num">Active last week of month</th><th class="num">Questions</th><th class="num">Right</th><th class="num">Tests</th></tr>
        @foreach ($monthly as $m)
            <tr><td>{{ $m['month'] }}</td><td class="num">{{ $m['students'] }}</td>
                @if ($m['shown'])
                    <td class="num">{{ $m['active_week'] }}</td><td class="num">{{ number_format($m['questions']) }}</td><td class="num">{{ $v($m['right_pct'], '%') }}</td><td class="num">{{ $m['tests'] }}</td>
                @else
                    <td colspan="4" class="muted">Fewer than {{ $min }} students</td>
                @endif
            </tr>
        @endforeach
    </table>
@endif

@if ($certificate)
    <p style="margin-top:18px">This is to certify that the funds received from {{ $s->sponsor->name }} under the reference above were used for the stated programme for the students of {{ $s->college?->name }}, as shown in this certificate.</p>
    <div class="sign">For {{ $seller['name'] ?? 'Mayura Virtual Academy' }}<br><br><br>Authorised signatory</div>
@endif

<p class="foot">No student names, ranks or wellbeing information are shared with sponsors. Figures come from Mayura Virtual Academy's records and are totals for the college. Whether this spending counts as CSR under Section 135 is for the sponsor's board and auditors to decide.</p>
</body>
</html>
