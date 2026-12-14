<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Join with code {{ $code }} · Mayura Virtual Academy</title>
    @include('billing.partials.style')
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        .code { font:700 40px/1 Sora,sans-serif; letter-spacing:.08em; text-align:center; background:#fff; border:2px dashed var(--teal); border-radius:20px; padding:22px; margin:6px 0 4px; }
        ol { padding-left:22px; margin:0; } li { margin:10px 0; }
    </style>
</head>
<body>
<div class="band">
    <div class="brand"><img src="/site/logo-mark.png" alt="" aria-hidden="true">Mayura Virtual Academy</div>
    <h1>NEET and JEE preparation, on your phone</h1>
    @if (! empty($seat))
        <p>{{ $from }} has given you a seat: <b>{{ $seat }}</b>, paid for. Nothing to pay.</p>
    @else
        <p>{{ $from ? "{$from} invites you to study with Mayura Virtual Academy." : 'You have been invited to study with Mayura Virtual Academy.' }}</p>
    @endif
</div>
<main>
    <p class="muted">{{ empty($seat) ? 'Your code' : 'Your seat code' }}</p>
    <div class="code" aria-label="Code {{ implode(' ', str_split($code)) }}">{{ $code }}</div>
    <div class="card" style="margin-top:16px">
        <ol>
            <li>Install the Mayura Virtual Academy app, or use it in your browser.</li>
            <li>Sign in with your mobile number.</li>
            <li>Go to <b>Me → Your plan → Have a code?</b> and enter <b>{{ $code }}</b>{{ empty($seat) ? ' within 30 days' : '' }}.</li>
        </ol>
    </div>
    <a class="btn pay" href="{{ $androidUrl }}">Get the Android app</a>
    <a class="btn back" href="{{ $appUrl }}">Open in the browser</a>
</main>
</body>
</html>
