@props(['brand' => null, 'vehicleType' => null, 'size' => 40])
@php($logo = \App\Support\VehicleIcons::logo($brand))
<span {{ $attributes->class(['vehicle-symbol'])->merge(['style' => '--vehicle-icon-size: '.max(12, min(96, (int) $size)).'px', 'aria-hidden' => $attributes->has('aria-label') ? 'false' : 'true', 'role' => $attributes->has('aria-label') ? 'img' : 'presentation']) }} data-vehicle-brand="{{ \App\Support\VehicleIcons::normalize($brand) }}" data-brand-icon="{{ $logo ? 'simple-icons:'.$logo['slug'] : 'fallback' }}">
    @if($logo)
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {{ $logo['width'] }} {{ $logo['height'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" preserveAspectRatio="xMidYMid meet" aria-hidden="true">{!! $logo['body'] !!}</svg>
    @else
        <x-vehicle-icon :type="$vehicleType" :size="$size" />
    @endif
</span>
