<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $page['title'] }}</title>
<meta name="description" content="{{ $page['description'] }}">
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $page['title'] }}">
<meta property="og:description" content="{{ $page['description'] }}">
<meta property="og:image" content="{{ url('/site/logo-mark.png') }}">
<meta name="theme-color" content="#071A24">
<link rel="icon" href="/site/favicon.png">
<link rel="preload" href="/site/fonts/sora-latin-800-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/site/fonts/manrope-latin-500-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/site/site.css?v={{ filemtime(public_path('site/site.css')) }}">
<script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'EducationalOrganization', 'name' => 'Mayura Virtual Academy', 'url' => url('/'), 'logo' => url('/site/logo-mark.png'), 'description' => $page['description']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
</head>
<body data-theme="{{ $page['theme'] ?? 'ink' }}">
@include('site.nav')
<main>
@foreach ($blocks as $block)
@include('site.blocks.'.$block['type'], ['b' => $block['data']])
@endforeach
</main>
@include('site.footer')
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
(()=>{const h=document.querySelector('.hero');if(!h)return;const s=[...h.querySelectorAll('.slide')],d=[...h.querySelectorAll('.dots button')];let i=0,t;
const go=n=>{s[i].classList.remove('on');d[i].classList.remove('on');i=(n+s.length)%s.length;s[i].classList.add('on');d[i].classList.add('on')};
d.forEach((b,n)=>b.onclick=()=>{go(n);start()});
const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
function start(){clearInterval(t);if(!reduce)t=setInterval(()=>go(i+1),7000)}
h.addEventListener('mouseenter',()=>clearInterval(t));h.addEventListener('mouseleave',start);h.addEventListener('focusin',()=>clearInterval(t));
window.mvaSlide=go;start()})();
</script>

</body>
</html>
