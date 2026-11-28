# Configuration

Set the options in `site/config/config.php`:

```php
return [
    'grommasdietz.sudo' => [
        'methods' => ['webauthn', 'totp', 'password'],
        'timeout' => 300,
        'areas'   => ['users', 'system'],
        'api'     => [],
        'credentials' => true,
        'menu'    => true,
    ],
];
```

## Options

| Option | Default | Description |
| --- | --- | --- |
| `methods` | `['webauthn', 'totp', 'password']` | Verification methods in order of preference. Use Kirby challenge types such as `webauthn`, `totp` or `email`, and `password`. A challenge must also be enabled in Kirby's `auth.challenges` option |
| `timeout` | `300` | Seconds without activity until sudo mode ends, between 30 and 3600 |
| `areas` | `[]` | Panel areas that need sudo mode. A list such as `['users', 'system']` protects them in their own default mode, and as a whole when they have none. A map also changes an area's own default, such as `['banking' => 'area']`, `['banking' => ['strict' => true]]` or `['banking' => false]`. See [areas](#areas) |
| `api` | `[]` | API paths that need sudo mode, relative to the API slug. `*` matches across slashes, so `users/*` covers every route below a user |
| `credentials` | `true` | Adding passkeys or authenticator apps and changing the email address or password need sudo mode. See [credentials](#credentials) |
| `menu` | `true` | Adds the lock button above Log out in the Panel menu |

Custom challenges from plugins work as well: their type in `methods` asks for a code.

## Blueprints

Protect a whole model with a top-level `sudo: true`. It works in page, site, user and file blueprints:

```yaml
# site/blueprints/pages/contract.yml
title: Contract
sudo: true
```

Files of a protected page, user or the site are protected too.

Protect single fields with `sudo: true`:

```yaml
# site/blueprints/site.yml
fields:
  apiKey:
    type: text
    sudo: true
```

The field option applies to fields at the top level of a blueprint, not to fields nested in a structure, object or blocks field. Kirby ignores both keys when the plugin is not installed.

Both keys also accept `strict`, see [strict unlocks](#strict-unlocks).

Kirby's default model header includes **Unlock** when the view has locked fields. To place it in a custom button list, include `sudo` in the blueprint.

```yaml
buttons:
  - sudo
  - preview
  - settings
  - status
```

Ordinary locked fields share the header action. Strict fields also offer Unlock beside the field label. A custom header that omits `sudo` leaves each locked field with its own Unlock button. Once unlocked, the menu shows the countdown and offers Lock. With `'menu' => false`, the header button offers Lock.

## Areas

The `areas` option protects any Panel area, including Kirby's own: `site`, `users`, `system`, `languages` and `account`. Protecting `site` locks every page.

Plugins can protect their areas themselves:

```php
'areas' => [
    'reports' => fn () => [
        'label' => 'Reports',
        'sudo'  => 'values',
        // views, dialogs, drawers …
    ],
],
```

An area needs sudo mode in one of two ways:

| Mode | Locked session |
| --- | --- |
| `'area'` | Views show a locked placeholder, as for a listed area |
| `'values'` | Views stay open, so users can find their way first. The plugin hides its protected values until they unlock |

`true` means `'area'`. Only plugins that hide their values themselves support `'values'`. In `values` mode, the area's dialogs, drawers, dropdowns and searches still need sudo mode, as in `area` mode. The site's `areas` option always wins:

```php
'grommasdietz.sudo' => [
    'areas' => [
        'reports' => 'area',                // lock the whole area
        'banking' => ['strict' => true],    // keep the plugin's mode, ask again on every visit
        'notes'   => false,                 // no sudo mode
    ],
],
```

Area modes apply to Panel routes. Add a plugin's Kirby API paths to `api`, for example `'api' => ['reports/*']`, when its API routes need sudo mode.

An array sets `mode` and `strict`. A key it leaves out keeps the area's own default.

## Strict unlocks

Sudo mode belongs to the whole session: once a user unlocked, every protected area, page and field opens until the timeout. A strict area, model or field asks for its own unlock as well, and that unlock ends as soon as the user leaves it:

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
| Leaves for another view, also with Back | Ends. Coming back asks again |
| Reloads the browser, opens a new tab or a bookmark | Asks again |
| Another tab of the same browser enters or leaves the strict area | Ends for both tabs, as the unlock belongs to the session |

A verification in a strict view, from its placeholder, the view button or the menu, unlocks sudo mode and the strict view together. When sudo mode is already on, it asks for the strict unlock only. Strict unlocks have no countdown of their own and end with sudo mode at the latest.

## API paths

Kirby Sudo already guards the API routes of protected models and fields. Use the `api` option for anything else. With the [KQL plugin](https://github.com/getkirby/kql) installed, add `query`, as a query can read any content:

```php
'grommasdietz.sudo' => [
    'api' => ['query'],
],
```

## Credentials

Kirby confirms the user before a passkey or authenticator app is removed and before a password is replaced, but not before one is added. Someone at an unlocked computer could otherwise add their own passkey and then pass sudo mode with it. So the security drawers of the account and of users, the email and password dialogs and the matching API routes need sudo mode.

A user with a password unlocks with it and then adds a passkey. On a site where users sign in with an email code only, add `email` to `methods`, so that these users can unlock too.

## Hooks

| Hook | Arguments | Triggered |
| --- | --- | --- |
| `grommasdietz.sudo.unlock:after` | `User $user`, `string $method` | After a user unlocked |
| `grommasdietz.sudo.unlock:failed` | `User $user`, `string $method` | After a verification failed |
| `grommasdietz.sudo.lock:after` | `User $user`, `string $reason` | After sudo mode ended: `manual`, `timeout` or `logout` |

```php
'hooks' => [
    'grommasdietz.sudo.unlock:after' => function (Kirby\Cms\User $user, string $method) {
        // write an audit log entry
    },
],
```

---

Next: Continue with [Plugin integration](./plugins.md)
