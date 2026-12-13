<section class="loop" id="loop">
 <svg class="path" viewBox="0 0 1440 1500" preserveAspectRatio="none" aria-hidden="true">
  <defs><linearGradient id="pg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F2B233"/><stop offset=".5" stop-color="#FFD98A"/><stop offset="1" stop-color="#F2B233"/></linearGradient></defs>
  <path d="M720 0 C 720 120, 230 140, 230 330 S 1210 520, 1210 760 S 230 950, 230 1180 S 720 1380, 720 1500" stroke="url(#pg)" stroke-width="3" fill="none" stroke-opacity=".7" stroke-dasharray="1 11" stroke-linecap="round"/>
 </svg>
 <div class="wrap">
  <div class="intro"><h2>{{ $b['title'] }}</h2><p>{{ $b['sub'] }}</p></div>

  <div class="step">
   <div class="art"><svg viewBox="0 0 560 420">
    <defs><radialGradient id="orb" cx=".4" cy=".35"><stop offset="0" stop-color="#5EE0DC"/><stop offset=".6" stop-color="#0E6B73"/><stop offset="1" stop-color="#062F38"/></radialGradient>
    <radialGradient id="halo"><stop offset="0" stop-color="#16A3A5" stop-opacity=".45"/><stop offset="1" stop-color="#16A3A5" stop-opacity="0"/></radialGradient></defs>
    <circle cx="280" cy="210" r="210" fill="url(#halo)"/>
    <ellipse cx="280" cy="210" rx="70" ry="170" fill="url(#orb)"/>
    <ellipse cx="258" cy="150" rx="14" ry="60" fill="#fff" opacity=".25"/>
    <ellipse cx="280" cy="210" rx="250" ry="60" fill="none" stroke="#8FE3E0" stroke-opacity=".35" stroke-dasharray="3 7"/>
    <path d="M40 120 L280 120 L520 320" stroke="#F2B233" stroke-width="3" fill="none"/>
    <path d="M40 120 L280 210 L520 300" stroke="#5EE0DC" stroke-width="3" fill="none"/>
    <path d="M470 380 a40 40 0 1 0 60 -30" stroke="#fff" stroke-opacity=".5" stroke-width="2" fill="none"/><path d="M528 338 l4 14 l-14 -2" stroke="#fff" stroke-opacity=".5" stroke-width="2" fill="none"/>
   </svg></div>
   <div><div class="verb"><i></i>{{ $b['steps'][0]['label'] }}</div><h3>{{ $b['steps'][0]['title'] }}</h3><p>{{ $b['steps'][0]['text'] }}</p></div>
  </div>

  <div class="step flip">
   <div class="art"><svg viewBox="0 0 560 420">
    <defs><linearGradient id="st" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#16A3A5"/><stop offset="1" stop-color="#F2B233"/></linearGradient>
    <linearGradient id="stf" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F2B233" stop-opacity=".25"/><stop offset="1" stop-color="#F2B233" stop-opacity="0"/></linearGradient></defs>
    <path d="M30 380 H130 V310 H230 V240 H330 V200 H360 V250 H430 V150 H530 V420 H30Z" fill="url(#stf)"/>
    <path d="M30 380 H130 V310 H230 V240 H330 V200 H360 V250 H430 V150 H530" stroke="url(#st)" stroke-width="4" fill="none" stroke-linejoin="round"/>
    <g font-family="Manrope" font-weight="700" font-size="15" fill="#CFE0E1">
     <circle cx="130" cy="310" r="7" fill="#16A3A5"/><text x="96" y="294">Right</text>
     <circle cx="230" cy="240" r="7" fill="#3FB8B0"/><text x="196" y="224">Right</text>
     <circle cx="345" cy="200" r="7" fill="#F28A5B"/><text x="300" y="184">Missed it</text>
     <text x="350" y="282" fill="#8FB3B6" font-weight="600">idea again, then easier</text>
     <circle cx="430" cy="150" r="7" fill="#F2B233"/><text x="395" y="132">Right</text>
     <text x="452" y="110" fill="#F2B233" font-family="Sora" font-size="18" font-weight="800">Level 4</text>
    </g>
   </svg></div>
   <div><div class="verb"><i></i>{{ $b['steps'][1]['label'] }}</div><h3>{{ $b['steps'][1]['title'] }}</h3><p>{{ $b['steps'][1]['text'] }}</p></div>
  </div>

  <div class="step">
   <div class="art"><svg viewBox="0 0 560 420">
    <g font-family="Manrope" font-size="19" font-weight="600">
     <rect x="60" y="60" width="440" height="66" rx="22" fill="#fff" fill-opacity=".05"/><text x="96" y="101" fill="#CFE0E1">A. v = +20 cm</text>
     <rect x="60" y="146" width="440" height="66" rx="22" fill="#F2B233" fill-opacity=".12" stroke="#F2B233" stroke-opacity=".6"/><text x="96" y="187" fill="#FFE3A3">B. v = −20 cm</text>
     <text x="330" y="187" fill="#F2B233" font-size="15" font-weight="800">62% pick this</text>
     <rect x="60" y="232" width="440" height="66" rx="22" fill="#fff" fill-opacity=".05"/><text x="96" y="273" fill="#CFE0E1">C. v = 10 cm</text>
    </g>
    <path d="M300 190 C 360 300, 420 330, 470 350" stroke="#F2B233" stroke-width="2" fill="none" stroke-dasharray="4 6"/>
    <text x="250" y="384" font-family="Sora" font-weight="700" font-size="20" fill="#fff">The trap: forgetting the sign</text>
   </svg></div>
   <div><div class="verb"><i></i>{{ $b['steps'][2]['label'] }}</div><h3>{{ $b['steps'][2]['title'] }}</h3><p>{{ $b['steps'][2]['text'] }}</p></div>
  </div>

  <div class="step flip">
   <div class="art"><svg viewBox="0 0 560 420">
    <defs><linearGradient id="sky" x1="0" x2="1"><stop offset="0" stop-color="#F2B233"/><stop offset=".5" stop-color="#16A3A5"/><stop offset="1" stop-color="#4C5BD9"/></linearGradient></defs>
    <path d="M40 330 A 240 240 0 0 1 520 330" stroke="url(#sky)" stroke-width="3" fill="none"/>
    <circle cx="100" cy="225" r="26" fill="#F2B233"/><circle cx="100" cy="225" r="44" fill="#F2B233" fill-opacity=".15"/>
    <path d="M478 206 a26 26 0 1 0 22 36 a20 20 0 1 1 -22 -36z" fill="#C9CEFF"/>
    <g font-family="Manrope">
     <text x="60" y="292" font-weight="800" font-size="16" fill="#F2B233">6:30 am</text>
     <text x="60" y="318" font-weight="600" font-size="17" fill="#E3EEEF">Today: lens formula.</text>
     <text x="60" y="342" font-weight="600" font-size="17" fill="#9FBCBF">Watch the sign of u.</text>
     <text x="330" y="292" font-weight="800" font-size="16" fill="#C9CEFF">9:00 pm</text>
     <text x="330" y="318" font-weight="600" font-size="17" fill="#E3EEEF">Three in a row on</text>
     <text x="330" y="342" font-weight="600" font-size="17" fill="#9FBCBF">refraction. Rest well.</text>
    </g>
   </svg></div>
   <div><div class="verb"><i></i>{{ $b['steps'][3]['label'] }}</div><h3>{{ $b['steps'][3]['title'] }}</h3><p>{{ $b['steps'][3]['text'] }}</p></div>
  </div>
 </div>
</section>
<!-- A DAY -->
