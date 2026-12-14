<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>Proforma invoice · seat order {{ $o->id }} · Mayura Virtual Academy</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        @page { size:A4; margin:16mm; }
        body { font:14px/1.5 Manrope,system-ui,sans-serif; color:#071A24; max-width:780px; margin:24px auto; padding:0 16px; }
        h1 { font:700 24px Sora,sans-serif; margin:0; }
        .muted { color:#52707A; }
        table { width:100%; border-collapse:collapse; margin-top:16px; }
        td, th { padding:8px; border-bottom:1px solid #D3DFE2; text-align:left; vertical-align:top; }
        .num { text-align:right; }
        .total td { font-weight:700; font-size:16px; border-bottom:2px solid #071A24; }
        .box { border:1px solid #D3DFE2; border-radius:12px; padding:14px; margin-top:16px; white-space:pre-line; }
        .print { float:right; font:600 14px sans-serif; padding:10px 16px; border-radius:99px; border:0; background:#F2B233; cursor:pointer; }
        @media print { .print { display:none; } }
    </style>
</head>
<body>
@php($rs = fn ($paise) => '₹'.number_format($paise / 100, 2))
@php($per = (int) round($o->amount_paise / $o->seats))
<button class="print" type="button" id="print">Print or save as PDF</button>
<h1>Proforma invoice</h1>
<p class="muted">Not a tax invoice. The GST tax invoice is issued when the money arrives.<br>Order {{ $o->id }} · {{ $o->created_at->timezone('Asia/Kolkata')->format('d M Y') }}</p>
<table>
    <tr>
        <td><span class="muted">From</span><br><b>{{ $seller['legal_name'] }}</b><br>@if(! empty($seller['trade_name']))Trading as {{ $seller['trade_name'] }}<br>@endif{{ $seller['address'] }}<br>GSTIN: {{ $seller['gstin'] ?: '—' }}</td>
        <td><span class="muted">To</span><br><b>{{ $o->buyer['name'] }}</b><br>{{ $o->buyer['address'] ?? '' }}<br>{{ $o->buyer['state'] }}@if(! empty($o->buyer['gstin']))<br>GSTIN: {{ $o->buyer['gstin'] }}@endif</td>
    </tr>
</table>
<table>
    <tr><th>Description</th><th class="num">Seats</th><th class="num">Per seat</th><th class="num">Amount</th></tr>
    <tr>
        <td>{{ $o->package->name }}{{ str_contains($o->package->name, 'month') ? '' : ', '.$o->package->months.' months' }}, one student per seat<br><span class="muted">List price ₹{{ number_format($o->list_price_inr) }}, partner price {{ rtrim(rtrim(number_format($o->discount_pct, 2), '0'), '.') }}% off. Prices include 18% GST.</span></td>
        <td class="num">{{ $o->seats }}</td><td class="num">{{ $rs($per) }}</td><td class="num">{{ $rs($o->amount_paise) }}</td>
    </tr>
    <tr class="total"><td colspan="3">Total to pay (incl. GST)</td><td class="num">{{ $rs($o->amount_paise) }}</td></tr>
</table>
<div class="box"><b>Pay by bank transfer</b>
{{ $bank ?: 'Bank details will be shared by Mayura Virtual Academy.' }}
Please write <b>SEATS {{ $o->id }}</b> in the payment remarks and send the UTR number to us. Your seats appear in your portal as soon as we confirm the money.</div>
<p class="muted">Unused seats can be given until {{ \App\Services\Partners\Seats::settings()['expiry_months'] }} months after payment.</p>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', function () { window.print(); });</script>
</body>
</html>
