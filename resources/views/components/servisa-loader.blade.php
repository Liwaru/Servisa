@props([
    'text' => 'Memuat data...',
    'overlay' => false,
    'preload' => false,
])

@once
    <link rel="stylesheet" href="{{ asset('css/servisa-global.css') }}?v={{ filemtime(public_path('css/servisa-global.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/servisa-loader.css') }}?v={{ filemtime(public_path('css/servisa-loader.css')) }}">
    <script async src="{{ asset('vendor/lottie.min.js') }}?v=5.12.2" onload="window.dispatchEvent(new Event('servisa:lottie-ready'))"></script>
    <script defer src="{{ asset('js/servisa-loader.js') }}?v={{ filemtime(public_path('js/servisa-loader.js')) }}"></script>
@endonce

@if ($overlay)
    <div
        id="servisa-loader-overlay"
        class="servisa-loader-overlay{{ $preload ? ' servisa-preloader' : '' }}"
        @if ($preload) data-servisa-preload @endif
        data-servisa-loader-overlay
        data-animation-path="{{ asset('images/Wrench.json') }}"
        aria-hidden="true"
        hidden
    >
        <div class="servisa-loader-content" role="status" aria-live="polite" aria-atomic="true">
            <div class="servisa-loader-animation" data-servisa-lottie aria-hidden="true"></div>
            <p class="servisa-loader-text" data-servisa-loader-text>{{ $text }}</p>
        </div>
    </div>
    @if ($preload)
        {{-- Critical styles and activation run before the page content. No JS = hidden. --}}
        <style>
            .servisa-preloader:not([hidden]) { position:fixed; inset:0; z-index:99999; display:flex; align-items:center; justify-content:center; background:rgba(245,249,255,.45); backdrop-filter:blur(5px) saturate(.9); -webkit-backdrop-filter:blur(5px) saturate(.9); pointer-events:auto; }
            body.page-loading { overflow:hidden; }
            body.page-loading > :not(#servisa-loader-overlay):not(script):not(style):not(link) { pointer-events:none; }
        </style>
        <script>
            (() => {
                const overlay = document.getElementById('servisa-loader-overlay');
                document.body.classList.add('page-loading');
                // Prevent keyboard activation behind the pointer-blocking overlay too.
                const blockKeys = (event) => {
                    if (document.body.classList.contains('page-loading') && ['Tab', 'Enter', ' ', 'ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End'].includes(event.key)) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                    }
                };
                document.addEventListener('keydown', blockKeys, true);
                overlay.hidden = false;
                window.servisaLoaderShownAt = performance.now();
                overlay.setAttribute('aria-hidden', 'false');
                window.servisaPreloadSafety = setTimeout(() => {
                    document.body.classList.remove('page-loading');
                    document.body.classList.add('page-loaded');
                    document.body.classList.remove('servisa-loader-active');
                    overlay.hidden = true;
                    overlay.setAttribute('aria-hidden', 'true');
                    if (window.hideServisaLoader) window.hideServisaLoader(true);
                }, 8000);
            })();
        </script>
    @endif
@else
    <div
        {{ $attributes->class(['servisa-loader-inline']) }}
        data-servisa-loader-inline
        data-animation-path="{{ asset('images/Wrench.json') }}"
        role="status"
        aria-live="polite"
        aria-atomic="true"
    >
        <div class="servisa-loader-animation" data-servisa-lottie aria-hidden="true"></div>
        <p class="servisa-loader-text">{{ $text }}</p>
    </div>
@endif
