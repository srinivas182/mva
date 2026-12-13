<section class="teachers" id="teachers"><div class="wrap">
 <div class="head">
  <div><h2>{{ $b['title'] }}</h2>
  <p class="sub">{{ $b['sub'] }}</p></div>
  <div class="chat">
   <div class="b me">{{ $b['chat_q'] ?? '' }}<small style="color:#CDE6E7">9:12 pm</small></div>
   <div class="b him"><div class="av">{{ $b['list'][1]['initial'] ?? 'N' }}</div><div>{{ $b['chat_a'] ?? '' }}<small style="color:#56646F">9:12 pm</small></div></div>
  </div>
 </div>
 <div class="tline">
@foreach ($b['list'] as $t)
  <div class="tc"><div class="ring"><div>{{ $t['initial'] }}</div></div><h3>{{ $t['name'] }}</h3><div class="subj">{{ $t['subject'] }}</div><p class="ben">{{ $t['benefit'] }}</p><p>{{ $t['tribute'] }}</p></div>
@endforeach
 </div>
 <p class="sub" style="font-size:15px;margin-top:56px;color:#4A6169">{{ $b['note'] }}</p>
</div></section>
<!-- PARENTS -->
