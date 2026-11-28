<?php

declare(strict_types=1);

use GrommasDietz\Sudo\Sudo;
use Kirby\Cms\App;

// A plugin area in strict `values` mode, like the business plugins use it:
// a locked view shows its outline, and the values need a strict unlock.
$view = static function (string $tab): array {
    $tabs = [
        ['name' => 'revenue', 'label' => 'Revenue', 'link' => '/reports'],
        ['name' => 'costs', 'label' => 'Costs', 'link' => '/reports/costs'],
    ];

    if (Sudo::active('reports') === false) {
        return Sudo::outline('Reports', $tabs, $tab, $tab === 'costs' ? ['Costs by month'] : ['Revenue by month', 'Open invoices']);
    }

    return [
        'component' => 'k-playground-reports-view',
        'title' => 'Reports',
        'props' => ['tab' => $tab, 'tabs' => $tabs, 'secret' => 'reports-secret-0815'],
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
