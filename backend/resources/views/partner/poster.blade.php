<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>Poster · {{ $partner }} · Mayura Virtual Academy</title>
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        @font-face { font-family:Sora; src:url('/site/fonts/sora-latin-800-normal.woff2') format('woff2'); font-weight:800; }
        @font-face { font-family:Sora; src:url('/site/fonts/sora-latin-700-normal.woff2') format('woff2'); font-weight:700; }
        @font-face { font-family:Manrope; src:url('/site/fonts/manrope-latin-600-normal.woff2') format('woff2'); font-weight:600; }
        @page { size:A4; margin:0; }
        * { box-sizing:border-box; }
        html, body { margin:0; }
        body { font-family:Manrope,sans-serif; color:#071A24; background:#E9EEF0; }
        .sheet { width:210mm; height:297mm; margin:0 auto; background:#071A24; color:#fff; position:relative; overflow:hidden; padding:18mm 16mm; display:flex; flex-direction:column; }
        .sheet::after { content:''; position:absolute; right:-40mm; top:-30mm; width:130mm; height:130mm; border-radius:50%; background:radial-gradient(circle,#F2B233 0 30%,rgba(242,178,51,.18) 55%,rgba(242,178,51,0) 70%); }
        .brand { display:flex; align-items:center; gap:5mm; font:700 7mm Sora,sans-serif; position:relative; z-index:1; }
        .brand img { width:20mm; }
        h1 { font:800 17mm/1.02 Sora,sans-serif; margin:20mm 0 6mm; letter-spacing:-.3mm; position:relative; z-index:1; }
        .lead { font-size:6mm; line-height:1.45; color:#BFD6D8; margin:0; max-width:150mm; }
        .from { font:700 6mm Sora,sans-serif; color:#F2B233; margin-top:8mm; }
        .box { margin-top:auto; background:#fff; color:#071A24; border-radius:8mm; padding:9mm; display:flex; gap:9mm; align-items:center; }
        .box img { width:62mm; height:62mm; }
        .box b { display:block; font:800 13mm Sora,sans-serif; letter-spacing:1mm; margin:2mm 0 4mm; }
        .box p { margin:0; font-size:5mm; line-height:1.5; }
        .foot { margin-top:7mm; font-size:4.2mm; color:#9FC9CB; }
        .print { position:fixed; top:16px; right:16px; font:600 15px Manrope,sans-serif; padding:12px 18px; border-radius:99px; border:0; background:#F2B233; cursor:pointer; }
        @media print { body { background:none; } .print { display:none; } .sheet { margin:0; } }
    </style>
</head>
<body>
<button class="print" type="button" id="print">Print or save as PDF</button>
<div class="sheet">
    <div class="brand"><img src="/site/logo-mark.png" alt="">Mayura Virtual Academy</div>
    <h1>NEET and JEE, every day, on your phone.</h1>
    <p class="lead">AI teachers for Physics, Chemistry, Biology and Maths. Practice that grows with you. Tips every morning and night. Works on any phone, even offline.</p>
    <p class="from">With {{ $partner }}</p>
    <div class="box">
        <img src="{{ $qr }}" alt="QR code for {{ $link }}">
        <div>
            <p>Scan, or enter this code in the app:</p>
            <b>{{ $code }}</b>
            <p>Me → Your plan → Have a code?</p>
        </div>
    </div>
    <p class="foot">{{ preg_replace('#^https?://#', '', $link) }} · Free days to start, no payment details needed.</p>
</div>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.getElementById('print').addEventListener('click', function () { window.print(); });</script>
</body>
</html>
