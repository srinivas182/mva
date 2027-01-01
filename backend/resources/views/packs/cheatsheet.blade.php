{{-- Sprint 19B: one-page chapter cheat sheet, compiled from the chapter's checked topic packs. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $chapter }} cheat sheet · Mayura Virtual Academy</title>
    <style>
        @font-face { font-family: 'Sora'; font-weight: bold; src: url('{{ resource_path('fonts/Sora-Bold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Manrope'; font-weight: normal; src: url('{{ resource_path('fonts/Manrope-Medium.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Manrope'; font-weight: bold; src: url('{{ resource_path('fonts/Manrope-Bold.ttf') }}') format('truetype'); }
        @page { margin: 24px 28px 46px; }
        body { font-family: 'Manrope', DejaVu Sans, sans-serif; font-size: 9pt; line-height: 1.4; color: #071A24; }
        .band { background: #071A24; color: #fff; padding: 10px 14px; border-radius: 8px; }
        .band td { vertical-align: middle; }
        .brand { font-weight: bold; font-size: 8.5pt; }
        .crumb { color: #8FD3D4; font-size: 8pt; }
        h1 { font-family: 'Sora', DejaVu Sans, sans-serif; font-weight: bold; font-size: 15pt; margin: 2px 0 0; color: #fff; }
        .grid { width: 100%; border-collapse: separate; border-spacing: 6px; margin-top: 6px; }
        .grid td { width: 50%; vertical-align: top; border: 1px solid #D3DFE2; border-top: 3px solid #0E6B73; border-radius: 6px; padding: 7px 9px; }
        h2 { font-family: 'Sora', DejaVu Sans, sans-serif; font-weight: bold; font-size: 10.5pt; margin: 0 0 4px; }
        .f { background: #EEF3F4; border-radius: 4px; padding: 2px 5px; margin: 2px 0; font-weight: bold; }
        .l { font-weight: bold; color: #0E6B73; }
        .trap .l { color: #B57800; }
        p { margin: 3px 0; }
        .foot { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 7.5pt; color: #52707A; border-top: 1px solid #D3DFE2; padding-top: 3px; }
    </style>
</head>
<body>
    <div class="foot">
        <table width="100%"><tr>
            <td>Made from MVA's checked topic packs with AI help. It can still make mistakes: in the app, tap "Report a problem".</td>
            <td style="text-align:right; white-space:nowrap">{{ $watermark }}</td>
        </tr></table>
    </div>
    <table class="band" width="100%"><tr>
        <td width="44"><img src="{{ public_path('site/logo-mark.png') }}" width="36" alt=""></td>
        <td><div class="brand">Mayura Virtual Academy · Cheat sheet</div><div class="crumb">{{ $subject }}</div><h1>{{ $chapter }}</h1></td>
    </tr></table>
    <table class="grid">
        @foreach (array_chunk($sections, 2) as $row)
            <tr>
                @foreach ($row as $s)
                    <td>
                        <h2>{{ $s['topic'] }}@isset($s['past']) <span style="font-size:8pt; color:#52707A">({{ $s['past'] }}× in past papers)</span>@endisset</h2>
                        @foreach ($s['formulas'] ?? [] as $f)
                            <div class="f">{{ is_array($f) ? json_encode($f) : $f }}</div>
                        @endforeach
                        @isset($s['asked'])<p><span class="l">Asked:</span> {{ $s['asked'] }}</p>@endisset
                        @isset($s['trap'])<p class="trap"><span class="l">Trap:</span> {{ $s['trap'] }}</p>@endisset
                        @isset($s['tip'])<p><span class="l">Tip:</span> {{ $s['tip'] }}</p>@endisset
                        @isset($s['saver'])<p><span class="l">Faster:</span> {{ $s['saver'] }}</p>@endisset
                    </td>
                @endforeach
                @if (count($row) === 1)<td style="border:none"></td>@endif
            </tr>
        @endforeach
    </table>
</body>
</html>
