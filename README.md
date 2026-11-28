# Kirby Sudo

Sudo mode for the [Kirby](https://getkirby.com) Panel. Protected areas, pages, users, files and fields stay locked until the signed-in user confirms it is them again with their own passkey, authenticator code or password. Then they stay unlocked for a few minutes while the user is active.

- One lock button in the Panel menu, right above Log out, with a countdown while unlocked
- A passkey opens the browser prompt right away, for example Touch ID, without a dialog in between
- Unlocks with Kirby's own credentials, challenges and rate limits. There is nothing new to set up for users
- Locks silently after inactivity and in every tab of the browser at once
- The server decides: locked sessions get placeholders in the Panel and `423` from the API

## Requirements

- Kirby 6
- PHP 8.3+

## Installation

```bash
composer require grommasdietz/kirby-sudo
```

> [!TIP]
> Without Composer, download a release and copy it to `site/plugins/kirby-sudo`.

## Quickstart

Protect Panel areas in `site/config/config.php`:

```php
return [
    'grommasdietz.sudo' => [
        'areas' => ['users', 'system'],
    ],
];
```

Protect a page, user, file or the site with its blueprint, and single fields with `sudo: true`:

```yaml
# site/blueprints/pages/contract.yml
title: Contract
sudo: true
```

```yaml
# site/blueprints/users/default.yml
fields:
  iban:
    type: text
    sudo: true
```

Use `sudo: strict` instead, or `'strict' => true` for an area, to ask again on every visit. A strict unlock ends as soon as the user leaves.

Plugins protect their own areas with `'sudo'` in the area definition, as a whole or only for their values, and their own routes with `Sudo::ensure()`. Without Kirby Sudo installed, Kirby ignores the key. See [plugin integration](docs/usage/plugins.md).

### Documentation

- [Usage](docs/usage/index.md): What can be protected and how unlocking works
- [Configuration](docs/usage/configuration.md): Options, blueprints and hooks
- [Plugin integration](docs/usage/plugins.md): Protect a plugin's areas, routes and views
- [Security model](docs/usage/security.md): What sudo mode guarantees and where it stops

All guides, including [contributions](docs/contributions/index.md) and [maintenance](docs/maintenance/index.md), are listed in the [documentation](docs/index.md).

---

## Project information

- [Changelog](CHANGELOG.md)
- [Security policy and reporting](SECURITY.md)
- [Contributing](CONTRIBUTING.md)

---

## License

[MIT](LICENSE.md) © 2026 Grommas Dietz
