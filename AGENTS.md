# Agent guide

## Project rules

- **The server decides.** Every protection is enforced in PHP: `PanelGuard`, `ApiGuard`, `ContentGuard` or `Sudo::ensure()`. Panel code only mirrors the grant and must never be the only check.
- **Stay on Kirby's public extension points.** Use hooks, the API authentication handler, auth challenges, rate limits and blueprints. Do not call `@internal` core methods, and wrap core pieces only where Kirby offers no extension point, calling the original inside.
- **Never answer 401.** The Panel signs the user out on a 401, so failed or missing verification answers 403, 409, 400, 423 or 429.
- **Keep the grant small.** Sudo mode is one session value bound to the user. Do not persist anything else, and clear it in `user.logout:before`.
- **Plugins opt in without a dependency.** Areas declare `'sudo' => true`, `'area'`, `'values'` or `['mode' => …, 'strict' => …]`, routes call `Sudo::ensure()` behind `class_exists()`, with the area ID when they belong to an area. Views in `values` mode pass `sudoLocked` while locked and `sudoLayout` while unlocked. Keep these contracts and the `k-sudo-*` components stable, as the business plugins depend on them.
- **Strict unlocks follow the tab's view.** `PanelGuard` ends a strict scope on view requests that enter or leave it, using the `X-Panel-Referrer` header the Panel sends. Never end scopes on dialogs, drawers, dropdowns, searches or API requests.
- Keep `docs/usage/security.md` accurate whenever protection behavior changes, including its limits.
- Playground fixtures in `playground/site/**` and `playground/content/**` back the integration tests, the browser tests and the manual checks in [Playground](docs/contributions/playground.md). Change them together with the tests. The `playground-areas` plugin follows [plugin integration](docs/usage/plugins.md), so keep it a working example of it.
- While the repository is private, CI stays off and both verify commands run locally before every merge. Versions stay below `1.0.0` until the plugin is complete. See [Releasing](docs/maintenance/workflow.md#before-the-public-release).

## References

- [Usage](docs/usage/index.md)
- [Security model](docs/usage/security.md)
- [Architecture](docs/usage/architecture.md)
- [Tests](docs/contributions/tests.md)

<!-- shared:kirby-plugin-workflow — identical in every Grommas Dietz Kirby plugin repository. Change it in kirby-plugin first, then copy it unchanged. -->

## Shared workflow

- Do not commit local state: credentials, environment files, accounts, sessions, caches, databases, test reports, local plugin links or installed dependencies.
- Committed Panel assets such as `index.js` and `index.css` are build output. Edit `src/`, rebuild with `pnpm run build` and commit the result.
- Use Conventional Commits and focused diffs. Keep source, tests, translations, documentation and generated assets aligned.
- Keep public classes, options, routes, commands, stored data and blueprint handles stable unless a change intentionally breaks them.
- Add regression coverage for fixes. Keep fixtures deterministic and fictional, and never contact real services in default tests.
- Panel copy uses sentences or commas. Avoid semicolons and centered dots as separators.
- Prefer Kirby's built-in Panel icons. When Kirby has none, add the Remix Icon glyph under its Remix name without the `-line` suffix, such as `calculator` for `calculator-line`, and drop it once Kirby ships an icon of that name.
- Install with `composer run setup` and `pnpm run setup`. Before handing over changes, run `composer run verify` and `pnpm run verify`. CI runs the same two commands through the shared `kirby-plugin` workflow in `grommasdietz/.github`, so add new checks to them, not to workflow files. Use the focused lint, Psalm, test and build commands while iterating.
- Keep the README a short user-facing quickstart. Follow [STYLE_GUIDE.md](STYLE_GUIDE.md) and the [documentation guidance](docs/contributions/documentation.md).
- This file is canonical. Assistants such as Copilot read it directly, so do not add per-assistant instruction files.

<!-- /shared:kirby-plugin-workflow -->
