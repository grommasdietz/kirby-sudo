<?php

declare(strict_types = 1);

use GrommasDietz\Sudo\Guard\ApiGuard;
use GrommasDietz\Sudo\Guard\ContentGuard;
use GrommasDietz\Sudo\Guard\PanelGuard;
use GrommasDietz\Sudo\Sudo;
use GrommasDietz\Sudo\ViewButton;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\ModelWithContent;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Cms\User;
use Kirby\Http\Route;
use Kirby\Session\Session;

// A Composer installation, also a local path install or the playground, already autoloads the plugin and
// its dependencies. Only a manual installation loads the plugin's own vendor folder, so the development
// packages of a checkout never replace the site's.
if (!class_exists(\GrommasDietz\Sudo\Sudo::class)) {
    $autoload = __DIR__ . '/vendor/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    } else {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'GrommasDietz\\Sudo\\';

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

App::plugin('grommasdietz/sudo', [
    'options' => [
        // Verification methods in order of preference: Kirby challenge
        // types such as `webauthn`, `totp` or `email`, and `password`.
        'methods' => Sudo::DEFAULT_METHODS,
        // Seconds without activity until protected content locks again.
        'timeout' => Sudo::DEFAULT_TIMEOUT,
        // Seconds after unlocking until protected content locks again, whatever the activity. False for no limit.
        'duration' => false,
        // Panel areas that need sudo mode, in their own default mode or as set here:
        // ['users', 'system'], ['banking' => 'area'], ['banking' => ['strict' => true]] or ['banking' => false].
        'areas' => [],
        // API paths that need sudo mode, relative to the API slug: ['query', 'users/*'].
        'api' => [],
        // Managing passkeys, authenticator apps, email and password needs sudo mode.
        'credentials' => true,
        // Add the lock button above Log out in the Panel menu.
        'menu' => true,
    ],
    'api' => [
        'authentication' => ApiGuard::authentication(),
        'routes' => require __DIR__ . '/config/api.php',
    ],
    'areas' => [
        'sudo' => fn () => [
            'label' => 'grommasdietz.sudo',
            'icon' => 'lock',
            'menu' => false,
            // `- sudo` in a blueprint's `buttons` adds an unlock button to
            // the view. It only shows while a field of the view is locked.
            'buttons' => [
                'sudo' => fn (ModelWithContent|null $model = null) => ViewButton::for($model),
            ],
            // Opens the unlock dialog from any button with `dialog: 'sudo'`.
            // `sudo?path=…` verifies for another Panel path than the view.
            'dialogs' => [
                'sudo' => [
                    'load' => fn () => [
                        'component' => 'k-sudo-dialog',
                        'props' => array_filter([
                            'path' => is_string($path = App::instance()->request()->get('path')) ? $path : null,
                        ]),
                    ],
                    'submit' => fn () => true,
                ],
            ],
        ],
    ],
    'hooks' => [
        'panel.route:before' => function (Route $route, string|null $path = null, string $method = 'GET'): Route {
            return PanelGuard::route($route, $path, $method);
        },
        'page.update:before' => function (Page $page, array $strings, string|null $languageCode = null): void {
            ContentGuard::update($page, $strings, $languageCode);
        },
        'site.update:before' => function (Site $site, array $strings, string|null $languageCode = null): void {
            ContentGuard::update($site, $strings, $languageCode);
        },
        'user.update:before' => function (User $user, array $strings, string|null $languageCode = null): void {
            ContentGuard::update($user, $strings, $languageCode);
        },
        'file.update:before' => function (File $file, array $strings, string|null $languageCode = null): void {
            ContentGuard::update($file, $strings, $languageCode);
        },
        // Clear the grant before Kirby decides whether the session is empty.
        'user.logout:before' => function (User $user, Session|null $session = null): void {
            Sudo::for($user)->lock('logout');
            $session?->remove(Sudo::GRANT);
            $session?->remove(Sudo::PENDING);
        },
    ],
    'translations' => [
        'en' => require __DIR__ . '/translations/en.php',
        'de' => require __DIR__ . '/translations/de.php',
        'fr' => require __DIR__ . '/translations/fr.php',
    ],
]);
