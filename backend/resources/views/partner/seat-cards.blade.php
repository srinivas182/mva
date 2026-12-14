<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>Seat codes · {{ $partner }}</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        @font-face { font-family:Sora; src:url('/site/fonts/sora-latin-700-normal.woff2') format('woff2'); font-weight:700; }
        @font-face { font-family:Manrope; src:url('/site/fonts/manrope-latin-500-normal.woff2') format('woff2'); font-weight:500; }
        @page { size:A4; margin:10mm; }
        body { font:500 13px/1.45 Manrope,sans-serif; color:#071A24; margin:0; padding:10mm; }
        .grid { display:grid; grid-template-columns:1fr 1fr; gap:6mm; }
        .card { border:1.5px dashed #0E6B73; border-radius:5mm; padding:5mm; break-inside:avoid; }
        .brand { display:flex; align-items:center; gap:3mm; font:700 13px Sora,sans-serif; }
        .brand img { width:10mm; }
        .code { font:700 22px Sora,sans-serif; letter-spacing:1.5px; margin:3mm 0 2mm; }
        .muted { color:#52707A; font-size:11px; }
        .print { position:fixed; top:12px; right:12px; font:600 14px sans-serif; padding:10px 16px; border-radius:99px; border:0; background:#F2B233; cursor:pointer; }
        @media print { .print { display:none; } body { padding:0; } }
    </style>
</head>
<body>
<button class="print" type="button" id="print">Print</button>
<div class="grid">
    @foreach ($codes as $c)
        <div class="card">
            <div class="brand"><img src="/site/logo-mark.png" alt="">Mayura Virtual Academy</div>
            <div class="muted">A seat from {{ $partner }}. Nothing to pay.</div>
            <div class="code">{{ $c }}</div>
            <div>Install the app, sign in with your mobile number, then <b>Me → Your plan → Have a code?</b></div>
            <div class="muted">One student per code. Keep it safe.</div>
        </div>
    @endforeach
</div>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', function () { window.print(); });</script>
</body>
</html>
