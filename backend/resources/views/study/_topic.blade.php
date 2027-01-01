{{-- Sprint 28D: one topic's study notes. --}}
<section class="topic">
    @if ($mode === 'booklet')<h2>{{ $t['title'] }}</h2>@endif
    @if ($t['sample'])<p class="demo">{{ $lang === 'kn' ? 'ಪ್ರಾಯೋಗಿಕ ಟಿಪ್ಪಣಿ: ಆ್ಯಪ್ ಪರೀಕ್ಷೆಗಾಗಿ ಮಾತ್ರ.' : 'Demo notes: for testing the app, not yet real teaching content.' }}</p>@endif
    @if ($t['kannada_missing'])<p class="note">ಕನ್ನಡ ಆವೃತ್ತಿ ಇನ್ನೂ ಸಿದ್ಧವಾಗಿಲ್ಲ: English is shown for now.</p>@endif
    @if ($t['kannada_unchecked'])<p class="note">ಕನ್ನಡ ಆವೃತ್ತಿಯನ್ನು AI ಬರೆದಿದೆ; ತಜ್ಞರು ಇನ್ನೂ ಪರಿಶೀಲಿಸಿಲ್ಲ. (Kannada drafted with AI, not checked by an expert yet.)</p>@endif

    <h3>{{ $L['map'] }}</h3>
    @include('study._map', ['map' => $t['mind_map']])

    <h3>{{ $L['notes'] }}</h3>
    <div class="notes">{!! $t['notes_html'] !!}</div>

    @if ($t['formulas'])
        <h3>{{ $L['formulas'] }}</h3>
        <div class="formulas">@foreach ($t['formulas'] as $f)<div class="formula">{{ $f }}</div>@endforeach</div>
    @endif

    @if ($t['examples'])
        <h3>{{ $L['examples'] }}</h3>
        @foreach ($t['examples'] as $e)
            <div class="box">
                <p><strong>{{ $e['stem'] }}</strong></p>
                <ol>@foreach ($e['steps'] as $s)<li>{{ $s }}</li>@endforeach</ol>
                @if ($e['answer'])<p class="muted">{{ $L['answer'] }}: {{ $e['answer'] }}</p>@endif
            </div>
        @endforeach
    @endif

    @if ($t['examiner'])
        <h3>{{ $L['examiner'] }}</h3>
        <div class="cols">
            @foreach (['what_gets_asked' => $L['asked'], 'time_savers' => $L['savers']] as $k => $label)
                @if (! empty($t['examiner'][$k]))
                    <div><div class="label">{{ $label }}</div><ul>@foreach ($t['examiner'][$k] as $x)<li>{{ $x }}</li>@endforeach</ul></div>
                @endif
            @endforeach
        </div>
    @endif

    @if ($t['traps'])
        <h3>{{ $L['traps'] }}</h3>
        @foreach ($t['traps'] as $x)
            <div class="box trap">
                @if (is_array($x))
                    <strong>{{ $x['trap'] ?? '' }}</strong>
                    @if (! empty($x['why_students_fall']))<div class="muted">{{ $L['why'] }}: {{ $x['why_students_fall'] }}</div>@endif
                    @if (! empty($x['how_to_avoid']))<div>{{ $L['avoid'] }}: {{ $x['how_to_avoid'] }}</div>@endif
                @else
                    {{ $x }}
                @endif
            </div>
        @endforeach
    @endif

    @if ($t['tips'])
        <h3>{{ $L['tips'] }}</h3>
        <ul>@foreach ($t['tips'] as $x)<li>{{ $x }}</li>@endforeach</ul>
    @endif
</section>
