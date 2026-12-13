<section class="gen gen-grid"><div class="wrap">
 <h2>{{ $b['title'] }}</h2>
 @if ($b['sub'] !== '')<p class="sub">{{ $b['sub'] }}</p>@endif
 <div class="gen-cards">
 @foreach ($b['items'] as $it)
  <div class="gen-card"><h3><i></i>{{ $it['title'] }}</h3><p>{{ $it['text'] }}</p></div>
 @endforeach
 </div>
</div></section>
