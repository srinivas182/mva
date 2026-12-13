<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Pay · Mayura Virtual Academy</title>
    @include('billing.partials.style')
</head>
<body>
@php($web = str_starts_with($back, route('pay.done')))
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

    <div id="done" class="ok" role="status" @if(! $p['paid']) hidden @endif><b>Payment done. Thank you!</b> <span id="invoice"></span> {{ $web ? 'Finishing…' : 'Taking you back to the app…' }}</div>
    <div id="stopped" class="warn" role="status" hidden><b>Payment not finished.</b> No money was taken. Try again{{ $web ? '' : ', or go back to the app' }}.</div>
    <div id="error" class="warn" role="alert" hidden></div>

    <button id="pay" class="pay" type="button" @if($p['paid']) hidden @endif>Pay ₹{{ number_format($p['price']) }}</button>
    <a id="back" class="btn back" href="{{ $back }}">{{ $web ? 'Close' : 'Back to the app' }}</a>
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
            theme: { color: '#0E6B73' }, handler: confirm,
            // Sprint 9A: UPI first (most students' parents pay by UPI).
            config: { display: { blocks: { upi: { name: 'Pay by UPI', instruments: [{ method: 'upi' }] } }, sequence: ['block.upi'], preferences: { show_default_blocks: true } } }, modal: { ondismiss: function () { el('stopped').hidden = false; } } };
        if (p.subscription_id) { o.subscription_id = p.subscription_id; } else { o.order_id = p.order_id; o.amount = p.amount; o.currency = p.currency; }
        new Razorpay(o).open();
    }
    el('pay').addEventListener('click', open);
    if (!p.paid) { window.addEventListener('load', open); } else { setTimeout(function () { window.location.replace(back); }, 1800); }
})();
</script>
</body>
</html>
