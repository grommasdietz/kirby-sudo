<?php

declare(strict_types=1);

use Kirby\Cms\App;

// A Composer installation, also a local path install or the playground, already autoloads the plugin and
// its dependencies. Only a manual installation loads the plugin's own vendor folder, so the development
// packages of a checkout never replace the site's.
if (!class_exists(\GrommasDietz\KirbyPlugin\Fields\DemoField::class)) {
    $autoload = __DIR__ . '/vendor/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    } else {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'GrommasDietz\\KirbyPlugin\\';

            if (!str_starts_with($class, $prefix)) {
                return;
            }

            $relative = substr($class, strlen($prefix));
            $file = __DIR__ . '/lib/' . str_replace('\\', '/', $relative) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}

App::plugin('grommasdietz/plugin', [
    'fields' => [
        'demo' => GrommasDietz\KirbyPlugin\Fields\DemoField::class,
    ],
]);
