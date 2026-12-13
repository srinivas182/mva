<section class="gen gen-text"><div class="wrap narrow">
 @if ($b['title'] !== '')<h2>{{ $b['title'] }}</h2>@endif
 @foreach (preg_split("/\n\s*\n/", (string) $b['body']) as $para)
  @if (trim($para) !== '')<p>{!! nl2br(e(trim($para))) !!}</p>@endif
 @endforeach
</div></section>
