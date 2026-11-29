# Usage

Signing in to the Panel proves who someone is once. Sudo mode asks again before sensitive content opens. The signed-in user confirms it is them with a passkey, an authenticator code or their password, and the protected content then stays open for a few minutes while they are active.

This protects an open Panel session from someone else at the same computer, and it keeps sensitive values off a shared screen until they are needed.

## What can be protected

| Protect | How | While locked |
| --- | --- | --- |
| A Panel area | `areas` option, or `'sudo'` in the area definition of a plugin | The area shows a locked view. Plugins in `values` mode keep their tabs, tables and labels and hide only the values |
| A page, the site, a user or a file | `sudo: true` in its blueprint | Its Panel views and API routes are locked. Files of a protected page, user or site are locked too |
| A field | `sudo: true` on the field | The field shows a locked placeholder. Its value is not sent to the Panel, and changes to it are refused |
| Any of these, on every visit | `strict` instead of `true` | Also locked in sudo mode until the user confirms again. Locks again when the user leaves |
| An API path | `api` option | The API answers `423` |
| Sign-in credentials | On by default | Adding a passkey or authenticator app and changing the email address or password need sudo mode |

See [configuration](./configuration.md) for the options and examples.

## Unlocking

Open the view you need and choose **Unlock** in the Panel menu. A view with locked fields also offers **Unlock** in its header, and locked placeholders have their own button.

1. With a passkey as the first method, the browser asks for it right away, for example with Touch ID or Windows Hello.
2. Dismissing the passkey prompt leaves the view locked. Choose **Unlock** again to use another method of the account.
3. When the passkey prompt fails or another method comes first, a dialog offers the available methods.
4. The Panel reloads what was locked, and the menu button counts down the remaining time.

Users unlock with their own Kirby credentials, in this order by default: passkey, authenticator app, password. Only the methods set up in the user's account are offered. Failed attempts count against Kirby's login rate limit but never sign the user out.

> [!IMPORTANT]
> A user who has none of the configured methods cannot unlock. Kirby's email code is not a default method, because a mail client on the same computer is often open too. Add `email` to the `methods` option to allow it.

## Staying unlocked

Sudo mode lasts five minutes by default. Every click, key press, scroll or touch in the Panel starts the countdown again. When it runs out, the Panel locks without asking: an open protected view turns back into its locked state, and a short notice explains why.

Choose **Lock** in the menu to lock right away. The current view hides its protected values at once, and every other tab of the browser follows. Logging out ends sudo mode as well.

## The lock button

The plugin adds the button above Log out. A custom `panel.menu` option can place it elsewhere:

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

To hide the menu button, set `'grommasdietz.sudo.menu' => false`. Locked views and fields then show their own Unlock button, and views with protected fields offer Lock in their header. Plugin areas in `values` mode often unlock through the menu button only, so check them before turning it off.

---

Next: Continue with [Configuration](./configuration.md)
