@props(['sheet', 'index' => 0])
@php
    // Viewports isolate the supplied PNG sprites without editing the original artwork.
    $sheets = [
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
    [$x, $y, $width, $height] = explode(' ', $sprite['boxes'][$index]);
    $clipId = 'sprite-'.str_replace('-', '', (string) \Illuminate\Support\Str::uuid());
@endphp
<svg {{ $attributes->class(['landing-sprite', 'sprite-'.$sheet]) }} viewBox="{{ $sprite['boxes'][$index] }}" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid meet">
    <defs>
        <clipPath id="{{ $clipId }}" clipPathUnits="userSpaceOnUse">
            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $width }}" height="{{ $height }}" />
        </clipPath>
    </defs>
    <image href="{{ asset('images/'.$sprite['file']) }}" width="{{ $sprite['width'] }}" height="{{ $sprite['height'] }}" clip-path="url(#{{ $clipId }})" />
</svg>
