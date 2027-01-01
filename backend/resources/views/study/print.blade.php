{{--
    Sprint 28D: study material to read on a phone or desktop, or print / save as PDF from the browser.
    Light on ink (white page, thin teal lines), large type on phones, and the browser shapes Kannada correctly.
    $mode: topic | booklet | cheat
--}}
@php
    $L = $lang === 'kn' ? [
        'map' => 'ಮನೋನಕ್ಷೆ', 'notes' => 'ಟಿಪ್ಪಣಿಗಳು', 'formulas' => 'ಮುಖ್ಯ ಸೂತ್ರಗಳು', 'examples' => 'ಬಿಡಿಸಿದ ಉದಾಹರಣೆಗಳು', 'answer' => 'ಉತ್ತರ',
        'examiner' => 'ಪರೀಕ್ಷಕರ ದೃಷ್ಟಿ', 'asked' => 'ಏನು ಕೇಳುತ್ತಾರೆ', 'savers' => 'ಸಮಯ ಉಳಿಸುವ ಮಾರ್ಗಗಳು', 'traps' => 'ಸಾಮಾನ್ಯ ತಪ್ಪುಗಳು',
        'why' => 'ಏಕೆ', 'avoid' => 'ತಪ್ಪಿಸುವುದು ಹೇಗೆ', 'tips' => 'ಸಲಹೆಗಳು', 'cheat' => 'ಒಂದು ಪುಟದ ಸಾರಾಂಶ', 'past_total' => 'ಹಿಂದಿನ ಪತ್ರಿಕೆಗಳಲ್ಲಿ ಈ ಅಧ್ಯಾಯದ ಪ್ರಶ್ನೆಗಳು',
        'asked_short' => 'ಕೇಳಿದ್ದು', 'asked_label' => 'ಕೇಳುವುದು', 'trap' => 'ತಪ್ಪು', 'saver' => 'ವೇಗ', 'cheat_empty' => 'ಸಾರಾಂಶ ಇನ್ನೂ ಸಿದ್ಧವಾಗಿಲ್ಲ.',
        'contents' => 'ಪರಿವಿಡಿ', 'chapter_map' => 'ಅಧ್ಯಾಯದ ಮನೋನಕ್ಷೆ', 'print' => 'ಮುದ್ರಿಸಿ ಅಥವಾ PDF ಆಗಿ ಉಳಿಸಿ', 'booklet' => 'ಅಧ್ಯಾಯ ಪುಸ್ತಿಕೆ',
        'ai' => 'AI ಸಹಾಯದಿಂದ ಮಾಡಲಾಗಿದೆ ಮತ್ತು ಸ್ವಯಂ ಪರಿಶೀಲಿಸಲಾಗಿದೆ. ತಪ್ಪುಗಳಿರಬಹುದು: ಆ್ಯಪ್‌ನಲ್ಲಿ "ಸಮಸ್ಯೆ ವರದಿ ಮಾಡಿ" ಒತ್ತಿ.',
    ] : [
        'map' => 'Mind map', 'notes' => 'Notes', 'formulas' => 'Key formulas', 'examples' => 'Worked examples', 'answer' => 'Answer',
        'examiner' => "The examiner's view", 'asked' => 'What gets asked', 'savers' => 'Time savers', 'traps' => 'Common mistakes',
        'why' => 'Why students fall', 'avoid' => 'How to avoid it', 'tips' => 'Tips', 'cheat' => 'Cheat sheet', 'past_total' => 'Questions from this chapter in past papers',
        'asked_short' => 'asked', 'asked_label' => 'Asked', 'trap' => 'Trap', 'saver' => 'Faster', 'cheat_empty' => 'The cheat sheet is not ready yet.',
        'contents' => 'Contents', 'chapter_map' => 'Chapter mind map', 'print' => 'Print or save as PDF', 'booklet' => 'Chapter booklet',
        'ai' => 'Made with AI and checked automatically. It can still make mistakes: in the app, tap "Report a problem".',
    ];
    $title = $mode === 'topic' ? $topic['title'] : ($mode === 'cheat' ? $L['cheat'].': '.$cheat['chapter'] : $L['booklet'].': '.$booklet['chapter']);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang === 'kn' ? 'kn' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · Mayura Virtual Academy</title>
    <style>
        @font-face{font-family:'Sora';font-weight:700;src:url(/site/fonts/sora-latin-700-normal.woff2) format('woff2')}
        @font-face{font-family:'Manrope';font-weight:500;src:url(/site/fonts/manrope-latin-500-normal.woff2) format('woff2')}
        @font-face{font-family:'Manrope';font-weight:700;src:url(/site/fonts/manrope-latin-700-normal.woff2) format('woff2')}
        :root { --ink:#071A24; --teal:#0E6B73; --lagoon:#16A3A5; --gold:#C98A0B; --muted:#52707A; --line:#D3DFE2; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Manrope', 'Noto Sans Kannada', system-ui, sans-serif; color: var(--ink); background: #F4F8F9; font-size: 16px; line-height: 1.6; }
        main { max-width: 820px; margin: 0 auto; background: #fff; padding: 28px 28px 40px; min-height: 100vh; }
        h1, h2, h3 { font-family: 'Sora', 'Noto Sans Kannada', system-ui, sans-serif; line-height: 1.25; color: var(--ink); }
        h1 { font-size: 26px; margin: 6px 0 4px; }
        h2 { font-size: 21px; margin: 30px 0 8px; padding-bottom: 6px; border-bottom: 2px solid var(--teal); }
        h3 { font-size: 17px; margin: 22px 0 8px; color: var(--teal); }
        .top { display: flex; align-items: center; gap: 12px; border-bottom: 1px solid var(--line); padding-bottom: 14px; }
        .top img { width: 40px; height: 40px; }
        .brand { font-weight: 700; font-size: 14px; }
        .crumb { color: var(--muted); font-size: 13px; }
        .bar { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; background: #fff; padding: 10px 0; border-bottom: 1px solid var(--line); margin-bottom: 8px; }
        .bar a, .bar button { font: inherit; font-size: 14px; font-weight: 700; border-radius: 999px; padding: 8px 14px; border: 1px solid var(--line); background: #fff; color: var(--ink); text-decoration: none; cursor: pointer; }
        .bar .on { background: var(--teal); border-color: var(--teal); color: #fff; }
        .bar button { background: var(--ink); color: #fff; border-color: var(--ink); }
        .demo { background: #FFF2D6; color: #6B4A00; padding: 8px 12px; border-radius: 8px; font-size: 14px; }
        .note { background: #EEF0FF; color: #2A357F; padding: 8px 12px; border-radius: 8px; font-size: 14px; }
        .muted { color: var(--muted); }
        .label { font-weight: 700; color: var(--teal); }
        .warn { color: #A8480E; }
        .box { border: 1px solid var(--line); border-left: 4px solid var(--lagoon); border-radius: 8px; padding: 10px 14px; margin: 8px 0; }
        .trap { border-left-color: var(--gold); }
        .formulas { display: grid; gap: 8px; }
        .formula { border: 1px solid var(--line); border-radius: 8px; padding: 8px 12px; font-weight: 700; background: #F7FBFB; }
        .formula.small { padding: 4px 8px; font-size: 13px; margin: 4px 0; }
        .cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
        ul, ol { padding-left: 22px; margin: 4px 0; }
        .map { border: 1px solid var(--line); border-radius: 14px; padding: 14px; break-inside: avoid; }
        .map-center { text-align: center; font-family: 'Sora', 'Noto Sans Kannada', sans-serif; font-weight: 700; font-size: 18px; border: 2px solid var(--teal); border-radius: 999px; padding: 10px 18px; width: fit-content; max-width: 100%; margin: 0 auto 14px; }
        .map-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
        .map-branch { border: 1px solid var(--line); border-top: 4px solid var(--c); border-radius: 10px; padding: 10px 12px; font-size: 14px; break-inside: avoid; }
        .map-label { font-weight: 700; color: var(--c); margin-bottom: 4px; }
        .map-branch ul ul { font-size: 13px; color: var(--muted); }
        .contents li { margin: 2px 0; }
        .cheat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px; font-size: 14px; }
        .cheat-card { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; break-inside: avoid; }
        .cheat-topic { font-weight: 700; margin-bottom: 4px; }
        .pill { font-size: 11px; background: #EEF3F4; border-radius: 999px; padding: 1px 8px; color: var(--muted); font-weight: 700; }
        .notes h2 { font-size: 18px; border: 0; margin: 16px 0 4px; padding: 0; color: var(--ink); }
        .notes h3 { font-size: 16px; color: var(--ink); }
        footer { margin-top: 32px; padding-top: 10px; border-top: 1px solid var(--line); font-size: 12px; color: var(--muted); display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        @media (max-width: 600px) { main { padding: 16px 16px 32px; } h1 { font-size: 22px; } body { font-size: 17px; } }
        @media print {
            @page { size: A4; margin: 14mm 14mm 16mm; }
            body { background: #fff; font-size: 11pt; }
            main { max-width: none; padding: 0; min-height: 0; }
            .bar { display: none; }
            h2 { break-after: avoid; } h3 { break-after: avoid; }
            .topic { break-before: page; }
            .cheat { break-before: page; }
            .first { break-before: auto; }
            a { color: inherit; text-decoration: none; }
        }
    </style>
</head>
<body>
<main>
    <div class="bar">
        <div>
            <a href="{{ $urls['en'] }}" class="{{ $lang === 'en' ? 'on' : '' }}">English</a>
            <a href="{{ $urls['kn'] }}" class="{{ $lang === 'kn' ? 'on' : '' }}">ಕನ್ನಡ</a>
        </div>
        <button type="button" id="print">{{ $L['print'] }}</button>
    </div>
    <div class="top">
        <img src="/site/logo-mark.png" alt="">
        <div>
            <div class="brand">Mayura Virtual Academy</div>
            <div class="crumb">{{ $crumb }}</div>
        </div>
    </div>
    <h1>{{ $title }}</h1>

    @if ($mode === 'topic')
        <div class="first">@include('study._topic', ['t' => $topic])</div>
    @elseif ($mode === 'cheat')
        <div class="first">@include('study._cheat', ['cheat' => $cheat])</div>
    @else
        <h3>{{ $L['contents'] }}</h3>
        <ol class="contents">
            <li>{{ $L['chapter_map'] }}</li>
            <li>{{ $L['cheat'] }}</li>
            @foreach ($booklet['topics'] as $t)<li>{{ $t['title'] }}</li>@endforeach
        </ol>
        <h2>{{ $L['chapter_map'] }}</h2>
        @include('study._map', ['map' => $booklet['map']])
        @include('study._cheat', ['cheat' => $booklet['cheat']])
        @foreach ($booklet['topics'] as $t)
            @include('study._topic', ['t' => $t])
        @endforeach
    @endif

    <footer>
        <span>{{ $L['ai'] }}</span>
        <span>{{ $watermark }}</span>
    </footer>
</main>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    document.getElementById('print').addEventListener('click', function () { window.print(); });
</script>
</body>
</html>
