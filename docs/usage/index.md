# Usage

Kirby Sudo adds sudo mode to the Panel. A signed-in user unlocks protected content by confirming it is them again. The unlock belongs to the current session and ends after a few minutes without activity.

## What can be protected

| Protect | How | Locked session |
| --- | --- | --- |
| A Panel area | `areas` option, or `'sudo'` in the area definition | Views show a locked placeholder. Dialogs and drawers offer to unlock and open again afterwards. Dropdowns offer to unlock. Searches return nothing. In `values` mode, views stay open and the plugin hides its protected values |
| A page, user, file or the site | `sudo: true` in its blueprint | Its Panel views and all its API routes are locked. Files also follow their parent |
| A field | `sudo: true` on the field | The field shows a locked placeholder and its value is not sent to the Panel. Changes to it are refused |
| Any of these, on every visit | `strict` instead of `true`, or `'strict' => true` for an area | Also locked in sudo mode until the user confirms again. Locks again when the user leaves |
| An API path | `api` option | The API answers `423` |
| Sign-in credentials | On by default, `credentials` option | Adding passkeys or authenticator apps and changing the email address or password need sudo mode |

See [configuration](./configuration.md) for the options and examples.

## Unlocking

Open the tab you need and choose **Unlock** in the Panel menu. Protected areas can keep their tables, lists and statistics visible with empty values. A page can also include its own Unlock button, and some areas such as Banking provide a local button.

1. With a passkey as the first method, the browser asks for it right away, for example with Touch ID.
2. Dismissing the passkey prompt leaves the view locked. If your account has another verification method, choose **Unlock** again to use it.
3. When the passkey prompt fails or another method comes first, a dialog offers the available methods.
4. The Panel reloads what was locked, and the button shows the remaining time.

The methods are the user's own Kirby credentials, in this order by default: passkey, authenticator app, password. Users can only choose methods that they have set up in their account. Failed attempts count against Kirby's login rate limit, but never sign the user out.

> [!IMPORTANT]
> A user who has none of the configured methods cannot unlock. Kirby's email code is not a default method, because a mail client on the same computer is often open too. Add `email` to the `methods` option to allow it.

## Staying unlocked

Sudo mode lasts five minutes by default. Every click, key press, scroll or touch in the Panel starts the countdown again. When it runs out, the Panel locks without asking. A protected view that is open turns into its locked placeholder, and a short notice explains why.

Choose **Lock** to hide the current protected view immediately. The Panel restores the locked view at the same URL and shares the confirmed lock with the other tabs of the browser. Logging out ends sudo mode as well.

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

Any other Kirby button opens the unlock dialog with `dialog: 'sudo'`. To hide the menu button, set `'grommasdietz.sudo.menu' => false`.

---

Next: Continue with [Configuration](./configuration.md)
