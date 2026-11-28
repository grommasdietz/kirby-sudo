# Create a plugin from this repository

Use these steps once for every repository created from the template.

## 1. Create and clone

Create a repository from this template and give it the final plugin name, for example `kirby-example`. Clone it so the local folder already has that name.

## 2. Personalize

```bash
php tools/init.php --license=mit --version=0.1.0
```

Use `--license=commercial` for the shared GD Commercial Plugin License. It names no product, so keep the copied `LICENSE.md` unchanged and byte-identical with the other commercial plugins. Its section 7 promises free security updates for each major version for at least five years, so replace the supported-versions section of `SECURITY.md` with that support period, as the business plugins do. Add `--no-setup` when dependencies should be installed manually.

The initializer derives and updates:

- Composer package and repository URLs
- Kirby plugin handle
- PHP and test namespaces
- package title and descriptions
- local playground identifiers
- the synchronized Composer and Node version
- the initial user-facing README.

A repeated run keeps the configured version unless `--version` is supplied and does not overwrite the generated README.

## 3. Implement the plugin

Adapt `index.php`, `lib/`, `src/`, playground fixtures, tests, and `docs/usage/` to the plugin. Add only folders and checks that the plugin actually uses.

In `AGENTS.md`, replace the **Template rules** section with the plugin's own rules. Keep the shared workflow block unchanged.

## 4. Validate

```bash
composer run verify
pnpm run verify
```

## 5. Remove one-time setup files

```bash
php tools/cleanup-template.php --apply
composer run setup
pnpm run test:archive
```

The cleanup removes the initializer, license source files, and this guide. It also replaces `.gitattributes` with the runtime-only plugin archive policy. Before cleanup, GitHub source archives remain complete reusable templates. Afterwards, tag archives contain only installable runtime files. The release check rejects any remaining setup paths or canonical template identifiers.
