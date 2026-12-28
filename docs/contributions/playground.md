# Playground

The playground is a small Kirby site with one example of each way to use Kirby Sudo. The PHP integration tests, the browser tests and manual checks all use the same fixtures, so whatever you try by hand is covered by a test as well.

> [!IMPORTANT]
> Complete the [setup](./setup.md) first.

---

## Start

```bash
composer playground:seed
php -S localhost:8000 -t playground playground/kirby/router.php
```

Open `http://localhost:8000/panel` and sign in as `admin@kirby-sudo.test` with the password `playwright`. Use `localhost` rather than `127.0.0.1`, because passkeys need a domain. Run `composer playground:reset` afterwards to remove accounts, sessions and caches.

---

## What is protected

| Where | Variant | Set by |
| --- | --- | --- |
| System | One of Kirby's own areas, locked as a whole | `areas` option |
| Site, field API key | A field | `site/blueprints/site.yml` |
| Your account, field IBAN | A field on a view with its own `buttons` list | `users/admin.yml` |
| Ledger, field Balance | A strict field, with `sudo` in the `buttons` list | `pages/ledger.yml` |
| Vault and its file `codes.csv` | A page, and its files with it | `pages/vault.yml` |
| Contract and its file `terms.csv` | A strict page, and its files with it | `pages/contract.yml` |
| About, file `passport.csv` | A file on an ordinary page | `files/passport.yml` |
| Accounts with the role Client | Every user of a role | `users/client.yml` |
| Reports | A plugin area in `values` mode, strict | The plugin |
| Payroll | A plugin area in `values` mode, like the business plugins | The plugin |
| Archive | A plugin area locked as a whole | The plugin |
| Contacts | An area of a plugin without built-in support, and its API route | `areas` and `api` options |
| Journal | A plugin area in `values` mode that the site turns off | `areas` option |
| Security drawers, email and password dialogs | Credential changes | `credentials` option, on by default |

The plugin areas come from `playground/site/plugins/playground-areas`. Each of their views has a **Routes of the area** section with buttons for the area's dialog, drawer, dropdown and API route, so that you can see how the server answers them while locked. A real plugin hides such buttons while locked. Archive and Contacts also have a search.

---

## Manual checks

1. Open each protected place while locked. Placeholders keep the layout, each view offers Unlock in its header, and neither the page nor the Network tab shows a value.
2. Unlock from the menu and from a view button. The menu counts down, the view button disappears, and protected views reload with their values.
3. In sudo mode, open Reports, Ledger and Contract. The menu keeps counting down, and the view button asks again. Moving between the tabs of Reports keeps the unlock, and leaving and coming back asks again. Lock in the header locks only the strict view.
4. Try the routes of each plugin area while locked. Dialogs and drawers offer to unlock and open again afterwards, and dropdowns offer Unlock instead of their options. The API answers `423`, except Payroll, which leaves the value out, and Journal, which needs no sudo mode.
5. Search for anything. Archive and Contacts only return results in sudo mode.
6. Open a second tab. Locking or unlocking in one tab updates the other.
7. Lock while a value is visible. It disappears before the view comes back from the server.
8. Add a passkey in your account's security settings, which needs sudo mode. Lock, then unlock with the passkey alone.
9. Create a user with the role Client. Their view and their API routes are locked.

---

## Other options

The committed config backs the browser tests. To try a variant it does not set, change `playground/site/config/config.php`, and revert it before running the tests:

| Option | What to look for |
| --- | --- |
| `'timeout' => 30` | Sudo mode ends after 30 seconds without activity. On a protected view, a notice announces it 15 seconds before |
| `'duration' => 60`, next to `'timeout' => 30` | Activity extends the countdown until one minute after unlocking, then sudo mode ends. The notice before it asks to finish instead of to stay active |
| `'menu' => false` | No menu button. The view buttons unlock, and open views offer Lock, without a countdown |
| `'methods' => ['totp', 'password']` | An authenticator code, once your account has one |
| `'credentials' => false` | Adding a passkey needs no sudo mode |
| `'users'` and `'site'` in `areas` | Kirby's own areas locked as a whole. `site` locks every page |
| `'reports' => 'area'` or `'payroll' => 'strict'` in `areas` | The site overrides what a plugin declares |
| `'panel' => ['menu' => ['site' => ['sudo' => true], 'users', 'system']]`, next to `grommasdietz.sudo` | The menu entry of `site` locks every page |

The `email` method sends a real email through Kirby's mail transport. Configure `email.transport` before you list it.

---

## Lab

Open `/panel/lab` and choose **Your examples**. The examples in `playground/site/lab/` show each Kirby Sudo component next to the Kirby component it stands in for, such as `k-sudo-locked-stats` next to `k-stats`. Use them to compare spacing, icons and states after changes to `src/components/`. The buttons and dialogs use the Lab's session, so unlocking there unlocks the Panel.

---

## Tests

- `SudoTestCase` boots the playground with temporary content, accounts and sessions, and loads the `playground-areas` plugin as the Panel does.
- `PanelRoutesTest` and `PlaygroundAreasTest` send requests through Kirby's own Panel router and API, so they check what Kirby actually sends to the Panel.
- `MultilingualTest` boots the playground in English and German, because a change compares with the stored value of the language it is made in. The site's `apikey` field is not translated, the ledger's `balance` field is.
- `tests/browser/sudo.spec.ts` and `tests/browser/playground.spec.ts` follow the manual checks in the browser.

Change fixtures together with the tests that rely on them.

---

Next: Continue with [Documentation](./documentation.md)
