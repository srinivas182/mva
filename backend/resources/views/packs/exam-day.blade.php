{{-- Sprint 20B: the exam-day sheet to print: the day plan, the student's first-10-minutes plan and the kit list. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Exam-day plan · Mayura Virtual Academy</title>
    <style>
        @font-face { font-family: 'Sora'; font-weight: bold; src: url('{{ resource_path('fonts/Sora-Bold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Manrope'; font-weight: normal; src: url('{{ resource_path('fonts/Manrope-Medium.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Manrope'; font-weight: bold; src: url('{{ resource_path('fonts/Manrope-Bold.ttf') }}') format('truetype'); }
        @page { margin: 26px 30px 46px; }
        body { font-family: 'Manrope', DejaVu Sans, sans-serif; font-size: 10pt; line-height: 1.45; color: #071A24; }
        .band { background: #071A24; color: #fff; padding: 12px 14px; border-radius: 8px; }
        .band td { vertical-align: middle; }
        .brand { font-weight: bold; font-size: 9pt; }
        .crumb { color: #8FD3D4; font-size: 8.5pt; }
        h1 { font-family: 'Sora', DejaVu Sans, sans-serif; font-weight: bold; font-size: 17pt; margin: 2px 0 0; color: #fff; }
        h2 { font-family: 'Sora', DejaVu Sans, sans-serif; font-weight: bold; font-size: 12pt; margin: 14px 0 6px; color: #0E6B73; }
        .box { border: 1px solid #D3DFE2; border-left: 4px solid #0E6B73; border-radius: 6px; padding: 8px 10px; }
        .gold { border-left-color: #F2B33D; }
        table.steps td { padding: 3px 6px; vertical-align: top; }
        td.t { font-weight: bold; white-space: nowrap; color: #0E6B73; width: 70px; }
        ul { margin: 2px 0 6px 16px; padding: 0; }
        li { margin: 2px 0; }
        .tick { display: inline-block; width: 9px; height: 9px; border: 1px solid #52707A; margin-right: 6px; }
        .foot { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 7.5pt; color: #52707A; border-top: 1px solid #D3DFE2; padding-top: 3px; }
    </style>
</head>
<body>
    <div class="foot">Follow your admit card and NTA's instructions first: they are final. Checklist approved by MVA HQ{{ !empty($kit['approved_at']) ? ' on '.\Illuminate\Support\Carbon::parse($kit['approved_at'])->format('j M Y') : '' }}.</div>
    <table class="band" width="100%"><tr>
        <td width="48"><img src="{{ public_path('site/logo-mark.png') }}" width="38" alt=""></td>
        <td><div class="brand">Mayura Virtual Academy · Exam-day plan</div>
            <div class="crumb">{{ $name }}@if ($data['exam']) · {{ $data['exam']['name'] }}, {{ \Illuminate\Support\Carbon::parse($data['exam']['date'])->format('l j F Y') }}@endif</div>
            <h1>Your day, practised five times</h1></td>
    </tr></table>

    @if ($data['exam'])
        <h2>The day</h2>
        <div class="box"><table class="steps">
            @foreach ($data['day_plan'] as $step)
                <tr><td class="t">{{ $step['time'] }}</td><td>{{ $step['text'] }}</td></tr>
            @endforeach
        </table></div>
    @else
        <p>{{ $data['message'] }}</p>
    @endif

    <h2>My first 10 minutes</h2>
    <div class="box gold">
        <ul>
            <li>Section order: <b>{{ implode(' → ', $data['plan']['order']) }}</b></li>
            <li>Skip rule: more than <b>{{ $data['plan']['skip_minutes'] }} minutes</b> on a question? Mark it and move on.</li>
            @if ($data['plan']['easy_scan'])<li>First, a quick scan for the easy marks, then work through in order.</li>@endif
            <li>Before the paper: two minutes of box breathing (in 4, hold 4, out 4, hold 4).</li>
        </ul>
    </div>

    @foreach ($kit['groups'] ?? [] as $group)
        <h2>{{ ['before' => 'Before the day', 'documents' => 'Documents', 'wear' => 'What to wear', 'carry' => 'What to carry', 'leave' => 'Leave at home', 'timing' => 'Timing'][$group['group']] ?? ucfirst($group['group']) }}</h2>
        @foreach ($group['items'] as $item)
            <div><span class="tick"></span>{{ $item['text'] }}</div>
        @endforeach
    @endforeach
</body>
</html>
