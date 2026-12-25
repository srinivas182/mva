{{-- Sprint 19A: branded topic notes PDF (Sora headings, Manrope text, MVA colours). --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} · Mayura Virtual Academy</title>
    <style>
        @font-face { font-family: 'Sora'; font-weight: bold; src: url('{{ resource_path('fonts/Sora-Bold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Manrope'; font-weight: normal; src: url('{{ resource_path('fonts/Manrope-Medium.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Manrope'; font-weight: bold; src: url('{{ resource_path('fonts/Manrope-Bold.ttf') }}') format('truetype'); }
        @page { margin: 30px 38px 54px; }
        body { font-family: 'Manrope', DejaVu Sans, sans-serif; font-size: 11pt; line-height: 1.5; color: #071A24; }
        h1, h2, h3 { font-family: 'Sora', DejaVu Sans, sans-serif; font-weight: bold; color: #071A24; line-height: 1.25; }
        .band { background: #071A24; color: #fff; padding: 14px 18px; border-radius: 10px; }
        .band td { vertical-align: middle; }
        .brand { font-family: 'Manrope', DejaVu Sans, sans-serif; font-weight: bold; font-size: 10pt; color: #fff; }
        .crumb { color: #8FD3D4; font-size: 9pt; }
        .band h1 { color: #fff; font-size: 19pt; margin: 4px 0 0; }
        .demo { background: #FFF2D6; color: #6B4A00; padding: 6px 10px; border-radius: 6px; font-size: 9pt; margin-top: 10px; }
        h2 { font-size: 14pt; margin: 18px 0 6px; padding-bottom: 4px; border-bottom: 2px solid #0E6B73; }
        h3 { font-size: 12pt; margin: 14px 0 4px; }
        p, li { margin: 0 0 6px; }
        code { font-family: DejaVu Sans Mono, monospace; font-size: 10pt; background: #EEF3F4; padding: 0 3px; }
        .box { border: 1px solid #D3DFE2; border-left: 4px solid #16A3A5; border-radius: 6px; padding: 8px 12px; margin: 6px 0; }
        .trap { border-left-color: #E8A31A; }
        .label { font-weight: bold; color: #0E6B73; }
        .foot { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8pt; color: #52707A; border-top: 1px solid #D3DFE2; padding-top: 4px; }
        .foot td { vertical-align: top; }
    </style>
</head>
<body>
    <div class="foot">
        <table width="100%"><tr>
            <td>Made with AI and checked automatically. It can still make mistakes: in the app, tap "Report a problem" on this topic.</td>
            <td style="text-align:right; white-space:nowrap">{{ $watermark }}</td>
        </tr></table>
    </div>

    <table class="band" width="100%"><tr>
        <td width="52"><img src="{{ public_path('site/logo-mark.png') }}" width="44" alt=""></td>
        <td>
            <div class="brand">Mayura Virtual Academy</div>
            <div class="crumb">{{ $subject }} · {{ $chapter }}</div>
            <h1>{{ $title }}</h1>
        </td>
    </tr></table>
    @if ($sample)
        <div class="demo">Demo notes: for testing the app, not yet real teaching content.</div>
    @endif

    {!! $html !!}

    @if ($formulas)
        <h2>Key formulas</h2>
        @foreach ($formulas as $f)
            <div class="box">{{ is_array($f) ? ($f['formula'] ?? json_encode($f)) : $f }}</div>
        @endforeach
    @endif

    @if ($traps)
        <h2>Common mistakes</h2>
        @foreach ($traps as $t)
            <div class="box trap">
                <div><span class="label">Trap:</span> {{ $t['trap'] ?? '' }}</div>
                @if (! empty($t['why_students_fall']))<div><span class="label">Why it happens:</span> {{ $t['why_students_fall'] }}</div>@endif
                @if (! empty($t['how_to_avoid']))<div><span class="label">How to avoid it:</span> {{ $t['how_to_avoid'] }}</div>@endif
            </div>
        @endforeach
    @endif
</body>
</html>
