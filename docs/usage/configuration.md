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
| `areas` | `[]` | Panel areas that need sudo mode. A list such as `['users', 'system']`, or a map that also turns off an area's own default, such as `['banking' => false]` |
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

## Areas

The `areas` option protects any Panel area, including Kirby's own: `site`, `users`, `system`, `languages` and `account`. Protecting `site` locks every page.

Plugins can protect their areas themselves:

```php
'areas' => [
    'reports' => fn () => [
        'label' => 'Reports',
        'sudo'  => true,
        // views, dialogs, drawers …
    ],
],
```

The site's `areas` option always wins, so `['reports' => false]` turns this default off.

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
