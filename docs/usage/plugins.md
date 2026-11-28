# Plugin integration

A plugin can protect its own Panel areas, routes and views. Kirby Sudo stays an optional dependency: suggest it in `composer.json` and check for it at runtime.

```json
"suggest": {
    "grommasdietz/kirby-sudo": "Asks users to confirm it is them before they open sensitive data."
}
```

## Areas

Add `'sudo' => true` to the area definition. Kirby ignores the key without Kirby Sudo. With it, the area's views, dialogs, drawers, dropdowns, searches and requests need sudo mode, unless the site turns it off with `'areas' => ['reports' => false]`.

```php
'areas' => [
    'reports' => fn () => [
        'label' => 'Reports',
        'sudo'  => true,
    ],
],
```

## Routes

Area protection covers Panel routes. API routes of the plugin need their own check:

```php
use GrommasDietz\Sudo\Sudo;

'api' => [
    'routes' => [
        [
            'pattern' => 'reports/export',
            'action'  => function () {
                if (class_exists(Sudo::class)) {
                    Sudo::ensure();
                }

                return ['rows' => /* … */];
            },
        ],
    ],
],
```

`Sudo::ensure()` extends sudo mode or throws a Kirby exception with status `423`, which the API returns as JSON. Use `Sudo::active()` for a boolean instead, for example to redact values rather than refuse the request.

| Method | Returns |
| --- | --- |
| `Sudo::active()` | Whether the current session is in sudo mode |
| `Sudo::ensure()` | Nothing, or throws `SudoRequiredException` |
| `Sudo::current()` | Sudo mode of the session user, or `null` without one |
| `Sudo::for($user)` | Sudo mode of a user in the current session |

## Panel

Panel code reaches sudo mode as `this.$sudo` in components or as `panel.plugins.thirdParty.sudo`:

| Member | Description |
| --- | --- |
| `unlocked` | Whether the session is in sudo mode. Reactive |
| `remaining` | Seconds until it ends without activity. Reactive |
| `methods` | Methods the user can complete in this browser |
| `unlock()` | Unlocks with the passkey prompt or the dialog. Resolves to `true` once unlocked |
| `lock()` | Locks right away |

Two components help with views:

```html
<k-sudo-gate>
  <sensitive-report />
</k-sudo-gate>

<k-sudo-locked text="Confirm it is you to see the balance." inline />
```

`k-sudo-gate` shows its content in sudo mode and an unlock placeholder otherwise. `k-sudo-locked` is the placeholder alone and emits `unlocked`. Both only change what the Panel shows. The server must still keep the data back with `Sudo::ensure()` or `Sudo::active()`.

## Reloading

Views, dialogs and drawers that depend on sudo mode carry the prop `sudo: true`. Kirby Sudo adds it to protected responses. When sudo mode starts or ends, the Panel reloads such a view and closes such a dialog or drawer on lock. A plugin view that redacts values with `Sudo::active()` can set the prop itself to get the same behavior.

---

Next: Continue with [Security model](./security.md)
