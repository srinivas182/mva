{{-- Sprint 28D: a mind map as coloured branch cards around the centre idea (fits one printed page). --}}
@php($colors = ['#0E6B73', '#3B4CCA', '#C98A0B', '#D9541E', '#1A8F91', '#7A3FB0'])
<div class="map">
    <div class="map-center">{{ $map['center'] ?? '' }}</div>
    <div class="map-grid">
        @foreach (($map['branches'] ?? []) as $i => $b)
            <div class="map-branch" style="--c: {{ $colors[$i % count($colors)] }}">
                <div class="map-label">{{ $b['label'] }}</div>
                <ul>
                    @foreach (($b['children'] ?? []) as $c)
                        <li>{{ $c['label'] }}
                            @if (! empty($c['note']))<span class="muted"> — {{ $c['note'] }}</span>@endif
                            @if (! empty($c['points']))
                                <ul>@foreach ($c['points'] as $p)<li>{{ $p }}</li>@endforeach</ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</div>
