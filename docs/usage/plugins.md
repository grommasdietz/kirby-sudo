# Plugin integration

A plugin can protect its own Panel area, API routes and views with Kirby Sudo. Kirby Sudo stays optional: suggest it in `composer.json` and check for it at runtime, so the plugin works the same without it.

```json
"suggest": {
    "grommasdietz/kirby-sudo": "Asks users to confirm it is them before they open sensitive data."
}
```

Four steps cover most plugins:

1. [Declare the area](#declare-the-area) with `'sudo'`.
2. [Keep the values on the server](#keep-the-values-on-the-server) while the area is locked.
3. [Show the layout while locked](#show-the-layout-while-locked) with Kirby's own components.
4. [Guard the API routes](#guard-the-api-routes) that return or change protected data.

Dialogs, drawers, dropdowns and searches of the area need sudo mode without further work.

## Declare the area

Add `'sudo'` to the area definition. Kirby ignores the key without Kirby Sudo.

```php
'areas' => [
    'reports' => fn () => [
        'label' => 'Reports',
        'sudo'  => 'values',
        // views, dialogs, drawers …
    ],
],
```

| Value | While locked |
| --- | --- |
| `true` or `'area'` | Kirby Sudo locks every Panel route of the area: views, dialogs, drawers, dropdowns and searches. The plugin needs no other changes |
| `'values'` | The views stay open with their tabs and labels, so users can find their way first. The plugin hides the values itself |
| `['mode' => 'values', 'strict' => true]` | The given mode, and a new unlock on every visit |

The value is the plugin's default. Sites change it with the [`areas` option](./configuration.md#areas), for example to lock the whole area or to turn sudo mode off for it. Pass the area ID to `Sudo::active()` and `Sudo::ensure()`, so that the plugin follows the site's choice.

`'area'` mode is the simplest choice and works without the next two steps. Use `'values'` when users should see the structure of a view before they unlock.

## Keep the values on the server

In `values` mode, the view's own action decides what reaches the Panel. While the area is locked, return only the props the layout needs and pass `sudoLocked`:

```php
use GrommasDietz\Sudo\Sudo;

'views' => [[
    'pattern' => 'reports/(:any)',
    'action'  => function (string $tab) {
        // Safe to show while locked: no values, counts or names.
        $layout = ['tab' => $tab];

        if (class_exists(Sudo::class) && Sudo::active('reports') === false) {
            return [
                'component' => 'k-reports-view',
                'props'     => [...$layout, 'sudoLocked' => true],
            ];
        }

        return [
            'component' => 'k-reports-view',
            'props'     => [...$layout, 'sudoLayout' => $layout, 'rows' => loadReports($tab)],
        ];
    },
]],
```

| Prop | Purpose |
| --- | --- |
| `sudoLocked` | Tells the view to render its layout without values |
| `sudoLayout` | The props that are safe while locked, such as the tab, labels and permissions. When the user locks, the Panel renders the same component with only these props and `sudoLocked` right away, until the server sends the locked view |

`Sudo::active('reports')` is `true` in sudo mode, and also when the site does not protect the area, so the plugin shows its values. Kirby Sudo marks the area's views with `sudo: true`, and the Panel reloads them when sudo mode starts or ends.

## Show the layout while locked

The view keeps its own component and replaces only the values. Kirby Sudo offers three components that stand in for Kirby's own:

```html
<k-section :label="$t('reports.revenue')">
  <k-sudo-locked-stats v-if="sudoLocked" :labels="stats.map(({ label }) => label)" />
  <k-stats v-else :reports="stats" />
</k-section>

<k-section :label="$t('reports.invoices')">
  <k-sudo-locked-table v-if="sudoLocked" :columns="columns" />
  <k-table v-else :columns="columns" :rows="rows" />
</k-section>
```

| Component | Instead of | Shows |
| --- | --- | --- |
| `k-sudo-locked-stats` | `k-stats` | The stat labels with a lock icon. Prop `labels` |
| `k-sudo-locked-table` | `k-table` | The table headers and a locked message. Prop `columns`, the same as the real table's |
| `k-sudo-locked-list` | `k-items` or any list | Kirby's empty state with a locked message |

While `sudoLocked` is true, also skip API requests that load values, and hide buttons that open protected dialogs or drawers.

The Panel menu button offers **Unlock** on a view with `sudoLocked`, also when only the strict unlock of the area is missing. A site can turn that button off with `'menu' => false`. Add the view button for that case:

```html
<k-header>
  Reports
  <template v-if="sudoLocked && !$sudo.state.menu" #buttons>
    <k-sudo-view-button />
  </template>
</k-header>
```

## Guard the API routes

Area modes protect Panel routes. A plugin's own API routes check sudo mode with `Sudo::ensure()`:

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

`Sudo::ensure()` extends sudo mode, or throws `SudoRequiredException`, which Kirby's API returns as a JSON error with status `423` and the key `error.grommasdietz.sudo.required`. Call it before a `try` block that turns exceptions into the plugin's own error responses, so the status stays `423`. Use `Sudo::active()` for a boolean instead, for example to leave values out rather than refuse the request.

Declare the action with `function` or `fn`, not as a `static` closure. Kirby binds API route actions to its API object, and a static closure cannot be bound, so the route fails before its action runs.

With an area ID, both follow how the site protects that area. When the area needs no sudo mode, `Sudo::active('reports')` is `true` and `Sudo::ensure('reports')` passes.

## PHP reference

| Method | Returns |
| --- | --- |
| `Sudo::active()` | Whether the current session is in sudo mode |
| `Sudo::active('reports')` | Whether the plugin may show the area's protected values |
| `Sudo::ensure()` | Nothing, or throws `SudoRequiredException` |
| `Sudo::ensure('reports')` | The same, but passes when the area needs no sudo mode |
| `Sudo::area('reports')` | `'area'`, `'values'` or `null` |
| `Sudo::scope('reports')` | `'area:reports'` when the area is strict, otherwise `null` |
| `Sudo::current()` | Sudo mode of the session user, or `null` without one |
| `Sudo::for($user)` | Sudo mode of a user in the current session |

## Panel reference

Panel code reaches sudo mode as `this.$sudo` in components or as `panel.plugins.thirdParty.sudo`:

| Member | Description |
| --- | --- |
| `ready` | Whether the state of the session has loaded. Reactive |
| `unlocked` | Whether the session is in sudo mode. Reactive |
| `allows(scope)` | Whether it is in sudo mode and holds a strict scope such as `area:reports`. Reactive |
| `remaining` | Seconds until it ends without activity. Reactive |
| `methods` | Methods the user can complete in this browser |
| `state.menu` | Whether the site shows the menu button. Reactive |
| `unlock({ path, force })` | Unlocks with the passkey prompt or the dialog, for `path` or the current view. With `force`, also in sudo mode, when a strict unlock may be missing. Resolves to `true` once unlocked |
| `lock()` | Locks right away |

For a protected part that is not a stat, table or list, `k-sudo-locked` is the placeholder of Kirby Sudo's own locked views, with an Unlock button. It emits `unlocked`:

```html
<k-sudo-locked v-if="sudoLocked" text="Confirm it is you to see the balance." inline />
```

All components only change what the Panel shows. The server must still keep the data back with `Sudo::active()` or `Sudo::ensure()`.

## Reloading

Views, dialogs and drawers that depend on sudo mode carry the prop `sudo: true`. Kirby Sudo adds it to protected responses and to the views of `values` areas. When sudo mode changes, the Panel reloads such a view. On lock, it drops the old view and props right away, closes protected dialogs and drawers, and requests the view again at the same path and query. A plugin view outside of a protected area that leaves values out with `Sudo::active()` can set the prop itself to get the same behavior.

Kirby keeps a view's component when only its props change. Kirby Sudo mounts the component again in both directions, so a view can set up its state once from its props, in `data()` or `mounted()`, without watching `sudoLocked`.

A dialog or drawer open above a view with `sudo: true` also closes on lock, since it can display values from that view.

---

Next: Continue with [Security model](./security.md)
