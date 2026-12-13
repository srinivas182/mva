<section class="why" id="why"><div class="wrap">
 <h2>{{ $b['title'] }}</h2>
 <p class="sub">{{ $b['sub'] }}</p>
 <div class="exam-rows">
@foreach ($b['exams'] as $e)
  <div class="er"><h3>{{ $e['name'] }}</h3><p>{{ $e['what'] }}</p><div class="to">{{ $e['opens'] }}</div></div>
@endforeach
 </div>
 <div class="gains">
@foreach ($b['gains'] as $g)
  <div class="gain"><h3><i></i>{{ $g['title'] }}</h3><p>{{ $g['text'] }}</p></div>
@endforeach
 </div>
</div></section>
