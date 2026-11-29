# Usage

Signing in to the Panel proves who someone is once. Sudo mode asks again before sensitive content opens. The signed-in user confirms it is them with a passkey, an authenticator code or their password, and the protected content then stays open for a few minutes while they are active.

This protects an open Panel session from someone else at the same computer, and it keeps sensitive values off a shared screen until they are needed.

## What can be protected

| Protect | Set with | While locked |
| --- | --- | --- |
| A page, the site, a user or a file | [`sudo` in its blueprint](./configuration.md#blueprints) | Its Panel views and API routes are locked. Files of a protected page, user or site are locked too |
| A field | [`sudo` on the field](./configuration.md#blueprints) | The field shows a locked placeholder. Its value is not sent to the Panel, and changes to it are refused |
| A Panel area | [`areas` option](./configuration.md#areas), or `sudo` in the area definition of a plugin | The area shows a locked view. Plugins that support it keep their tabs, tables and labels and hide only the values |
| An API path | [`api` option](./configuration.md#api-paths) | The API answers `423` |
| Sign-in credentials | [On by default](./configuration.md#credentials) | Adding a passkey or authenticator app and changing the email address or password need sudo mode |

## Sudo mode and strict unlocks

Each protected page, field or area also has a level. It decides how long one unlock lasts:

| Level | In a blueprint | For an area | One unlock lasts |
| --- | --- | --- | --- |
| Sudo mode | `sudo: true` | The default | Until sudo mode ends, and opens everything else at this level as well |
| Strict | `sudo: strict` | `'strict' => true` | Until the user leaves. Coming back asks again, also in sudo mode |

Most places only need sudo mode. Make the few places strict that should never stay open in the background, such as bank details or contracts. See [strict unlocks](./configuration.md#strict-unlocks).

## Unlocking

Open the view you need and choose **Unlock** in the Panel menu. A view with locked fields also offers **Unlock** in its header, and locked placeholders have their own button.

1. With a passkey as the first method, the browser asks for it right away, for example with Touch ID or Windows Hello.
2. Dismissing the passkey prompt leaves the view locked. Choose **Unlock** again to use another method of the account.
3. When the passkey prompt fails or another method comes first, a dialog offers the available methods.
4. The Panel reloads what was locked, and the menu button counts down the remaining time.

Users unlock with their own Kirby credentials, in this order by default: passkey, authenticator app, password. Only the methods set up in the user's account are offered. Failed attempts count against Kirby's login rate limit but never sign the user out.

> [!IMPORTANT]
> A user who has none of the configured methods cannot unlock. Kirby's email code is not a default method, because a mail client on the same computer is often open too. Add `email` to the [`methods` option](./configuration.md#options) to allow it.

## Staying unlocked

Sudo mode lasts five minutes by default. Every click, key press, scroll or touch in the Panel starts the countdown again. When it runs out, the Panel locks without asking: an open protected view turns back into its locked state, and a short notice explains why.

Choose **Lock** in the menu to lock right away. The current view hides its protected values at once, and every other tab of the browser follows. Logging out ends sudo mode as well.

Sites can change the timeout, and move or hide the menu button. See [configuration](./configuration.md).

---

Next: Continue with [Configuration](./configuration.md)
