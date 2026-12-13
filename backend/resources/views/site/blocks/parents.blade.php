@php($lines = array_values(array_filter(explode("\n", (string) ($b['example'] ?? '')), fn ($l) => trim($l) !== '')))
<section class="parents" id="parents"><div class="wrap grid">
 <div class="wa">
  <div class="b him">
@foreach ($lines as $i => $line)
{!! $i === 0 ? '<b>'.e($line).'</b>' : '<br>'.e($line) !!}
@endforeach
<small>Sun 7:00 pm</small></div>
  <div class="b me">{{ $b['reply'] ?? '' }}<small>7:04 pm ✓✓</small></div>
 </div>
 <div><h2>{{ $b['title'] }}</h2><p class="lead">{{ $b['lead'] }}</p></div>
</div></section>
