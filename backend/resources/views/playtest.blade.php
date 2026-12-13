<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0a2e3f">
    <title>Video test · Mayura Virtual Academy</title>
    <style>
        :root { --ink:#0a2e3f; --teal:#0e6b73; --gold:#f2b233; --bg:#eef3f4; --line:#d3dfe2; --muted:#52707a; }
        * { box-sizing:border-box; }
        body { margin:0; font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; color:var(--ink); background:var(--bg); }
        header { background:var(--ink); color:#fff; padding:14px 18px; display:flex; align-items:center; gap:10px; }
        header b { font-size:17px; } header span { opacity:.75; font-size:13px; display:block; }
        .dot { width:12px; height:12px; border-radius:50%; background:var(--gold); box-shadow:0 0 0 4px rgba(242,178,51,.25); flex:none; }
        main { max-width:560px; margin:0 auto; padding:18px 16px 40px; }
        h1 { font-size:21px; line-height:1.25; margin:4px 0 6px; }
        p { margin:0 0 12px; } .muted { color:var(--muted); font-size:14px; }
        label { display:block; font-weight:600; font-size:14px; margin:14px 0 6px; }
        input, textarea { width:100%; font:inherit; padding:12px; border:1px solid var(--line); border-radius:10px; background:#fff; color:var(--ink); }
        .chips { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; }
        .chip, .scale button { font:inherit; font-weight:600; padding:12px 6px; border-radius:10px; border:1px solid var(--line); background:#fff; color:var(--ink); }
        .chip[aria-pressed=true], .scale button[aria-pressed=true] { background:var(--teal); border-color:var(--teal); color:#fff; }
        .go { display:block; width:100%; margin-top:20px; font:inherit; font-weight:700; font-size:17px; padding:15px; border:0; border-radius:12px; background:var(--teal); color:#fff; }
        .go:disabled { opacity:.45; } .link { background:none; border:0; color:var(--teal); font:inherit; text-decoration:underline; padding:10px 0; }
        .card { background:#fff; border:1px solid var(--line); border-radius:14px; padding:16px; margin-top:14px; }
        .stage { position:relative; background:#000; border-radius:12px; overflow:hidden; aspect-ratio:16/9; margin-top:12px; }
        .stage video, .stage iframe { position:absolute; inset:0; width:100%; height:100%; border:0; }
        .badge { position:absolute; top:8px; left:8px; background:rgba(10,46,63,.85); color:#fff; font-size:12px; padding:3px 8px; border-radius:20px; }
        .bar { height:8px; background:var(--line); border-radius:8px; overflow:hidden; margin-top:12px; } .bar i { display:block; height:100%; width:0; background:var(--gold); transition:width .5s; }
        .row { display:flex; justify-content:space-between; font-size:13px; color:var(--muted); margin-top:6px; }
        .scale { display:grid; grid-template-columns:repeat(5,1fr); gap:6px; }
        .yn { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
        .err { color:#b42318; font-size:14px; margin-top:8px; }
        :focus-visible { outline:3px solid var(--gold); outline-offset:2px; }
    </style>
    @vite('resources/js/playtest.ts')
</head>
<body>
<header><span class="dot" aria-hidden="true"></span><div><b>Mayura Virtual Academy</b><span>Video playback test</span></div></header>
<main id="app" aria-live="polite"><p class="muted">Loading…</p></main>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">window.PLAYTEST = @json($config);</script>
</body>
</html>
