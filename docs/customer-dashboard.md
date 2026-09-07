# Dashboard pelanggan

- `/dashboard` and `/dashboard/pelanggan` render the customer dashboard (auth + level 1).
- Existing role-specific login redirects and authentication are unchanged.
- `layouts/customer.blade.php` shares navigation, topbar, and exactly one existing global preloader with customer pages.
- `CustomerDashboardData` contains **demo fixtures only**, labelled on every customer page. It does not read/write customer transactions. Replace it with user-scoped queries when implementing booking, vehicles, and payments.
- Authenticated identity comes from the existing user; `name` falls back to `username`, with a CSS initial avatar because the current schema has no avatar field.
- Sidebar detail destinations are intentional placeholders; they never pretend to save bookings/payments. Search filters the demo service catalogue only.

## Assets and icons

The dashboard hero uses `images/dashboard-hero-banner.png` as a cover background, centered right, with a 244px desktop height. It no longer combines the landing car and workshop assets. All hero text remains HTML. Logo: `logo-servisa.png`. Loader animation: unchanged `images/Wrench.json`, now over a translucent blurred overlay; content remains visible behind it and interaction is restored after dismissal.

Vehicle photos and brand icon package are unavailable: clean Lucide vehicle placeholders and TOYOTA/HONDA text badges are used. Do not represent a generic Mazda image as a Toyota/Honda thumbnail.

UI icons are repository-owned copies of the selected SVGs from `lucide-static` 0.468.0, in `resources/icons/lucide`, with its license. They render server-side, require no client-side library or CDN, and are included in Git. npm is not required at runtime to render them. The package and lockfile record their source version.

## Responsive and testing

Desktop: 220px fixed sidebar, 244px hero, four stats, approximately 65:35 grid. At 1050px the sidebar becomes a keyboard-accessible drawer and stats become 2x2. At 760px content stacks; the six-step timeline scrolls within its own region.

Run PHP tests with an isolated SQLite in-memory connection, never the Docker application database:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:SESSION_DRIVER='array'
$env:CACHE_STORE='array'
php vendor/phpunit/phpunit/phpunit
node tests/servisa-loader.test.mjs
```

Visual browser verification is still required at 1366px, 1600px, tablet and mobile, including the drawer, profile menu, timeline overflow, and preloader. Do not treat HTTP/unit-test success as pixel-level approval.

## Loader/navigation performance (2026-09-08)

Readiness now starts at DOMContentLoaded (after deferred page JS), not window.load. Only explicitly critical image/preload elements can extend the wait, capped at 900ms; fade is 250ms with no extra dwell. Below-fold assets and the entire font set are not awaited. The dashboard banner preload and CSS use the same URL so the browser can share its request.

Lottie Web 5.12.2 is served locally from `public/vendor/lottie.min.js`, with its license. One instance is paused on hide and resumed for internal navigation within the same document. A full Laravel page navigation still creates a new document/runtime; this is not an SPA. Normal same-origin link navigation paints the existing overlay and continues after 60ms. Modified/external/download/fragment/custom-action links retain native behavior. Native forms preserve submitter values; cancelled/invalid submits are excluded. pagehide performs only synchronous visibility/lock changes; persisted pageshow clears the loader and locks. An 8-second safety release remains.

Observed localhost timings with curl (not browser end-to-end): landing TTFB 5.417s, login 4.862s, banner total 0.029s (1,667,760 bytes). After `php artisan view:cache`, landing 5.460s and login 5.187s. Thus server-side waiting remains material and Blade cache did not measurably fix it. Do not claim a 300–1000ms total navigation time based on loader timers. Compose's composer/migrate/seed command runs at container startup, not each HTTP request. No Docker architecture or config/route cache changes were made.
