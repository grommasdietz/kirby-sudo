# Configuration

Set the options in `site/config/config.php`. Every option is optional, and these are the defaults:

```php
return [
    'grommasdietz.sudo' => [
        'methods'     => ['webauthn', 'totp', 'password'],
        'timeout'     => 300,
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
| `areas` | `[]` | Panel areas that need sudo mode, such as `['users', 'system']`. See [areas](#areas) |
| `api` | `[]` | API paths that need sudo mode. See [API paths](#api-paths) |
| `credentials` | `true` | Adding passkeys or authenticator apps and changing the email address or password need sudo mode. See [credentials](#credentials) |
| `menu` | `true` | Adds the lock button above Log out in the Panel menu. See [menu button](#menu-button) |

Custom challenges from plugins work as well: their type in `methods` asks for a code.

The `email` method sends Kirby's own login email with the code. A site that lists it accepts it from every user, also from users who did not turn on the email code as their second factor.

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

### Unlock button

A view with locked fields shows **Unlock** in its header. Kirby Sudo adds it to Kirby's default buttons. A blueprint with its own `buttons` list places it with `sudo`:

```yaml
buttons:
  - sudo
  - preview
  - settings
  - status
```

Without `sudo` in a custom list, each locked field gets its own Unlock button. Strict fields always offer one beside their label. Once unlocked, the menu shows the countdown and offers Lock. With `'menu' => false`, the header button offers Lock instead.

## Areas

The `areas` option protects any Panel area by its ID, including Kirby's own: `site`, `users`, `system`, `languages` and `account`. Protecting `site` locks every page.

```php
'grommasdietz.sudo' => [
    'areas' => ['users', 'system'],
],
```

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
        'banking' => ['strict' => true],    // the plugin's mode, with a strict unlock
        'notes'   => false,                 // no sudo mode
    ],
],
```

| Value | Effect |
| --- | --- |
| `'area'` or `true` | Locks the whole area |
| `'values'` | Locks only the values. A plugin without support for it still shows them in its views, so use `'area'` there |
| `['mode' => …, 'strict' => …]` | Sets the mode, the [strict unlock](#strict-unlocks) or both. A key it leaves out keeps the plugin's choice |
| `false` | Needs no sudo mode |

### Areas from other plugins

Any Panel area can be listed by its ID, whether or not its plugin knows about Kirby Sudo. Kirby Sudo then locks its views, dialogs, drawers, dropdowns and searches. Add the plugin's API paths to `api` as well, since a plugin without built-in support does not check sudo mode in its own routes.

[Kirby Blueprint Areas](https://github.com/grommasdietz/kirby-blueprint-areas), for example, creates one area per blueprint in `site/blueprints/areas`. For `settings.yml`:

```php
'grommasdietz.sudo' => [
    'areas' => ['settings'],
    'api'   => [
        'grommasdietz/blueprint-areas/blueprints/settings',
        'grommasdietz/blueprint-areas/blueprints/settings/*',
    ],
],
```

With its `panel.areaPrefix` option, the area ID includes the prefix, such as `blueprint-areas-settings`, while the API paths keep the blueprint name. Blueprint areas are locked as a whole. A `sudo` key on a field of an area blueprint has no effect, as Kirby Sudo reads the blueprint of the model that stores the values.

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

Kirby Sudo adds **Unlock** above Log out in the Panel menu. While unlocked, it counts down and offers **Lock**. A custom `panel.menu` option places it with `Sudo::menuButton()`:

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

With `'menu' => false`, the menu has no button. Locked views and fields then show their own Unlock button, and views with protected fields offer Lock in their header. Plugin areas in `values` mode may unlock through the menu button only, so check them before turning it off.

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
