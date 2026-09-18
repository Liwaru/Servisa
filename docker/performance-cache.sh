#!/bin/sh
# Explicit, optional local benchmark mode. Not part of normal app startup.
set -eu
case "${1:-}" in
    enable)
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
        ;;
    clear)
        php artisan config:clear
        php artisan route:clear
        php artisan view:clear
        ;;
    *) echo 'Usage: sh docker/performance-cache.sh enable|clear' >&2; exit 2 ;;
esac
