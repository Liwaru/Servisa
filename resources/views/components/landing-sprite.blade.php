@props(['sheet', 'index' => 0])
@php
    // Viewports isolate the supplied PNG sprites without editing the original artwork.
    $sheets = [
        'service' => ['file' => 'service-assets.png', 'width' => 1448, 'height' => 1086, 'boxes' => [
            '45 125 290 440', '365 145 260 420', '625 160 425 400', '1050 175 385 390',
            '65 650 440 370', '545 590 390 465', '1010 600 355 440',
        ]],
        'benefit' => ['file' => 'benefit-icons.png', 'width' => 2172, 'height' => 724, 'boxes' => [
            '110 105 620 520', '870 90 455 525', '1490 100 525 515',
        ]],
        'steps' => ['file' => 'steps-icons.png', 'width' => 2172, 'height' => 724, 'boxes' => [
            '35 100 500 510', '580 100 500 510', '1115 100 500 510', '1650 100 500 510',
        ]],
        'stats' => ['file' => 'stats-icons.png', 'width' => 2172, 'height' => 724, 'boxes' => [
            '125 180 350 380', '590 180 450 380', '1150 180 430 380', '1660 180 400 390',
        ]],
    ];
    $sprite = $sheets[$sheet];
@endphp
<svg {{ $attributes->class(['landing-sprite', 'sprite-'.$sheet]) }} viewBox="{{ $sprite['boxes'][$index] }}" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid meet">
    <image href="{{ asset('images/'.$sprite['file']) }}" width="{{ $sprite['width'] }}" height="{{ $sprite['height'] }}" />
</svg>
