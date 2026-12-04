# Plugin integration

A plugin can protect its own Panel area, API routes and views with Kirby Sudo. Kirby Sudo stays optional: suggest it in `composer.json` and check for it at runtime, so the plugin works the same without it.

```json
"suggest": {
    "grommasdietz/kirby-sudo": "Asks users to confirm it is them before they open sensitive data."
}
```

## Choose a mode

An area is locked in one of two modes. The mode decides what users see while locked and how much the plugin does itself:

| | `'area'` | `'values'` |
| --- | --- | --- |
| While locked | Kirby Sudo shows a locked view instead of each view of the area | The views stay open with their tabs, labels and tables, so users can find their way first |
| Dialogs, drawers, dropdowns and searches | Need sudo mode | Need sudo mode |
| The plugin | [Declares the area](#declare-the-area) and [guards its API routes](#guard-the-api-routes) | Does the same, then [keeps the values on the server](#keep-the-values-on-the-server) and [shows its layout while locked](#show-the-layout-while-locked) |

Start with `'area'`. It needs no changes to views. Use `'values'` when users should see the structure of a view before they unlock, such as the tabs and columns of an accounting area.

## Declare the area

Add `sudo` to the area definition. Kirby ignores the key without Kirby Sudo.

```php
'areas' => [
    'reports' => fn () => [
        'label' => 'Reports',
        'sudo'  => 'values',
        // views, dialogs, drawers …
    ],
],
```

`sudo` takes the mode, `'area'` or `'values'`. `true` is the same as `'area'`.

To ask again on every visit, also in sudo mode, pass the mode and `strict` in an array. `'strict'` alone locks the whole area with a strict unlock. The strict unlock ends as soon as the user leaves the area. See [strict unlocks](./configuration.md#strict-unlocks).

```php
'sudo' => ['mode' => 'values', 'strict' => true],
```

The plugin's value is a default. Sites change it with the [`areas` option](./configuration.md#overriding-a-plugin) or their [`panel.menu` option](./configuration.md#in-the-panel-menu), for example to lock the whole area, to make it strict or to turn sudo mode off for it. Pass the area ID to `Sudo::active()` and `Sudo::ensure()`, so that the plugin follows the site's choice.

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

## Values mode

In `values` mode, Kirby Sudo leaves the area's views open, and the plugin decides what they show while locked. This takes two steps: the view's action leaves the values out, and the view's component shows its layout without them.

### Keep the values on the server

The view's action decides what reaches the Panel. While the area is locked, return only the props the layout needs and pass `sudoLocked`. Once unlocked, pass the same layout props as `sudoLayout`, next to the values:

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

| Prop | Sent | Purpose |
| --- | --- | --- |
| `sudoLocked` | While locked | Tells the view to render its layout without values |
| `sudoLayout` | While unlocked | The props that are safe while locked, such as the tab, labels and permissions. When the user locks, the Panel renders the same component with only these props and `sudoLocked` right away, until the server sends the locked view |

`Sudo::active('reports')` is `true` in sudo mode, and also when the site does not protect the area, so the plugin shows its values.

### Show the layout while locked

The view keeps its own component and replaces only the values. Kirby Sudo offers three components that stand in for Kirby's own:

```html
<k-section :label="$t('reports.revenue')">
  <k-sudo-locked-stats v-if="sudoLocked" :reports="stats" size="medium" class="k-reports-stats" />
  <k-stats v-else :reports="stats" size="medium" class="k-reports-stats" />
</k-section>

<k-section :label="$t('reports.invoices')">
  <k-sudo-locked-table v-if="sudoLocked" :columns="columns" />
  <k-table v-else :columns="columns" :rows="rows" />
</k-section>
```

| Component | Instead of | Shows |
| --- | --- | --- |
| `k-sudo-locked-stats` | `k-stats` | The stat labels with a lock icon. Props `reports` and `size`, the same as the real stats', or `labels` |
| `k-sudo-locked-table` | `k-table` | The table headers and a locked message. Prop `columns`, the same as the real table's |
| `k-sudo-locked-list` | `k-items` or any list | Kirby's empty state with a locked message |

Give each stand-in the same props and class as the component it replaces, so the grid keeps its columns. `k-sudo-locked-stats` keeps one stat for each report, with its label and a lock icon. It drops values, info, themes, icons and actions, so the reports a view builds while locked may leave them empty. The columns stay as they are, and the stats are only shorter without their values.

For any other part, `k-sudo-locked` shows a locked message with an Unlock button and emits `unlocked`:

```html
<k-sudo-locked v-if="sudoLocked" text="Confirm it is you to see the balance." inline />
```

While `sudoLocked` is true, also skip API requests that load values, and hide buttons that open protected dialogs or drawers. These components only change what the Panel shows. The server must still keep the data back with `Sudo::active()` or `Sudo::ensure()`.

### The view button

Kirby Sudo adds its view button first to the header buttons of every protected view, also when the view hides its own buttons while locked. It offers **Unlock** while the view has `sudoLocked`, also when only the strict unlock of the area is missing. Once a strict area is open, it offers **Lock**, which ends only the area's unlock. Other areas hide it once open, and the menu button locks.

The view needs Kirby's `k-header` for that, and nothing else. To place the button elsewhere in the header, render it yourself. Kirby Sudo then adds none:

```html
<k-header>
  Reports
  <template #buttons>
    <k-button icon="download" text="Export" />
    <k-sudo-view-button v-if="$helper.isComponent('k-sudo-view-button')" />
  </template>
</k-header>
```

The check keeps the view working without Kirby Sudo, which registers the component.

### Reloading

Kirby Sudo marks the views of `values` areas with the prop `sudo: true`, as it does with every protected response. When sudo mode starts or ends, the Panel reloads such a view. On lock, it drops the old view and props right away, closes protected dialogs and drawers, and requests the view again at the same path and query. A dialog or drawer open above the view also closes, since it can display values from the view.

Kirby keeps a view's component when only its props change. Kirby Sudo mounts the component again in both directions, so a view can set up its state once from its props, in `data()` or `mounted()`, without watching `sudoLocked`.

A plugin view outside of a protected area that leaves values out with `Sudo::active()` can set `sudo: true` itself to get the same behavior.

## PHP reference

| Method | Returns |
| --- | --- |
| `Sudo::active()` | Whether the current session is in sudo mode |
| `Sudo::active('reports')` | Whether the plugin may show the area's protected values |
| `Sudo::ensure()` | Nothing, or throws `SudoRequiredException` |
| `Sudo::ensure('reports')` | The same, but passes when the area needs no sudo mode |
| `Sudo::area('reports')` | `'area'`, `'values'` or `null` |
| `Sudo::scope('reports')` | `'area:reports'` when the area is strict, otherwise `null` |
| `Sudo::placeholder($name, $props, $strict)` | The props of the locked field that stands in for a protected field in a plugin's own form. Leave the field's value out as well |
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
| `lock({ path })` | Ends only the strict unlock of `path`, such as the current view's `$panel.view.path`. Sudo mode goes on |

| Component | Use |
| --- | --- |
| `k-sudo-locked-stats`, `k-sudo-locked-table`, `k-sudo-locked-list` | Stand-ins for Kirby's stats, tables and lists. See [show the layout while locked](#show-the-layout-while-locked) |
| `k-sudo-locked` | A locked message with an Unlock button. Emits `unlocked` |
| `k-sudo-view-button` | The view button, which follows the current view. With `action="unlock"` or `action="lock"`, it always does the same |

---

Next: Continue with [Security model](./security.md)
