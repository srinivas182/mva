<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Pilot report · {{ $r['pilot']['name'] }}</title>
<style>
    @page { margin: 22mm 18mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; color: #0a2e3f; line-height: 1.45; }
    h1 { font-size: 18pt; margin: 0 0 4px; } h2 { font-size: 12.5pt; margin: 18px 0 6px; color: #0e6b73; }
    .muted { color: #52707a; font-size: 9.5pt; }
    .demo { display: inline-block; background: #fff6e0; border: 1px solid #f1d59a; color: #6b4a00; padding: 2px 8px; border-radius: 6px; font-size: 9pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    th, td { text-align: left; padding: 5px 6px; border-bottom: 1px solid #d3dfe2; vertical-align: top; }
    th { font-size: 9pt; color: #52707a; font-weight: normal; }
    .met { color: #0f5132; font-weight: bold; } .not { color: #b42318; font-weight: bold; } .na { color: #52707a; }
</style>
</head>
<body>
@php($p = $r['pilot'])
@php($fmt = fn ($v, $u = '') => $v === null ? '–' : $v.$u)
<h1>{{ $p['name'] }}</h1>
<div class="muted">Mayura Virtual Academy · {{ $p['exam'] }} · {{ $p['starts_on'] }} to {{ $p['until'] }} · criteria locked {{ $p['locked_at'] ?? '–' }}</div>
@if ($p['demo'])<p class="demo">Demo pilot: sample data for rehearsal, not real students.</p>@endif
<p class="muted">No student is named in this report.</p>

<h2>Did students learn?</h2>
<table>
    <tr><th>Group</th><th>Students</th><th>Took both</th><th>Starting check</th><th>{{ $p['weeks'] }}-week check</th><th>Median gain</th></tr>
    @foreach (['pilot' => 'Pilot (used MVA)', 'comparison' => 'Comparison'] as $g => $label)
        @php($x = $r['learning'][$g])
        <tr><td>{{ $label }}</td><td>{{ $x['students'] }}</td><td>{{ $x['both'] }}</td><td>{{ $fmt($x['baseline_median'], '%') }}</td><td>{{ $fmt($x['endline_median'], '%') }}</td><td><b>{{ $fmt($x['median_gain'], ' points') }}</b></td></tr>
    @endforeach
</table>
@if ($r['learning']['difference'] !== null)
    <p>Pilot students gained <b>{{ $r['learning']['difference'] }} points</b> more than the comparison group (median). With groups this size this is a sign, not proof.@if ($r['contamination']) {{ $r['contamination'] }} comparison students used MVA anyway.@endif</p>
@endif

<h2>Did more time go with more learning?</h2>
@if ($r['dose']['thirds'])
<table>
    <tr><th>Third by time on MVA</th><th>Students</th><th>Hours a week</th><th>Median gain</th></tr>
    @foreach ($r['dose']['thirds'] as $t)<tr><td>{{ $t['label'] }}</td><td>{{ $t['students'] }}</td><td>{{ $t['hours_a_week'] }}</td><td>{{ $fmt($t['median_gain'], ' points') }}</td></tr>@endforeach
</table>
@else <p class="muted">{{ $r['dose']['note'] }}</p> @endif

<h2>Success criteria (locked before the start)</h2>
<table>
    <tr><th>Criterion</th><th>Target</th><th>Result</th><th></th></tr>
    @foreach ($r['criteria'] as $c)
        @php($u = $c['unit'] === '%' ? '%' : ' '.$c['unit'])
        <tr><td>{{ $c['label'] }}</td><td>{{ $c['target'] }}{{ $u }}</td><td>{{ $fmt($c['actual'], $u) }}</td>
            <td class="{{ $c['met'] === null ? 'na' : ($c['met'] ? 'met' : 'not') }}">{{ $c['met'] === null ? 'Not measured' : ($c['met'] ? 'Met' : 'Not met') }}</td></tr>
    @endforeach
</table>

<h2>Who stopped, and when</h2>
<p>{{ $r['stopped']['count'] }} of {{ $r['stopped']['of'] }} pilot students had no study in the last two weeks.
@foreach ($r['stopped']['by_week'] as $w => $n) {{ $w }}: {{ $n }}.@endforeach</p>

<h2>What people said</h2>
<table>
    <tr><th>Who</th><th>Question</th><th>Average (1–5)</th></tr>
    @foreach ($r['feedback']['by_role'] as $role => $f)
        @foreach ($f['questions'] as $q)<tr><td>{{ ucfirst($role) }}s ({{ $f['answers'] }})</td><td>{{ $q['text'] }}</td><td>{{ $fmt($q['average']) }}</td></tr>@endforeach
    @endforeach
</table>
@foreach ($r['feedback']['comments'] as $c)<p class="muted">{{ ucfirst($c['role']) }}: “{{ $c['text'] }}”</p>@endforeach

<h2>Gate 3 checklist{{ $gate['rehearsal'] ? ' (rehearsal)' : '' }}</h2>
<table>
    @foreach ($gate['items'] as $i)
        <tr><td>{{ $i['title'] }}<br><span class="muted">{{ $i['why'] }}</span></td>
            <td class="{{ $i['ok'] === null ? 'na' : ($i['ok'] ? 'met' : 'not') }}">{{ $i['ok'] === null ? 'Not measured' : ($i['ok'] ? 'Yes' : 'No') }}</td></tr>
    @endforeach
</table>
</body>
</html>
