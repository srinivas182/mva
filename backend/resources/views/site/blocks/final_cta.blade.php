<section class="final" id="start">
 <div class="c">
  <h2>{{ $b['title'] }}</h2>
  <p class="lead">{{ $b['lead'] }}@if ($priceLine) {{ $priceLine }}@endif</p>
  <div class="ctas"><a class="btn gold" href="{{ $androidUrl }}">{{ $b['android'] }}</a><a class="btn ghost" href="{{ $appUrl }}">{{ $b['web'] }}</a></div>
 </div>
 <svg viewBox="0 380 1440 440" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
  <circle cx="720" cy="700" r="240" fill="url(#sun)"/>
  <path d="M0 650 C 300 600, 520 640, 720 610 S 1140 590, 1440 620 V820 H0Z" fill="#1E3F63" opacity=".9"/>
  <path d="M0 720 C 300 690, 600 720, 900 700 S 1300 690, 1440 700 V820 H0Z" fill="#06141D"/>
  <path d="M260 760 C 420 740, 560 700, 700 680" stroke="#F2B233" stroke-width="5" fill="none" stroke-linecap="round"/>
  <g fill="#06141D"><circle cx="704" cy="626" r="13"/><path d="M694 640 C 688 656, 690 672, 694 684 L 714 684 C 716 670, 716 654, 712 642Z"/><path d="M712 648 L 736 628 L 740 634 L 716 658Z"/></g>
 </svg>
 <div class="pwrap" id="partners"><div class="wrap partners"><div><h3>{{ $b['partners_title'] }}</h3><p style="color:#BFD6D8">{{ $b['partners_text'] }}</p></div><a class="btn ghost" href="{{ $contactUrl }}">{{ $b['partners_cta'] }}</a></div></div>
</section>
