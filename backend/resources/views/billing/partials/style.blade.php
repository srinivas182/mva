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
        fieldset.plans { border:0; padding:0; margin:0 0 16px; display:grid; gap:10px; }
        legend { margin-bottom:8px; }
        .plan { display:flex; gap:12px; align-items:flex-start; background:#fff; border:1.5px solid var(--line); border-radius:18px; padding:16px; cursor:pointer; }
        .plan:has(input:checked) { border-color:var(--teal); box-shadow:0 0 0 2px var(--teal) inset; }
        .plan input { margin-top:5px; accent-color:var(--teal); }
        .plan-body { flex:1; display:grid; gap:2px; }
        .price { display:grid; text-align:right; gap:2px; }
        .field { display:grid; gap:6px; font-weight:700; }
        select { font:500 16px Manrope,sans-serif; padding:12px; border:1.5px solid var(--line); border-radius:12px; background:#fff; }
        .center { text-align:center; }
    </style>
