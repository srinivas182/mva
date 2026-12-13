<section class="gen gen-faq"><div class="wrap narrow">
 <h2>{{ $b['title'] }}</h2>
 @foreach ($b['items'] as $it)
  <details><summary>{{ $it['q'] }}</summary><p>{!! nl2br(e($it['a'])) !!}</p></details>
 @endforeach
</div></section>
<script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($it) => ['@type' => 'Question', 'name' => $it['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $it['a']]], $b['items'])], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
