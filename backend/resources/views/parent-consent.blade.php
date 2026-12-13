<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0a2e3f">
    <title>Parent consent · Mayura Virtual Academy</title>
    <style>
        :root { --ink:#0a2e3f; --teal:#0e6b73; --gold:#f2b233; --bg:#eef3f4; --line:#d3dfe2; --muted:#52707a; }
        * { box-sizing:border-box; }
        body { margin:0; font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); background:var(--bg); }
        header { background:var(--ink); color:#fff; padding:14px 18px; display:flex; align-items:center; gap:10px; }
        header b { font-size:17px; } header span { opacity:.75; font-size:13px; display:block; }
        .dot { width:12px; height:12px; border-radius:50%; background:var(--gold); box-shadow:0 0 0 4px rgba(242,178,51,.25); flex:none; }
        main { max-width:560px; margin:0 auto; padding:18px 16px 40px; }
        h1 { font-size:21px; line-height:1.3; margin:4px 0 10px; } h2 { font-size:16px; margin:18px 0 6px; }
        ul { margin:0; padding-left:20px; } li { margin:4px 0; }
        .card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:16px; margin-top:14px; }
        label { display:block; font-weight:600; font-size:14px; margin:14px 0 6px; }
        input[type=text] { width:100%; font:inherit; padding:12px; border:1px solid var(--line); border-radius:10px; }
        .check { display:flex; gap:10px; align-items:flex-start; font-weight:400; } .check input { width:22px; height:22px; margin-top:2px; flex:none; }
        .go { display:block; width:100%; margin-top:16px; font:inherit; font-weight:700; font-size:17px; padding:15px; border:0; border-radius:12px; background:var(--teal); color:#fff; }
        .plain { display:block; width:100%; margin-top:10px; font:inherit; font-weight:600; padding:13px; border:1px solid var(--line); border-radius:12px; background:#fff; color:var(--ink); }
        .ok { background:#e7f6ee; border:1px solid #b5e2c8; color:#0f5132; border-radius:12px; padding:14px; }
        .warn { background:#fff6e0; border:1px solid #f1d59a; color:#6b4a00; border-radius:12px; padding:14px; }
        .err { color:#b42318; font-size:14px; margin-top:8px; } .muted { color:var(--muted); font-size:14px; }
        details summary { cursor:pointer; font-weight:600; color:var(--teal); padding:8px 0; }
        :focus-visible { outline:3px solid var(--gold); outline-offset:2px; }
    </style>
</head>
<body>
<header><span class="dot" aria-hidden="true"></span><div><b>Mayura Virtual Academy</b><span>Parent or guardian consent</span></div></header>
<main>
@php($name = $student->name ?: 'Your child')
@if ($consent->status === 'granted')
    <div class="ok" role="status"><b>Thank you, {{ $consent->parent_name }}.</b> {{ $name }} can now start learning. You will get a short progress summary on WhatsApp every week.</div>
    <details class="card">
        <summary>Withdraw consent</summary>
        <p class="muted">If you withdraw, {{ $name }}'s account is paused and signed out on every device, and we stop using their information.</p>
        <form method="post" action="{{ url('/parent-consent/'.$token.'/withdraw') }}">
            @csrf
            <label class="check"><input type="checkbox" name="confirm" value="1" required> I want to withdraw my consent for {{ $name }}.</label>
            <button class="plain">Withdraw consent</button>
        </form>
    </details>
@elseif ($consent->status === 'withdrawn')
    <div class="warn" role="status">Consent has been withdrawn. {{ $name }}'s account is paused. To start again, {{ $name }} can send a new request from the app.</div>
@elseif ($consent->status === 'declined')
    <div class="warn" role="status">You chose not to give consent. {{ $name }} cannot use the app until a parent or guardian agrees.</div>
@elseif ($expired || $consent->status !== 'pending')
    <div class="warn" role="status">This link has expired. Ask {{ $name }} to send a new one from the app.</div>
@else
    <h1>{{ $name }} has joined Mayura Virtual Academy to prepare for NEET and JEE.</h1>
    <p>Because {{ $name }} is under 18, the law asks a parent or guardian to agree before we use their information. Please read this short note.</p>
    <div class="card">
        <h2>What we collect</h2>
        <ul>@foreach ($notice['collected'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        <h2>Why</h2>
        <ul>@foreach ($notice['purposes'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        <h2>Our promises</h2>
        <ul>@foreach ($notice['promises'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        <p class="muted">Questions: {{ $notice['contact'] }} · Notice {{ $notice['version'] }}</p>
    </div>
    <form method="post" action="{{ url('/parent-consent/'.$token) }}" class="card">
        @csrf
        <label for="parent_name">Your name</label>
        <input type="text" id="parent_name" name="parent_name" value="{{ old('parent_name') }}" required maxlength="80" autocomplete="name">
        @error('parent_name')<p class="err">{{ $message }}</p>@enderror
        <label class="check"><input type="checkbox" name="confirm" value="1"> I am {{ $name }}'s {{ $consent->relation ?? 'parent or guardian' }} and I agree to the above.</label>
        @error('confirm')<p class="err">Please tick the box to agree.</p>@enderror
        @error('decision')<p class="err">{{ $message }}</p>@enderror
        <button class="go" name="decision" value="agree">I agree</button>
        <button class="plain" name="decision" value="decline" formnovalidate>I do not agree</button>
    </form>
@endif
</main>
</body>
</html>
