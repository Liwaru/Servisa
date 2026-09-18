<?php
// CLI only; print performance settings, never environment secrets.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (['opcache.enable', 'opcache.enable_cli', 'opcache.validate_timestamps', 'opcache.revalidate_freq', 'opcache.memory_consumption', 'opcache.max_accelerated_files', 'realpath_cache_size', 'realpath_cache_ttl'] as $key) {
    echo $key.'='.ini_get($key).PHP_EOL;
}
echo 'xdebug='.(extension_loaded('xdebug') ? 'loaded' : 'absent').PHP_EOL;
$start = hrtime(true);
require __DIR__.'/../vendor/autoload.php';
$loader = require __DIR__.'/../vendor/autoload.php';
echo 'classmap_entries='.count($loader->getClassMap()).PHP_EOL;
echo 'autoload_ms='.round((hrtime(true)-$start)/1e6, 2).PHP_EOL;
