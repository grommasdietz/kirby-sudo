# Kirby Plugin Boilerplate

A maintained repository template for Kirby 6 plugins with kirbyup, self-contained PHP checks, a disposable playground, Playwright tests, generated-asset verification, and Semantic Release.

---

## Requirements

- Kirby 6
- PHP 8.3+
- Node 24
- pnpm 12

The plugin runtime targets PHP 8.3+, matching Kirby 6. CI runs the runtime smoke test and the full development suite on supported PHP versions.

---

## Create a plugin

Follow [TEMPLATE_SETUP.md](TEMPLATE_SETUP.md). The initializer derives the repository metadata from the final folder name, synchronizes the initial version in `composer.json` and `package.json`, selects the license, and writes a clean plugin README.

---

## Quickstart

```bash
composer run setup
pnpm run setup
composer run verify
pnpm run verify
```

See the [documentation overview](docs/index.md) for the complete command and maintenance contract.

---

## Project information

- [Changelog](CHANGELOG.md)
- [Security policy and reporting](SECURITY.md)
- [Contributing](CONTRIBUTING.md)

---

## License

[MIT](LICENSE.md) © 2026 Grommas Dietz
