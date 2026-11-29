# Plugin integration

A plugin can protect its own Panel areas, routes and views. Kirby Sudo stays an optional dependency: suggest it in `composer.json` and check for it at runtime.

```json
"suggest": {
    "grommasdietz/kirby-sudo": "Asks users to confirm it is them before they open sensitive data."
}
```

## Areas

Add `'sudo'` to the area definition. Kirby ignores the key without Kirby Sudo.

| Value | Locked session |
| --- | --- |
| `true` or `'area'` | The area's Panel routes require sudo mode, including views, dialogs, drawers, dropdowns and searches |
| `'values'` | The area stays open. The plugin hides its protected values itself and refuses the routes that return them |

```php
'areas' => [
    'reports' => fn () => [
        'label' => 'Reports',
        'sudo'  => 'values',
    ],
],
```

The value is the plugin's default. Listing the area in the site's `areas` option keeps it. The site changes it with a map in the `areas` option, for example `['reports' => 'area']` to lock the whole area, `['reports' => ['strict' => true]]` to ask again on every visit, or `['reports' => false]` to turn sudo mode off for it. Pass the area ID to `Sudo::active()` and `Sudo::ensure()`, so that the plugin's own checks follow the site's choice.

In `values` mode, Kirby Sudo leaves the area's views open and still guards its dialogs, drawers, dropdowns and searches. A locked view should show its structure, such as tabs and section labels, but none of the protected values. Keep the values on the server: leave them out of the view's props and refuse the routes that return them.

Keep the area's normal component and give it only the properties it needs to show its layout while locked. Use the Panel menu as the unlock action. If the site customizes its menu, include [the sudo button](./configuration.md).

```php
use GrommasDietz\Sudo\Sudo;

'views' => [[
    'pattern' => 'reports/(:any)',
    'action'  => function (string $tab) {
        $layout = ['tab' => $tab];
        $locked = class_exists(Sudo::class) && !Sudo::active('reports');

        return [
            'component' => 'k-reports-view',
            'props' => $locked
                ? [...$layout, 'sudoLocked' => true]
                : [...$layout, 'sudoLayout' => $layout, 'rows' => loadReports($tab)],
        ];
    },
]],
```

Declare `'sudo' => 'values'` for the area. When `sudoLocked` is true, skip protected API calls and use layout-only props. The `k-sudo-locked-stats` component takes a list of labels, `k-sudo-locked-table` takes column definitions, and `k-sudo-locked-list` shows a single locked placeholder. Use the columns of the real table so headers and alignment stay in place. The placeholder row reveals no record count.

`sudoLayout` must contain only safe props such as tab names and permissions. On lock, the Panel discards the old component and its props, temporarily renders the same layout with `sudoLocked`, and reloads the view from the server. Keep drawers and API routes protected separately. For areas that only need tab and section labels, `Sudo::outline()` supplies a layout without a header action by default.

## Routes

Area protection covers Panel routes. Sites can require sudo mode for matching Kirby API paths with the `api` option, for example `'api' => ['reports/*']`. A plugin can also enforce its area's mode and strict scope in its API route.

```php
use GrommasDietz\Sudo\Sudo;

'api' => [
    'routes' => [
        [
            'pattern' => 'reports/export',
            'action'  => function () {
                if (class_exists(Sudo::class)) {
                    Sudo::ensure('reports');
                }

                return ['rows' => /* … */];
            },
        ],
    ],
],
```

`Sudo::ensure()` extends sudo mode or throws a Kirby exception with status `423`, which the API returns as JSON. Use `Sudo::active()` for a boolean instead, for example to redact values rather than refuse the request.

With an area ID, both methods follow how the site protects that area. When the area needs no sudo mode, `Sudo::active('reports')` is `true` and `Sudo::ensure('reports')` passes.

| Method | Returns |
| --- | --- |
| `Sudo::active()` | Whether the current session is in sudo mode |
| `Sudo::active('reports')` | Whether the plugin may show the area's protected values |
| `Sudo::ensure()` | Nothing, or throws `SudoRequiredException` |
| `Sudo::ensure('reports')` | The same, but passes when the area needs no sudo mode |
| `Sudo::area('reports')` | `'area'`, `'values'` or `null` |
| `Sudo::scope('reports')` | `'area:reports'` when the area is strict, otherwise `null` |
| `Sudo::outline($title, $tabs, $tab, $sections)` | A minimal locked view with tabs and section labels |
| `Sudo::current()` | Sudo mode of the session user, or `null` without one |
| `Sudo::for($user)` | Sudo mode of a user in the current session |

## Panel

Panel code reaches sudo mode as `this.$sudo` in components or as `panel.plugins.thirdParty.sudo`:

| Member | Description |
| --- | --- |
| `unlocked` | Whether the session is in sudo mode. Reactive |
| `allows(scope)` | Whether it is in sudo mode and holds a strict scope such as `area:reports`. Reactive |
| `remaining` | Seconds until it ends without activity. Reactive |
| `methods` | Methods the user can complete in this browser |
| `unlock({ path, force })` | Unlocks with the passkey prompt or the dialog, for `path` or the current view. With `force`, also in sudo mode, when a strict unlock may be missing. Resolves to `true` once unlocked |
| `lock()` | Locks right away |

Two components help with views:

```html
<k-sudo-gate>
  <sensitive-report />
</k-sudo-gate>

<k-sudo-locked text="Confirm it is you to see the balance." inline />
```

`k-sudo-gate` shows its content in sudo mode and an unlock placeholder otherwise. Its `scope` prop also asks for a strict scope. `k-sudo-locked` is the placeholder alone and emits `unlocked`. `k-sudo-section` stands in for a section of a locked view in `values` mode: its label and an unlock button. All of them only change what the Panel shows. The server must still keep the data back with `Sudo::ensure()` or `Sudo::active()`.

```html
<template v-if="locked">
  <k-sudo-section :label="$t('reports.revenue')" />
  <k-sudo-section :label="$t('reports.invoices')" />
</template>
```

## Reloading

Views, dialogs and drawers that depend on sudo mode carry the prop `sudo: true`. Kirby Sudo adds it to protected responses and to server-rendered views in `values` areas. When sudo mode changes, the Panel reloads such a view. On lock, it drops the old view and props immediately, closes protected dialogs and drawers, and requests the guarded view at the same path and query. A plugin view that redacts values with `Sudo::active()` can set the prop itself to get the same behavior.

A view in `values` mode that shows and hides its values in place, by watching `this.$sudo.unlocked`, sets `sudo: 'values'` instead. The Panel does not reload it, but still tells the user when sudo mode ended after inactivity. For a strict area, it watches `this.$sudo.allows(scope)` with the scope from `Sudo::scope()`.

A dialog or drawer open above a view with `sudo: true` also closes on lock, since it can display values from that view.

---

Next: Continue with [Security model](./security.md)
