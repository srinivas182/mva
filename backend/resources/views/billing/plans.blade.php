<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Choose a plan · Mayura Virtual Academy</title>
    @include('billing.partials.style')
</head>
<body>
<div class="band">
    <div class="brand"><img src="/site/logo-mark.png" alt="" aria-hidden="true">Mayura Virtual Academy</div>
    <h1>{{ $name ? "Keep {$name} learning" : 'Keep learning' }}</h1>
    <p>
        @if ($access['state'] === 'ended')
            The plan has ended. Pick a plan to open lessons, practice and tests again.
        @elseif ($access['days_left'] > 0)
            {{ $access['days_left'] }} {{ $access['days_left'] === 1 ? 'day' : 'days' }} left. Paying now adds time after that, so no day is lost.
        @else
            Pick a plan to keep going.
        @endif
    </p>
</div>
<main>
    @if (! $access['payments_open'])
        <div class="warn" role="status"><b>Payments open soon.</b> Studying stays open until then.</div>
    @elseif (! count($packages))
        <div class="warn" role="status"><b>No plans to show right now.</b> Please write to us and we will help.</div>
    @else
        <form method="post" action="{{ $action }}">
            @csrf
            <fieldset class="plans">
                <legend class="muted">Plans for {{ $name ?? 'this student' }}</legend>
                @foreach ($packages as $i => $p)
                    <label class="plan">
                        <input type="radio" name="package_id" value="{{ $p['id'] }}" @checked(old('package_id', $packages[0]['id']) == $p['id'])>
                        <span class="plan-body">
                            <b>{{ $p['name'] }}</b>
                            <span class="muted">{{ $p['billing'] === 'monthly' ? 'Renews every month' : 'Paid once, '.$p['months'].' '.($p['months'] === 1 ? 'month' : 'months').', no auto-renew' }}</span>
                            @if (! empty($p['saves']))<span class="muted">NEET + JEE together: you save ₹{{ number_format($p['saves']) }}</span>@endif
                            @if ($p['summary'])<span class="muted">{{ $p['summary'] }}</span>@endif
                        </span>
                        <span class="price">
                            @if ($p['was'])<s class="muted">₹{{ number_format($p['was']) }}</s>@endif
                            <b>₹{{ number_format($p['price']) }}</b>
                            @if ($p['months'] > 1)<span class="muted">₹{{ number_format($p['per_month']) }}/month</span>@endif
                        </span>
                    </label>
                @endforeach
            </fieldset>
            <label class="field">
                <span>State (for the GST invoice)</span>
                <select name="state" required>
                    <option value="">Choose…</option>
                    @foreach ($states as $s)
                        <option value="{{ $s }}" @selected(old('state', $state) === $s)>{{ $s }}</option>
                    @endforeach
                </select>
            </label>
            @if ($errors->any())<div class="warn" role="alert">{{ $errors->first() }}</div>@endif
            <button class="pay" type="submit">Continue to pay</button>
            <p class="muted center">Prices include 18% GST. UPI, cards and net banking. Full refund within 7 days of the first payment.</p>
        </form>
    @endif
</main>
</body>
</html>
