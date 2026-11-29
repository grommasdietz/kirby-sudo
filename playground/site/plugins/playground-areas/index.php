<?php

declare(strict_types=1);

use GrommasDietz\Sudo\Sudo;
use Kirby\Cms\App;

/**
 * Panel areas for every way a plugin works with Kirby Sudo. The playground,
 * the PHP integration tests and the browser tests share them.
 *
 * | Area       | Declared by the plugin              | Set by the site    |
 * | ---------- | ----------------------------------- | ------------------ |
 * | `reports`  | `['mode' => 'values', 'strict' => true]` |               |
 * | `payroll`  | `'values'`                          |                    |
 * | `archive`  | `true`                              |                    |
 * | `contacts` | nothing, like a plugin without support | listed in `areas` and `api` |
 * | `journal`  | `'values'`                          | `false`            |
 *
 * Each area has a view, a dialog, a drawer, a dropdown and an API route
 * that return its secret, so that every route type can be tried while
 * locked. `archive` and `contacts` also have a search.
 */
$areas = [
    'reports' => [
        'label' => 'Reports',
        'icon' => 'chart',
        'sudo' => ['mode' => 'values', 'strict' => true],
        'about' => 'Values mode, strict. The layout stays open, and the values need their own unlock on every visit, also in sudo mode.',
        'secret' => 'reports-secret-0815',
        'tabs' => ['revenue' => 'Revenue', 'costs' => 'Costs'],
        'labels' => ['revenue' => ['Revenue by month', 'Open invoices'], 'costs' => ['Costs by month']],
    ],
    'payroll' => [
        'label' => 'Payroll',
        'icon' => 'users',
        'sudo' => 'values',
        'about' => 'Values mode, the default of the business plugins. The layout stays open, and sudo mode shows the values.',
        'secret' => 'payroll-secret-4711',
        'tabs' => ['salaries' => 'Salaries', 'bank' => 'Bank details'],
        'labels' => ['salaries' => ['Gross salaries', 'Employees'], 'bank' => ['Accounts']],
    ],
    'archive' => [
        'label' => 'Archive',
        'icon' => 'archive',
        'sudo' => true,
        'about' => 'Area mode, declared by the plugin. Kirby Sudo locks every route of the area, and the view never runs while locked.',
        'secret' => 'archive-secret-1312',
        'search' => true,
    ],
    'contacts' => [
        'label' => 'Contacts',
        'icon' => 'phone',
        'sudo' => null,
        'about' => 'A plugin without built-in support. The site lists the area in its areas option and the API route in its api option.',
        'secret' => 'contacts-secret-2342',
        'search' => true,
    ],
    'journal' => [
        'label' => 'Journal',
        'icon' => 'book',
        'sudo' => 'values',
        'about' => 'Values mode, declared by the plugin and turned off by the site. The values show without sudo mode.',
        'secret' => 'journal-secret-0007',
    ],
];

/**
 * Whether the plugin may show the values of an area. Like a real plugin,
 * it checks for Kirby Sudo first and passes without it.
 */
$active = fn (string $area): bool => class_exists(Sudo::class) === false || Sudo::active($area);

$definition = function (string $id, array $area) use ($active): array {
    $tabs = $area['tabs'] ?? [];
    $secret = $area['secret'];
    $mode = $area['sudo'] === 'values' || is_array($area['sudo']) ? 'values' : 'area';

    $view = function (?string $tab = null) use ($id, $area, $tabs, $secret, $mode, $active): array {
        $tab ??= array_key_first($tabs);

        // Safe to show while locked: no values, counts or names.
        $layout = [
            'area' => $id,
            'about' => $area['about'],
            'columns' => ['month' => ['label' => 'Month'], 'total' => ['label' => 'Total', 'align' => 'right']],
            'labels' => $area['labels'][$tab] ?? ['Entries'],
            'tab' => $tab,
            'tabs' => array_map(
                fn (string $name, string $label): array => [
                    'name' => $name,
                    'label' => $label,
                    'link' => $name === array_key_first($tabs) ? $id : $id . '/' . $name,
                ],
                array_keys($tabs),
                array_values($tabs),
            ),
        ];

        $values = [
            'secret' => $secret,
            'stats' => array_map(fn (string $label): array => ['label' => $label, 'value' => $secret], $layout['labels']),
            'rows' => [['month' => 'January', 'total' => $secret]],
        ];

        if ($mode === 'values' && $active($id) === false) {
            return [
                'component' => 'k-playground-area-view',
                'title' => $area['label'],
                'props' => [...$layout, 'sudoLocked' => true],
            ];
        }

        return [
            'component' => 'k-playground-area-view',
            'title' => $area['label'],
            'props' => $mode === 'values' ? [...$layout, 'sudoLayout' => $layout, ...$values] : [...$layout, ...$values],
        ];
    };

    $views = [['pattern' => $id, 'action' => fn () => $view()]];

    foreach (array_slice(array_keys($tabs), 1) as $tab) {
        $views[] = ['pattern' => $id . '/' . $tab, 'action' => fn () => $view($tab)];
    }

    $definition = [
        'label' => $area['label'],
        'icon' => $area['icon'],
        'menu' => true,
        'link' => $id,
        'views' => $views,
        'dialogs' => [
            $id . '/details' => [
                'load' => fn () => [
                    'component' => 'k-text-dialog',
                    'props' => ['text' => 'Dialog secret: ' . $secret, 'cancelButton' => false],
                ],
                'submit' => fn () => true,
            ],
        ],
        'drawers' => [
            $id . '/details' => [
                'load' => fn () => [
                    'component' => 'k-text-drawer',
                    'props' => ['icon' => $area['icon'], 'title' => $area['label'], 'text' => 'Drawer secret: ' . $secret],
                ],
            ],
        ],
        'dropdowns' => [
            $id => [
                'pattern' => $id,
                'options' => fn () => [['icon' => 'info', 'text' => 'Dropdown secret: ' . $secret]],
            ],
        ],
    ];

    if ($area['sudo'] !== null) {
        $definition['sudo'] = $area['sudo'];
    }

    if (($area['search'] ?? false) === true) {
        $definition['searches'] = [
            $id => [
                'label' => $area['label'],
                'icon' => $area['icon'],
                'query' => fn (string $query) => [
                    'results' => [['text' => 'Search secret: ' . $secret, 'info' => $query, 'link' => $id, 'image' => ['icon' => $area['icon']]]],
                    'pagination' => ['page' => 1, 'limit' => 10, 'total' => 1],
                ],
            ],
        ];
    }

    return $definition;
};

$api = function (string $id, array $area) use ($active): array {
    return match ($id) {
        // `ensure()` runs before the route's own `try`, so its 423 is not turned into a 500.
        'reports', 'archive', 'journal' => [
            'pattern' => 'playground/' . $id,
            'action' => function () use ($id, $area): array {
                if (class_exists(Sudo::class)) {
                    Sudo::ensure($id);
                }

                try {
                    return ['secret' => $area['secret']];
                } catch (Throwable $exception) {
                    return ['status' => 'error', 'message' => $exception->getMessage(), 'code' => 500];
                }
            },
        ],
        // `active()` leaves the values out instead of refusing the request.
        'payroll' => [
            'pattern' => 'playground/' . $id,
            'action' => fn (): array => ['secret' => $active($id) ? $area['secret'] : null],
        ],
        // A plugin without support does not check. The site's `api` option guards the route.
        default => [
            'pattern' => 'playground/' . $id,
            'action' => fn (): array => ['secret' => $area['secret']],
        ],
    };
};

$definitions = [];
$routes = [];

foreach ($areas as $id => $area) {
    $definitions[$id] = fn () => $definition($id, $area);
    $routes[] = $api($id, $area);
}

App::plugin('playground/areas', [
    'areas' => $definitions,
    'api' => ['routes' => $routes],
]);
