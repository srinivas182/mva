<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#071A24">
    <title>Joining a class · Mayura Virtual Academy</title>
    @include('billing.partials.style')
</head>
<body>
@php($first = trim(strtok((string) $m->student->name, ' ') ?: '') ?: 'Your child')
<div class="band">
    <div class="brand"><img src="/site/logo-mark.png" alt="" aria-hidden="true">Mayura Virtual Academy</div>
    <h1>{{ $first }} wants to join {{ $m->batch->name }} at {{ $m->batch->partner->name }}</h1>
    <p>Because {{ $first }} is under 18, we ask you first.</p>
</div>
<main>
    @if ($done)
        <div class="{{ $m->status === 'active' ? 'ok' : 'warn' }}" role="status">
            <b>{{ $m->status === 'active' ? 'Thank you. '.$first.' has joined the class.' : 'Thank you. '.$first.' will not join the class.' }}</b>
            {{ $first }} can leave the class any time in the app (Me).
        </div>
    @else
        <div class="card">
            <p><b>The class's lecturers and mentor would see:</b></p>
            <ul>@foreach ($sees as $s)<li>{{ $s }}</li>@endforeach</ul>
            <p>{{ $never }}</p>
        </div>
        <form method="post" action="{{ $action }}">
            @csrf
            <button class="pay" name="answer" value="yes" type="submit">Yes, join the class</button>
            <button class="btn back" name="answer" value="no" type="submit">No</button>
        </form>
    @endif
</main>
</body>
</html>
