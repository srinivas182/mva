<section class="gen gen-media {{ $b['side'] === 'right' ? 'flip' : '' }}"><div class="wrap gen-two">
 <div class="gen-art">
  @if ($b['image'])<img src="{{ $b['image'] }}" alt="{{ $b['alt'] }}" loading="lazy" decoding="async">
  @elseif ($b['illustration'])<div role="img" aria-label="{{ $b['alt'] }}">{!! $b['illustration'] !!}</div>
  @endif
 </div>
 <div><h2>{{ $b['title'] }}</h2>
 @foreach (preg_split("/\n\s*\n/", (string) $b['body']) as $para)
  @if (trim($para) !== '')<p>{!! nl2br(e(trim($para))) !!}</p>@endif
 @endforeach
 </div>
</div></section>
