<section class="gen gen-cta"><div class="wrap">
 <div><h2>{{ $b['title'] }}</h2>@if ($b['lead'] !== '')<p>{{ $b['lead'] }}</p>@endif</div>
 @if ($b['button'] !== '')<a class="btn gold" href="{{ $b['url'] ?: $appUrl }}">{{ $b['button'] }}</a>@endif
</div></section>
