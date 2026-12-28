# Security model

Sudo mode protects a signed-in Panel session against someone who uses it without the user, for example at an unattended computer or during screen sharing. It also asks for a fresh confirmation before sensitive work.

## Guarantees

- **The server decides.** A locked session never receives protected views, model content or protected field values from the Panel, and the API answers `423`. The Panel only mirrors the server state.
- **Kirby's own credentials.** Unlocking uses the user's passkey, authenticator code, password or another enabled Kirby challenge, with Kirby's verification code.
- **Relocking an open view.** Choosing Lock, in the menu or in the view's header, immediately removes the protected values from the current server-rendered view. Other tabs do the same when they receive the confirmed lock. Areas in `values` mode keep their layout from props that hold only labels, layout and navigation, until the server supplies the locked view at the same location.
- **Bound to the session and user.** The grant lives in the session, belongs to the user who unlocked and ends after the timeout, after the `duration` when the site sets one, on lock or on logout. When a tab's countdown expires, the server checks whether another tab extended the grant. Another user in the same browser starts locked.
- **Single use.** A passkey challenge works once, and a completed verification cannot be replayed.
- **Rate limited.** Failed attempts count against Kirby's login rate limit for the user's email address. Each sent email code counts as well. Users are never signed out by a failed attempt, as the API never answers `401`.
- **Writes are checked.** A locked session cannot save or publish changes to a protected field, or change any field of a protected model, through the Panel, the API or Kirby's update methods.
- **Strict unlocks end when the user leaves.** A strict area, page or field needs its own verification on top of sudo mode. The server ends it when a view request of the tab enters or leaves it, including Back, a browser reload and a new tab, or when the user chooses Lock in the view's header, and refuses its routes until the user verifies again.
- **Credentials are guarded.** A locked session cannot add a passkey or authenticator app or change the email address or password, so nobody can add their own way to unlock. Turn this off with `'credentials' => false` only when another layer guards these changes.

## Limits

Sudo mode guards the Panel and Kirby's API for signed-in users. It does not hide content elsewhere:

- **Continued activity.** Activity extends sudo mode, by default without a limit. Someone who takes over an unlocked session can keep it unlocked. Set [`duration`](./configuration.md#time-limits) to ask for a new verification after a fixed time. The server enforces it, whatever the Panel or a script sends.
- **Templates and PHP.** Protected values are still content. Templates, snippets, other plugins and the CLI can read them.
- **Field values through the API.** A protected field hides its value from the Panel and refuses changes. Kirby's REST API still returns it with the model's content. Protect the whole model, or add the path to the `api` option, when a value must never leave the server without confirmation.
- **KQL.** A query can read any content. Add `query` to the `api` option when the KQL plugin is installed.
- **Basic auth.** Requests with basic auth have no session and can never be in sudo mode, so protected API routes refuse them.
- **Server code.** Updates without a session user, such as scheduled jobs, webhooks and CLI commands, and code that impersonates are not checked.
- **Nested fields.** The `sudo` key applies to fields at the top level of a blueprint, not to fields inside a structure, object or blocks field.
- **Plugin APIs.** Both area modes guard Panel routes. To protect a plugin's Kirby API endpoints, configure matching paths in `api` or call `Sudo::ensure($area)` in those endpoints. A plugin without built-in support needs the `api` option.
- **Values that other models store.** An area that saves to a model, such as a Kirby Blueprint Areas area that saves to the site, protects its own views and routes. The model's own views follow the model's blueprint, so a field that appears there too needs `sudo` there as well. Kirby's REST API returns the values with the model's content, as for every protected field.
- **Areas in `values` mode.** Kirby Sudo leaves the area's views open and guards the area's dialogs, drawers, dropdowns and searches. What a locked view shows, and which API routes refuse it, is up to the plugin that offers the mode. Use `'area'` when the whole area must stay closed.
- **Strict unlocks and tabs.** A strict unlock belongs to the session, like sudo mode. Another tab that stays inside the strict area keeps it, and another tab that enters or leaves the area ends it for all tabs. A tab that is closed without leaving keeps it until sudo mode ends or another view enters or leaves the area. When a tab learns that a strict unlock ended, it shares the change with other open Panel tabs through BroadcastChannel. Receiving tabs reload their protected views. The Panel tells the server which view it is on, and Kirby Sudo relies on that to notice when a tab leaves.

---

Next: Continue with [Architecture](./architecture.md)
