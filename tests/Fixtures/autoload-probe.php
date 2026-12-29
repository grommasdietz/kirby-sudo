<?php

declare(strict_types = 1);

// Loads the plugin the way a site that installed it with Composer does, through the playground's
// autoloader and path install, and reports whether index.php also loaded the checkout's vendor folder.
$root = dirname(__DIR__, 2);
require $root . '/playground/vendor/autoload.php';
require $root . '/index.php';
$own = realpath($root . '/vendor/autoload.php');
echo in_array($own, array_map('realpath', get_included_files()), true) ? 'loaded' : 'skipped';
