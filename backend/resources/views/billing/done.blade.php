<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Thank you · Mayura Virtual Academy</title>
    @include('billing.partials.style')
</head>
<body>
<div class="band">
    <div class="brand"><img src="/site/logo-mark.png" alt="" aria-hidden="true">Mayura Virtual Academy</div>
    @if ($paid)
        <h1>Thank you</h1>
        <p>The plan is active. Open the Mayura Virtual Academy app; it updates on its own within a minute.</p>
    @else
        <h1>Payment not finished</h1>
        <p>No money was taken. Open the link in the message again to try once more.</p>
    @endif
</div>
<main>
    @if ($paid)
        <div class="ok" role="status"><b>Payment received.</b> The GST invoice is in the app under Me → Plan.</div>
    @else
        <div class="warn" role="status">If money left your account, it will show in the app within a few minutes, or come back to you automatically.</div>
    @endif
</main>
</body>
</html>
