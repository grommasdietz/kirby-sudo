# Configuration

Set the options in `site/config/config.php`. Every option is optional, and these are the defaults:

```php
return [
    'grommasdietz.sudo' => [
        'methods'     => ['webauthn', 'totp', 'password'],
        'timeout'     => 300,
        'duration'    => false,
        'areas'       => [],
        'api'         => [],
        'credentials' => true,
        'menu'        => true,
    ],
];
```

## Options

| Option | Default | Description |
| --- | --- | --- |
| `methods` | `['webauthn', 'totp', 'password']` | Verification methods in order of preference. Use Kirby challenge types such as `webauthn`, `totp` or `email`, and `password`. A challenge must also be enabled in Kirby's `auth.challenges` option |
| `timeout` | `300` | Seconds without activity until sudo mode ends, between 30 and 3600 |
| `duration` | `false` | Seconds after unlocking until sudo mode ends, whatever the activity, at least 30. `false` sets no limit. See [time limits](#time-limits) |
| `areas` | `[]` | Panel areas that need sudo mode, such as `['users', 'system']`. See [areas](#areas), also for `sudo` in the `panel.menu` option |
| `api` | `[]` | API paths that need sudo mode. See [API paths](#api-paths) |
| `credentials` | `true` | Adding passkeys or authenticator apps and changing the email address or password need sudo mode. See [credentials](#credentials) |
| `menu` | `true` | Adds the lock button above Log out in the Panel menu. See [menu button](#menu-button) |

Custom challenges from plugins work as well: their type in `methods` asks for a code.

The `email` method sends Kirby's own login email with the code. A site that lists it accepts it from every user, also from users who did not turn on the email code as their second factor.

## Time limits

By default, sudo mode lasts for as long as the user stays active. `duration` adds a limit that activity does not extend, so that the user verifies again after a fixed time:

```php
'grommasdietz.sudo' => [
    'timeout'  => 300, // locks after 5 minutes without activity
    'duration' => 900, // locks 15 minutes after unlocking at the latest
],
```

Set both to the same value, up to 3600, for a fixed time without an inactivity limit of its own. With a longer `duration`, an hour without activity still ends sudo mode. Every new verification starts the time again, also one for a [strict unlock](#strict-unlocks).

> [!IMPORTANT]
> With a `duration`, the Panel can lock while someone is working. Kirby saves changes to content fields as the user types, but input in an open dialog, drawer or plugin form that needs sudo mode is lost. A notice announces the lock one minute before. Choose a duration that leaves enough time for the longest form.

## Blueprints

The `sudo` key protects a page, the site, a user or a file at the top level of its blueprint, and a single field on the field itself. It takes one of two values:

| Value | Protects |
| --- | --- |
| `true` | Until sudo mode ends. One unlock opens everything protected with `true` |
| `strict` | Until the user leaves. See [strict unlocks](#strict-unlocks) |

Kirby ignores the key when the plugin is not installed.

### Pages, the site, users and files

```yaml
# site/blueprints/pages/contract.yml
title: Contract
sudo: true
```

The files of a protected page, user or site are protected too. A user blueprint protects every user of its role.

### Fields

```yaml
# site/blueprints/site.yml
fields:
  apiKey:
    type: text
    sudo: true
```

The key applies to fields at the top level of a blueprint, not to fields nested in a structure, object or blocks field.

### View button

Every protected view shows one button in its header. It shows **Unlock** while something on the view is locked, also when only a strict unlock is missing. Once a strict view is open, it shows **Lock**, which ends only the view's own unlock. Other views hide it once open, so that locking the whole session stays with the menu button.

Kirby Sudo adds it first to Kirby's default buttons, and to the header of views without them, such as plugin views. A blueprint with its own `buttons` list, or the `panel.viewButtons` option, places it with `sudo`:

```yaml
buttons:
  - preview
  - sudo
  - settings
  - status
```

A custom list without `sudo` still gets the button first in the header, so that locked fields can always be unlocked. Locked fields have no button of their own, unless the view has no header.

## Areas

The `areas` option protects any Panel area by its ID, including Kirby's own: `site`, `users`, `system`, `languages` and `account`. Protecting `site` locks every page.

```php
'grommasdietz.sudo' => [
    'areas' => ['users', 'system'],
],
```

A site with its own Panel menu can protect an area in its menu entry instead. See [in the Panel menu](#in-the-panel-menu).

In every mode, the area's dialogs, drawers, dropdowns and searches need sudo mode. Area modes apply to Panel routes. When a plugin's own API routes return protected data and do not check sudo mode themselves, add their paths to [`api`](#api-paths).

### Area modes

An area is locked in one of two modes:

| Mode | While locked |
| --- | --- |
| `'area'` | The whole area shows a locked view. This works for every area |
| `'values'` | The area stays open, so users can find their way first. The plugin hides its values until they unlock |

A plugin with built-in support declares its own mode, so its area needs no entry here. A listed area keeps the mode its plugin declares, and is locked as a whole when the plugin declares none.

### Overriding a plugin

A map with the area ID as key replaces what the plugin declares:

```php
'grommasdietz.sudo' => [
    'areas' => [
        'users',                            // the plugin's mode, or the whole area
        'reports' => 'area',                // the whole area, also when the plugin uses `values`
        'banking' => 'strict',              // the plugin's mode, with a strict unlock
        'notes'   => false,                 // no sudo mode
    ],
],
```

| Value | Effect |
| --- | --- |
| `'area'` or `true` | Locks the whole area |
| `'values'` | Locks only the values. A plugin without support for it still shows them in its views, so use `'area'` there |
| `'strict'` | Keeps the plugin's mode, or the whole area without one, and asks for a [strict unlock](#strict-unlocks) |
| `['mode' => …, 'strict' => …]` | Sets the mode, the strict unlock or both. A key it leaves out keeps the plugin's choice |
| `false` | Needs no sudo mode |

### In the Panel menu

Kirby's `panel.menu` option lists the areas of the Panel menu. An entry with the area ID as key can set `sudo` too, next to the label or icon it changes. Kirby ignores the key without Kirby Sudo:

```php
return [
    'panel' => [
        'menu' => [
            'site'    => ['label' => 'Overview', 'sudo' => true],
            'banking' => ['sudo' => 'strict'],
            'users',
            'system',
        ],
    ],
];
```

`sudo` takes the same values as the `areas` option, except that `true` keeps the plugin's mode, like a list entry of `areas`. A closure for `panel.menu` works as well. When the `areas` option names the same area, the `areas` option wins.

Only areas have a mode, so `sudo` on a custom menu item, such as a link, has no effect. An area that the menu leaves out is protected with the `areas` option.

### Areas from other plugins

Any Panel area can be listed by its ID, in the `areas` option or in its `panel.menu` entry, whether or not its plugin knows about Kirby Sudo. Kirby Sudo then locks its views, dialogs, drawers, dropdowns and searches. Add the plugin's API paths to `api` as well, since a plugin without built-in support does not check sudo mode in its own routes.

[Kirby Blueprint Areas](https://github.com/grommasdietz/kirby-blueprint-areas) 4.1 or later creates one area per blueprint in `site/blueprints/areas` and reads `sudo` in it, like a page or site blueprint. Its own API routes check sudo mode, so no `api` paths are needed:

```yaml
# site/blueprints/areas/settings.yml
title: Settings

fields:
  apiKey:
    type: text
    sudo: true
```

`sudo` at the top of the blueprint locks the whole area. On fields, the area stays open in `values` mode and leaves the values of locked fields out itself. `strict` asks for a strict unlock in both places. The `areas` option still overrides what the blueprint sets. With Blueprint Areas' `panel.areaPrefix` option, the area ID includes the prefix, such as `blueprint-areas-settings`.

## Strict unlocks

Sudo mode belongs to the whole session: once a user unlocked, every protected area, page and field opens until sudo mode ends. A strict area, model or field asks for its own unlock as well, and that unlock ends as soon as the user leaves it:

```yaml
# site/blueprints/pages/contract.yml
title: Contract
sudo: strict

fields:
  balance:
    type: text
    sudo: strict
```

```php
'grommasdietz.sudo' => [
    'areas' => [
        'banking' => ['mode' => 'values', 'strict' => true],
    ],
],
```

| The user | Strict unlock |
| --- | --- |
| Moves between views of the strict area, or opens a dialog or drawer in it | Stays |
| Saves, or the Panel reloads the view | Stays |
| Chooses Lock in the view's header | Ends. Sudo mode goes on for everything else |
| Leaves for another view, also with Back | Ends. Coming back asks again |
| Reloads the browser, opens a new tab or a bookmark | Asks again |
| Another tab of the same browser enters or leaves the strict area | Ends for both tabs, as the unlock belongs to the session |

A verification in a strict view, from the view button or the menu, unlocks sudo mode and the strict view together. When sudo mode is already on, the menu counts down and offers Lock, while the view button still offers **Unlock** and asks for the strict unlock only. Strict unlocks have no countdown of their own and end with sudo mode at the latest.

## API paths

Kirby Sudo already guards the API routes of protected models and fields. Use the `api` option for anything else. Paths are relative to the API slug, and `*` matches across slashes, so `users/*` covers every route below a user.

With the [KQL plugin](https://github.com/getkirby/kql) installed, add `query`, as a query can read any content:

```php
'grommasdietz.sudo' => [
    'api' => ['query'],
],
```

## Credentials

Kirby confirms the user before a passkey or authenticator app is removed and before a password is replaced, but not before one is added. Someone at an unlocked computer could otherwise add their own passkey and then pass sudo mode with it. So the security drawers of the account and of users, the email and password dialogs and the matching API routes need sudo mode.

A user with a password unlocks with it and then adds a passkey. On a site where users sign in with an email code only, add `email` to `methods`, so that these users can unlock too.

## Menu button

Kirby Sudo adds **Unlock** above Log out in the Panel menu. It shows sudo mode of the session, whatever the current view needs: while unlocked, it counts down and offers **Lock**, also on a strict view that still needs its own unlock. A custom `panel.menu` option places it with `Sudo::menuButton()`:

```php
use GrommasDietz\Sudo\Sudo;

return [
    'panel.menu' => fn () => [
        'site',
        'users',
        'sudo' => Sudo::menuButton(),
        'system',
    ],
];
```

Any other Kirby button opens the unlock dialog with `dialog: 'sudo'`.

With `'menu' => false`, the menu has no button, and the [view button](#view-button) of each protected view is the only way to unlock and lock. Open views then keep it as **Lock**, which locks sudo mode except on a strict view. The remaining time is not shown.

## Hooks

| Hook | Arguments | Triggered |
| --- | --- | --- |
| `grommasdietz.sudo.unlock:after` | `User $user`, `string $method` | After a user unlocked |
| `grommasdietz.sudo.unlock:failed` | `User $user`, `string $method` | After a verification failed |
| `grommasdietz.sudo.lock:after` | `User $user`, `string $reason` | After sudo mode ended: `manual`, `timeout` (also at the end of the `duration`) or `logout` |

```php
'hooks' => [
    'grommasdietz.sudo.unlock:after' => function (Kirby\Cms\User $user, string $method) {
        // write an audit log entry
    },
],
```

---

Next: Continue with [Plugin integration](./plugins.md)
