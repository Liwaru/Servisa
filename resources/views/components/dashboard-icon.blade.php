@props(['name'])
@php
    // Only repository-owned SVGs; never accept arbitrary paths or uploaded markup.
    $safeName = preg_match('/^[a-z0-9-]+$/', $name) ? $name : 'circle-dot';
    $path = resource_path('icons/lucide/'.$safeName.'.svg');
    $svg = file_get_contents(is_file($path) ? $path : resource_path('icons/lucide/circle-dot.svg'));
@endphp
<span {{ $attributes->class(['d-icon']) }} aria-hidden="true">{!! $svg !!}</span>
