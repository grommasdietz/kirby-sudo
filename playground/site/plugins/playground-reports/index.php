<?php

declare(strict_types=1);

use GrommasDietz\Sudo\Sudo;
use Kirby\Cms\App;

// The layout is public within the Panel. The report values need a strict unlock.
$view = static function (string $tab): array {
    $tabs = [
        ['name' => 'revenue', 'label' => 'Revenue', 'link' => '/reports'],
        ['name' => 'costs', 'label' => 'Costs', 'link' => '/reports/costs'],
    ];

    $layout = ['tab' => $tab, 'tabs' => $tabs];
    $locked = Sudo::active('reports') === false;

    return [
        'component' => 'k-playground-reports-view',
        'title' => 'Reports',
        'props' => $locked
            ? [...$layout, 'sudoLocked' => true]
            : [...$layout, 'sudoLayout' => $layout, 'secret' => 'reports-secret-0815'],
    ];
};

App::plugin('playground/reports', [
    'areas' => [
        'reports' => fn () => [
            'label' => 'Reports',
            'icon' => 'chart',
            'menu' => true,
            'link' => 'reports',
            'sudo' => ['mode' => 'values', 'strict' => true],
            'views' => [
                ['pattern' => 'reports', 'action' => fn () => $view('revenue')],
                ['pattern' => 'reports/costs', 'action' => fn () => $view('costs')],
            ],
        ],
    ],
]);
