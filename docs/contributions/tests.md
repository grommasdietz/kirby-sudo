# Tests

Run tests after PHP or Panel changes and add regression coverage for fixes.

> [!IMPORTANT]
> Complete the [setup](./setup.md) first.

---

## Complete verification

```bash
composer run verify
pnpm run verify
```

The Composer suite covers formatting, Psalm, unit tests, integration tests, and the fast plugin smoke test. The pnpm suite checks generated assets, JavaScript, the compiled bundle, docs, archive metadata and contents, and Playwright.

---

## PHP tests

Run all PHP tests:

```bash
composer test
```

Target individual suites while iterating:

```bash
composer test:unit
composer test:integration
composer test:smoke
composer test -- --filter ExampleTest
```

Root tests load only `vendor/autoload.php`. They do not fall back to `playground/vendor`. Use `tests/TestCase.php` and `tests/Support/TestEnvironment.php` to boot Kirby against deterministic playground roots.

`RouteActionsTest` refuses static closures as route actions, because Kirby binds every route action to an object.

Integration tests extend `tests/Support/SudoTestCase.php`. It boots the playground with temporary content, accounts and sessions and loads the `playground-areas` fixture plugin, so the tests see the same areas, blueprints and content as the browser. `request()`, `panel()` and `api()` send a request through Kirby's own Panel router or API with the Panel's CSRF token. Use them to check what Kirby actually returns, as Kirby marks the view props that the guard redacts `@unstable`. See the [playground](./playground.md) for the fixtures.

`TranslationContractTest` keeps every language in line with the English keys and placeholders, and `TranslationUsageTest` checks that every key in use exists and that every key is in use.

Coverage requires Xdebug or PCOV:

```bash
composer test:coverage
```

### Kirby compatibility

The compatibility suite runs the tests of the contract with Kirby, listed in `phpunit.compat.xml.dist`, against the minimum supported Kirby version and the latest version that `^6.0` allows. Each run installs its Kirby version in an isolated copy under `build/compatibility/` and leaves `vendor/` untouched:

```bash
composer test:kirby
sh tools/kirby-compat.sh 6.0.0
```

CI runs both once the workflow is enabled. Run them before a release and after Kirby publishes a new version, as the guards depend on view props that Kirby marks `@unstable`.

---

## PHP quality

```bash
composer lint
composer psalm
```

Use `composer lint:fix` only when you intentionally want PHP CS Fixer to rewrite files.

---

## Panel and JavaScript

```bash
pnpm lint
pnpm run build:check
pnpm run test:bundle
```

`build:check` rebuilds the Panel assets and fails if the committed output was stale. `test:bundle` performs a fast sanity check on the generated plugin bundle.

---

## Browser tests

Run Playwright with:

```bash
pnpm test:browser
```

Playwright keeps the PHP development server quiet and uses the compact dot reporter by default. Every run writes `playwright-report/`. Failed tests are still explained at the end of the terminal output. Open the full report with `pnpm run test:browser:report`, or rerun with `pnpm run test:browser:debug` to use the list reporter and expose raw PHP server logs. The readiness probe uses `/panel/login`. Frontend tests still verify the actual home page separately.

Global setup resets and seeds the disposable playground before the suite. Global teardown removes the generated user and runtime state afterwards.

Playwright starts a PHP server on a stable repository-specific localhost port by default. Optional environment variables:

- `PLAYWRIGHT_BASE_URL`: use an existing full URL
- `PLAYWRIGHT_WEB_PORT`: override the local server port
- `PLAYWRIGHT_READY_URL`: override the server readiness endpoint
- `PLAYWRIGHT_SERVER_LOGS=1`: show raw PHP server output
- `PLAYWRIGHT_REUSE_SERVER=1`: reuse an already running server
- `KIRBY_USER_EMAIL`: override the test account email
- `KIRBY_USER_PASSWORD`: override the test account password

The fake defaults live in the seed and browser-test code. Environment variables may override them locally. Real production or sandbox credentials must not be used in required pull-request tests.

For local fixture control:

```bash
composer playground:reset
composer playground:seed
```

---

## Documentation and archive hygiene

```bash
pnpm run docs:verify
pnpm run test:archive
```

The archive check verifies runtime files and excludes development state. It also checks synchronized manifest versions, release configuration, the playground PHP minimum and template cleanup before publishing.

---

Next: Continue with [Playground](./playground.md)
