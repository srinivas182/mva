<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Pay · Mayura Virtual Academy</title>
    <style>
        @font-face { font-family:Sora; src:url('/site/fonts/sora-latin-700-normal.woff2') format('woff2'); font-weight:700; font-display:swap; }
        @font-face { font-family:Manrope; src:url('/site/fonts/manrope-latin-500-normal.woff2') format('woff2'); font-weight:500; font-display:swap; }
        @font-face { font-family:Manrope; src:url('/site/fonts/manrope-latin-700-normal.woff2') format('woff2'); font-weight:700; font-display:swap; }
        :root { --ink:#071A24; --teal:#0E6B73; --lagoon:#16A3A5; --gold:#F2B233; --mist:#EEF3F4; --line:#D3DFE2; --muted:#52707A; }
        * { box-sizing:border-box; }
        body { margin:0; font:500 16px/1.55 Manrope,system-ui,sans-serif; color:var(--ink); background:var(--mist); }
        .band { background:var(--ink); color:#fff; padding:22px 20px 30px; border-radius:0 0 28px 28px; }
        .brand { display:flex; align-items:center; gap:12px; font:700 17px Sora,sans-serif; }
        .brand img { width:46px; height:auto; }
        h1 { font:700 28px/1.2 Sora,sans-serif; margin:22px 0 4px; }
        .band p { margin:0; color:#A9C3C5; }
        main { max-width:520px; margin:0 auto; padding:20px; }
        .card { background:#fff; border:1px solid var(--line); border-radius:20px; padding:20px; }
        .row { display:flex; justify-content:space-between; gap:12px; padding:6px 0; }
        .total { border-top:1px solid var(--line); margin-top:8px; padding-top:12px; font-weight:700; font-size:18px; }
        .muted { color:var(--muted); font-size:14px; }
        button, a.btn { display:block; width:100%; text-align:center; text-decoration:none; margin-top:16px; font:700 17px Manrope,sans-serif; padding:16px; border:0; border-radius:99px; cursor:pointer; }
        .pay { background:var(--gold); color:var(--ink); }
        .back { background:#fff; color:var(--teal); border:1.5px solid var(--line) !important; }
        .ok { background:#E8F7EE; border:1px solid #BFE5CC; border-radius:16px; padding:16px; margin-top:16px; }
        .warn { background:#FFF4D9; border:1px solid #F5D890; border-radius:16px; padding:16px; margin-top:16px; }
        [hidden] { display:none !important; }
        :focus-visible { outline:3px solid var(--gold); outline-offset:2px; }
    </style>
</head>
<body>
<div class="band">
    <div class="brand"><img src="/site/logo-mark.png" alt="" aria-hidden="true">Mayura Virtual Academy</div>
    <h1>{{ $p['package'] }}</h1>
    <p>{{ $p['monthly'] ? 'Renews every month. Cancel any time in the app; the days you paid for stay.' : 'Paid once. No auto-renew.' }}</p>
</div>
<main>
    <div class="card">
        <div class="row"><span>{{ $p['package'] }}</span><span>₹{{ number_format($p['price']) }}</span></div>
        <div class="row muted"><span>Includes 18% GST</span><span>₹{{ number_format($p['price'] - $p['price'] / 1.18, 2) }}</span></div>
        <div class="row total"><span>{{ $p['monthly'] ? 'Today, then every month' : 'Total' }}</span><span>₹{{ number_format($p['price']) }}</span></div>
        <p class="muted">Pay by UPI, card or net banking. {{ $p['monthly'] ? 'With UPI AutoPay you approve the monthly payment once in your UPI app.' : '' }} Your GST invoice is in the app after paying.</p>
    </div>

    <div id="done" class="ok" role="status" @if(! $p['paid']) hidden @endif><b>Payment done. Thank you!</b> <span id="invoice"></span> Taking you back to the app…</div>
    <div id="stopped" class="warn" role="status" hidden><b>Payment not finished.</b> No money was taken. Try again, or go back to the app.</div>
    <div id="error" class="warn" role="alert" hidden></div>

    <button id="pay" class="pay" type="button" @if($p['paid']) hidden @endif>Pay ₹{{ number_format($p['price']) }}</button>
    <a id="back" class="btn back" href="{{ $back }}">Back to the app</a>
</main>
<script src="https://checkout.razorpay.com/v1/checkout.js" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
(function () {
    var p = @json($p), back = @json($back);
    var el = function (id) { return document.getElementById(id); };
    function finish(msg) {
        el('pay').hidden = true; el('stopped').hidden = true; el('error').hidden = true;
        el('invoice').textContent = msg || ''; el('done').hidden = false;
        setTimeout(function () { window.location.replace(back); }, 1800);
    }
    function confirm(resp) {
        fetch(p.confirm, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(resp) })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (x) {
                if (x.ok) { finish(x.j.invoice ? 'Invoice ' + x.j.invoice + '.' : ''); return; }
                el('error').textContent = (x.j.errors && x.j.errors.payment && x.j.errors.payment[0]) || 'We could not confirm this payment yet. It will show in the app within a few minutes.';
                el('error').hidden = false;
            })
            .catch(function () { el('error').textContent = 'Paid, but the confirmation did not reach us. It will show in the app within a few minutes.'; el('error').hidden = false; });
    }
    function open() {
        if (typeof Razorpay === 'undefined') { el('error').textContent = 'Could not load the payment window. Check your internet and try again.'; el('error').hidden = false; return; }
        el('stopped').hidden = true;
        var o = { key: p.key, name: p.name, description: p.description, image: window.location.origin + '/site/logo-mark.png', prefill: p.prefill,
            theme: { color: '#0E6B73' }, handler: confirm, modal: { ondismiss: function () { el('stopped').hidden = false; } } };
        if (p.subscription_id) { o.subscription_id = p.subscription_id; } else { o.order_id = p.order_id; o.amount = p.amount; o.currency = p.currency; }
        new Razorpay(o).open();
    }
    el('pay').addEventListener('click', open);
    if (!p.paid) { window.addEventListener('load', open); } else { setTimeout(function () { window.location.replace(back); }, 1800); }
})();
</script>
</body>
</html>
