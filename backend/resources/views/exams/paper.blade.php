{{-- Sprint 14B: a printable question paper for a paper (OMR) test. Never the answers. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 30px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #071A24; }
        .top { border-bottom: 3px solid #0E6B73; padding-bottom: 8px; margin-bottom: 10px; }
        h1 { font-size: 15pt; margin: 0 0 3px; }
        .muted { color: #52707A; font-size: 8.5pt; }
        h2 { font-size: 11pt; background: #EEF3F4; padding: 5px 8px; margin: 14px 0 6px; }
        .q { page-break-inside: avoid; margin: 0 0 9px; }
        .stem { margin: 0 0 3px; }
        .opts { margin: 0 0 0 18px; }
        .opt { margin: 1px 0; }
        .num { font-weight: bold; }
        .box { border: 1px solid #52707A; display: inline-block; width: 120px; height: 16px; vertical-align: middle; }
    </style>
</head>
<body>
<div class="top">
    <h1>{{ $title }}</h1>
    <div class="muted">
        Mayura Virtual Academy · @if($minutes){{ $minutes }} minutes · @endif +{{ $marking['right'] }} if right, {{ $marking['wrong'] }} if wrong, 0 if left
        @if($name) · {{ $name }} @endif
    </div>
    <div class="muted">Mark answers on your MVA answer sheet with a dark pen. Numerical answers: write them on this paper and type them in the app after you photograph the sheet.</div>
</div>
@foreach ($sections as $s)
    <h2>{{ $s['label'] }}</h2>
    @foreach ($s['questions'] as $q)
        <div class="q">
            <p class="stem"><span class="num">{{ $q['n'] }}.</span> {{ $q['stem'] }}</p>
            @if (in_array($q['answer_type'], ['numerical', 'integer'], true))
                <div class="opts">Answer: <span class="box"></span></div>
            @else
                <div class="opts">
                    @foreach ($q['options'] as $o)
                        <div class="opt">({{ $o['label'] }}) {{ $o['text'] }}</div>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
@endforeach
</body>
</html>
