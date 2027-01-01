{{-- Sprint 28D: the chapter cheat sheet — one page, everything to remember in the exam. --}}
<section class="cheat">
    @if ($mode === 'booklet')<h2>{{ $L['cheat'] }}</h2>@endif
    @if ($cheat['past_total'])<p class="muted">{{ $L['past_total'] }}: {{ $cheat['past_total'] }}</p>@endif
    <div class="cheat-grid">
        @foreach ($cheat['rows'] as $r)
            <div class="cheat-card">
                <div class="cheat-topic">{{ $r['topic'] }} @if ($r['past'])<span class="pill">{{ $r['past'] }}× {{ $L['asked_short'] }}</span>@endif</div>
                @foreach ($r['formulas'] as $f)<div class="formula small">{{ $f }}</div>@endforeach
                @foreach ($r['asked'] as $a)<div><span class="label">{{ $L['asked_label'] }}:</span> {{ $a }}</div>@endforeach
                @foreach ($r['traps'] as $x)<div><span class="label warn">{{ $L['trap'] }}:</span> {{ $x['trap'] }}@if ($x['avoid']) — {{ $x['avoid'] }}@endif</div>@endforeach
                @foreach ($r['savers'] as $s)<div><span class="label">{{ $L['saver'] }}:</span> {{ $s }}</div>@endforeach
            </div>
        @endforeach
    </div>
    @if (! $cheat['rows'])<p class="muted">{{ $L['cheat_empty'] }}</p>@endif
</section>
