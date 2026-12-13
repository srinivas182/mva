<section class="village" id="village">
 <svg class="signal" width="700" height="600" viewBox="0 0 700 600" aria-hidden="true"><g fill="#0E6B73"><rect x="0" y="420" width="110" height="180" rx="20"/><rect x="150" y="300" width="110" height="300" rx="20"/><rect x="300" y="180" width="110" height="420" rx="20"/><rect x="450" y="40" width="110" height="560" rx="20"/></g></svg>
 <div class="wrap grid">
  <div><h2>{{ $b['title'] }}</h2><p class="lead">{{ $b['lead'] }}</p></div>
  <div class="facts">
  <div class="fact"><svg viewBox="0 0 56 56" width="56"><circle cx="28" cy="28" r="28" fill="#E1F1F1"/><path d="M16 36h4v4h-4zM24 30h4v10h-4zM32 24h4v16h-4zM40 18h4v22h-4z" fill="#0E6B73"/></svg><div><h3>{{ $b['facts'][0]['title'] }}</h3><p>{{ $b['facts'][0]['text'] }}</p></div></div>
  <div class="fact"><svg viewBox="0 0 56 56" width="56"><circle cx="28" cy="28" r="28" fill="#FDF0D2"/><path d="M28 16v18m-7-7 7 7 7-7M18 40h20" stroke="#B57F0D" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg><div><h3>{{ $b['facts'][1]['title'] }}</h3><p>{{ $b['facts'][1]['text'] }}</p></div></div>
  <div class="fact"><svg viewBox="0 0 56 56" width="56"><circle cx="28" cy="28" r="28" fill="#E3F7E8"/><path d="M18 38l2-6a11 11 0 1 1 4 4z" stroke="#1E9E52" stroke-width="3" fill="none" stroke-linejoin="round"/></svg><div><h3>{{ $b['facts'][2]['title'] }}</h3><p>{{ $b['facts'][2]['text'] }}</p></div></div>
  <div class="fact"><svg viewBox="0 0 56 56" width="56"><circle cx="28" cy="28" r="28" fill="#E8EAFB"/><path d="M28 17l3.2 6.6 7.3 1-5.3 5.1 1.3 7.2L28 33.5l-6.5 3.4 1.3-7.2-5.3-5.1 7.3-1z" fill="#4C5BD9"/></svg><div><h3>{{ $b['facts'][3]['title'] }}</h3><p>{{ $b['facts'][3]['text'] }}</p></div></div>
  </div>
 </div>
</section>
