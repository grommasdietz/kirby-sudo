# Kirby Sudo

Sudo mode for [Kirby CMS](https://getkirby.com). Sensitive parts of the Panel stay locked until the signed-in user confirms it is them, with a passkey, an authenticator code or their password. After a few minutes without activity, they lock again on their own.

Use it for anything a person at an unattended computer, or someone watching a shared screen, should not see or change: user accounts, invoices, bank data, API keys or contracts.

- **One button.** **Unlock** sits in the Panel menu, and a passkey opens Touch ID or Windows Hello right away.
- **Nothing new to learn.** Users confirm with the credentials they already sign in with, under Kirby's rate limits.
- **Locks itself.** After inactivity, on Lock or on logout, in every browser tab at once.
- **Safe on the server.** A locked session never receives protected values, and the API answers `423`.
- **Works with other plugins.** One key in an area definition protects it, and its layout stays in place while locked.

## Requirements

- Kirby 6
- PHP 8.3+

## Installation

```bash
composer require grommasdietz/kirby-sudo
```

> [!TIP]
> For a manual install, download the **Source code (zip)** archive of a GitHub release and copy it to `site/plugins/kirby-sudo`.

## Quickstart

1. Protect Panel areas in `site/config/config.php`, for example Kirby's own users and system views:

   ```php
   return [
       'grommasdietz.sudo' => [
           'areas' => ['users', 'system'],
       ],
   ];
   ```

2. Protect a page, the site, a user or a file with `sudo: true` in its blueprint. On a single field, it protects only that field:

   ```yaml
   # site/blueprints/pages/contract.yml
   title: Contract
   sudo: true
   ```

   ```yaml
   # site/blueprints/site.yml
   fields:
     apiKey:
       type: text
       sudo: true
   ```

3. Open a protected view in the Panel and choose **Unlock** in the menu, right above Log out. The button counts down while unlocked.

Use `strict` instead of `true` to ask again on every visit. A strict unlock ends as soon as the user leaves.

### Other plugins

Plugins with built-in support protect their own areas as soon as Kirby Sudo is installed. Any other Panel area, for example one from [Kirby Blueprint Areas](https://github.com/grommasdietz/kirby-blueprint-areas), is protected with the `areas` option. See [areas from other plugins](docs/usage/configuration.md#areas-from-other-plugins).

To add sudo mode to your own plugin, see [plugin integration](docs/usage/plugins.md).

### Documentation

- [Usage](docs/usage/index.md): What can be protected, strict unlocks and how unlocking works
- [Configuration](docs/usage/configuration.md): Options, blueprints, areas, API paths, the menu button and hooks
- [Plugin integration](docs/usage/plugins.md): Add sudo mode to a plugin's areas, routes and views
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
