{{--
    OG card for one saved Duck Designer duck (OgImageService::urlForDuck).

    Same background and fonts as og/update. The duck is its 32 x 20
    pixel grid from App\Services\Ducks\DuckPixels, drawn as one rect per run
    of one colour at SCALE px per duck pixel, on a pond panel like the
    designer's own preview. crispEdges keeps the pixels square when resvg
    rasterises.
--}}
@php
    $scale = 15;
    $duckLeft = (1200 - 32 * $scale) / 2;
    $duckTop = 95;
@endphp
<svg width="1200" height="630" viewBox="0 0 1200 630" version="1.1" xmlns="http://www.w3.org/2000/svg" xml:space="preserve">
    <rect x="0" y="0" width="1200" height="630" style="fill:rgb(33,19,54);"/>

    {{-- The pond: the designer preview's water, with its waterline. --}}
    <rect x="240" y="40" width="720" height="380" rx="12" style="fill:rgb(11,26,46);"/>
    <rect x="240" y="404" width="720" height="16" style="fill:rgb(8,72,110);"/>

    <g shape-rendering="crispEdges" transform="translate({{ $duckLeft }},{{ $duckTop }}) scale({{ $scale }})">
        @foreach ($runs as $run)
            <rect x="{{ $run['x'] }}" y="{{ $run['y'] }}" width="{{ $run['w'] }}" height="1" fill="{{ $run['c'] }}"/>
        @endforeach
    </g>

    <text x="600" y="505" text-anchor="middle" style="font-family:'Albert Sans';font-weight:700;font-size:40px;fill:white;">Designed in the Overlabels Duck Designer</text>
    <text x="600" y="560" text-anchor="middle" style="font-family:'Albert Sans';font-size:26px;fill:rgb(0,166,244);">Design your own: overlabels.com/ducks</text>
</svg>
