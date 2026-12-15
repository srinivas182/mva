<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0a2e3f">
    <title>Three quick questions · Mayura Virtual Academy</title>
    <style>
        :root { --ink:#0a2e3f; --teal:#0e6b73; --gold:#f2b233; --bg:#eef3f4; --line:#d3dfe2; --muted:#52707a; }
        * { box-sizing:border-box; }
        body { margin:0; font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); background:var(--bg); }
        header { background:var(--ink); color:#fff; padding:14px 18px; display:flex; align-items:center; gap:10px; }
        header b { font-size:17px; } header span { opacity:.75; font-size:13px; display:block; }
        .dot { width:12px; height:12px; border-radius:50%; background:var(--gold); box-shadow:0 0 0 4px rgba(242,178,51,.25); flex:none; }
        main { max-width:560px; margin:0 auto; padding:18px 16px 40px; }
        h1 { font-size:21px; line-height:1.3; margin:4px 0 10px; }
        fieldset { border:1px solid var(--line); border-radius:14px; background:#fff; padding:14px; margin:14px 0 0; }
        legend { font-weight:600; padding:0 4px; }
        .scale { display:flex; gap:6px; margin-top:8px; } .scale label { flex:1; text-align:center; border:1px solid var(--line); border-radius:10px; padding:10px 0; cursor:pointer; }
        .scale input { position:absolute; opacity:0; } .scale input:checked + span { font-weight:700; color:var(--teal); }
        .scale label:has(input:checked) { border-color:var(--teal); background:#e8f4f5; }
        .ends { display:flex; justify-content:space-between; font-size:13px; color:var(--muted); margin-top:4px; }
        textarea { width:100%; font:inherit; padding:12px; border:1px solid var(--line); border-radius:10px; min-height:90px; }
        .go { display:block; width:100%; margin-top:16px; font:inherit; font-weight:700; font-size:17px; padding:15px; border:0; border-radius:12px; background:var(--teal); color:#fff; }
        .ok { background:#e7f6ee; border:1px solid #b5e2c8; color:#0f5132; border-radius:12px; padding:14px; }
        .warn { background:#fff6e0; border:1px solid #f1d59a; color:#6b4a00; border-radius:12px; padding:14px; }
        :focus-visible { outline:3px solid var(--gold); outline-offset:2px; }
    </style>
</head>
<body>
<header><span class="dot" aria-hidden="true"></span><div><b>Mayura Virtual Academy</b><span>For parents</span></div></header>
<main>
@if ($done)
    <div class="ok" role="status"><b>Thank you.</b> Your answers help us make MVA better for {{ $name }} and every student.</div>
@elseif (! $open)
    <div class="warn" role="status">These questions are closed for now. Thank you for supporting {{ $name }}.</div>
@else
    <h1>Three quick questions about {{ $name }}'s study with MVA</h1>
    <p>Choose 1 (not at all) to 5 (very much). It takes a minute; your answers are not shared with {{ $name }}'s college.</p>
    <form method="post" action="{{ $action }}">
        @csrf
        @foreach ($questions as $key => $text)
            <fieldset>
                <legend>{{ $text }}</legend>
                <div class="scale">
                    @for ($i = 1; $i <= 5; $i++)
                        <label><input type="radio" name="scores[{{ $key }}]" value="{{ $i }}" required><span>{{ $i }}</span></label>
                    @endfor
                </div>
                <div class="ends"><span>Not at all</span><span>Very much</span></div>
            </fieldset>
        @endforeach
        <fieldset>
            <legend>Anything else? (optional)</legend>
            <textarea name="comment" maxlength="500"></textarea>
        </fieldset>
        <button class="go">Send</button>
    </form>
@endif
</main>
</body>
</html>
