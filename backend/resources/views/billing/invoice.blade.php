@php
    $i = $invoice;
    $rs = fn ($paise) => 'Rs. '.number_format($paise / 100, 2);
    $credit = $i->kind === 'credit_note';
    $intra = $i->igst_paise === 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $i->number }}</title>
    <style>
        @page { margin: 32px 36px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; color: #071A24; }
        .top { width: 100%; border-bottom: 3px solid #0E6B73; padding-bottom: 10px; }
        .top td { vertical-align: top; }
        h1 { font-size: 16pt; margin: 0 0 2px; }
        .muted { color: #52707A; font-size: 9pt; }
        table.grid { width: 100%; border-collapse: collapse; margin-top: 14px; }
        table.grid th, table.grid td { border: 1px solid #D3DFE2; padding: 7px 8px; text-align: left; }
        table.grid th { background: #EEF3F4; font-size: 9pt; }
        .num { text-align: right !important; }
        .parties { width: 100%; margin-top: 14px; } .parties td { width: 50%; vertical-align: top; padding-right: 12px; }
        .total td { font-weight: bold; }
        .foot { margin-top: 22px; font-size: 8.5pt; color: #52707A; }
    </style>
</head>
<body>
<table class="top"><tr>
    <td>
        <h1>{{ $credit ? 'Credit note' : 'Tax invoice' }}</h1>
        <div class="muted">{{ $credit ? 'Refund of an earlier payment' : 'Original for recipient' }}</div>
    </td>
    <td style="text-align:right">
        <b>{{ $i->number }}</b><br>
        <span class="muted">Date: {{ $i->issued_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>
    </td>
</tr></table>

<table class="parties"><tr>
    <td>
        <div class="muted">From</div>
        <b>{{ $i->seller['legal_name'] }}</b><br>
        @if(! empty($i->seller['trade_name']))Trading as {{ $i->seller['trade_name'] }}<br>@endif
        @if(! empty($i->seller['address'])){{ $i->seller['address'] }}<br>@endif
        GSTIN: {{ $i->seller['gstin'] ?: '—' }}<br>
        State: {{ $i->seller['state'] }} ({{ $i->seller['state_code'] ?? '' }})
    </td>
    <td>
        <div class="muted">To</div>
        <b>{{ $i->buyer['name'] }}</b><br>
        @if(! empty($i->buyer['address'])){{ $i->buyer['address'] }}<br>@endif
        @if(! empty($i->buyer['phone']))Mobile: {{ $i->buyer['phone'] }}<br>@endif
        Place of supply: {{ $i->buyer['state'] }} ({{ $i->buyer['state_code'] ?? '' }})<br>
        @if(! empty($i->buyer['gstin']))GSTIN: {{ $i->buyer['gstin'] }}@else Unregistered @endif
    </td>
</tr></table>

<table class="grid">
    <tr><th>Description</th><th>SAC</th><th class="num">Taxable value</th></tr>
    <tr><td>{{ $i->description }}<br><span class="muted">Online coaching: Mayura Virtual Academy</span></td><td>{{ $i->sac }}</td><td class="num">{{ $rs($i->taxable_paise) }}</td></tr>
    @if($intra)
        <tr><td colspan="2">CGST 9%</td><td class="num">{{ $rs($i->cgst_paise) }}</td></tr>
        <tr><td colspan="2">SGST 9%</td><td class="num">{{ $rs($i->sgst_paise) }}</td></tr>
    @else
        <tr><td colspan="2">IGST 18%</td><td class="num">{{ $rs($i->igst_paise) }}</td></tr>
    @endif
    <tr class="total"><td colspan="2">{{ $credit ? 'Total credited' : 'Total paid' }}</td><td class="num">{{ $rs($i->total_paise) }}</td></tr>
</table>
@if($credit && $i->payment?->invoice)
    <p>Against invoice {{ $i->payment->invoice->number }}.</p>
@endif

<div class="foot">
    @if($i->seatOrder)
        {{ $i->seatOrder->method === 'bank' ? 'Paid by bank transfer'.($i->seatOrder->utr ? ' (UTR '.$i->seatOrder->utr.')' : '') : 'Paid online through Razorpay'.($i->seatOrder->razorpay_payment_id ? ' (payment '.$i->seatOrder->razorpay_payment_id.')' : '') }}. Seat order {{ $i->seatOrder->id }}. Tax is not payable on reverse charge.
    @else
    Paid online through Razorpay{{ $i->payment?->razorpay_payment_id ? ' (payment '.$i->payment->razorpay_payment_id.')' : '' }}. Tax is not payable on reverse charge.
    @endif
    This is a computer-generated document and needs no signature.
</div>
</body>
</html>
