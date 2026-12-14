<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Sharing study days · Mayura Virtual Academy</title>
    @include('billing.partials.style')
</head>
<body>
@php($first = trim(strtok((string) $share->student->name, ' ') ?: '') ?: 'Your child')
<div class="band">
    <div class="brand"><img src="/site/logo-mark.png" alt="" aria-hidden="true">Mayura Virtual Academy</div>
    <h1>{{ $first }} wants to share study days with {{ $share->partner->name }}</h1>
    <p>Because {{ $first }} is under 18, we ask you first.</p>
</div>
<main>
    @if ($done)
        <div class="{{ $share->status === 'on' ? 'ok' : 'warn' }}" role="status">
            <b>{{ $share->status === 'on' ? 'Thank you. Sharing is on.' : 'Sharing is off.' }}</b>
            {{ $first }} can change this any time in the app (Me).
        </div>
    @else
        <div class="card">
            <p><b>{{ $share->partner->name }} would see:</b></p>
            <ul>
                <li>how many days {{ $first }} studied in the last week</li>
                <li>how many lessons {{ $first }} has finished</li>
            </ul>
            <p><b>They would never see</b> marks, ranks, questions {{ $first }} asked, or anything about wellbeing.</p>
        </div>
        <form method="post" action="{{ $action }}">
            @csrf
            <button class="pay" name="answer" value="yes" type="submit">Yes, share study days</button>
            <button class="btn back" name="answer" value="no" type="submit">No, keep them private</button>
        </form>
    @endif
</main>
</body>
</html>
