# Security model

Sudo mode protects a signed-in Panel session against someone who uses it without the user, for example at an unattended computer or during screen sharing. It also asks for a fresh confirmation before sensitive work.

## Guarantees

- **The server decides.** A locked session never receives protected views, model content or protected field values from the Panel, and the API answers `423`. The Panel only mirrors the server state.
- **Kirby's own credentials.** Unlocking uses the user's passkey, authenticator code, password or another enabled Kirby challenge, with Kirby's verification code.
- **Bound to the session and user.** The grant lives in the session, belongs to the user who unlocked and ends after the timeout, on lock or on logout. Another user in the same browser starts locked.
- **Single use.** A passkey challenge works once, and a completed verification cannot be replayed.
- **Rate limited.** Failed attempts count against Kirby's login rate limit for the user's email address. Each sent email code counts as well. Users are never signed out by a failed attempt, as the API never answers `401`.
- **Writes are checked.** A locked session cannot save or publish changes to a protected field, or change any field of a protected model, through the Panel, the API or Kirby's update methods.
- **Credentials are guarded.** A locked session cannot add a passkey or authenticator app or change the email address or password, so nobody can add their own way to unlock. Turn this off with `'credentials' => false` only when another layer guards these changes.

## Limits

Sudo mode guards the Panel and Kirby's API for signed-in users. It does not hide content elsewhere:

- **Templates and PHP.** Protected values are still content. Templates, snippets, other plugins and the CLI can read them.
- **Field values through the API.** A protected field hides its value from the Panel and refuses changes. Kirby's REST API still returns it with the model's content. Protect the whole model, or add the path to the `api` option, when a value must never leave the server without confirmation.
- **KQL.** A query can read any content. Add `query` to the `api` option when the KQL plugin is installed.
- **Basic auth.** Requests with basic auth have no session and can never be in sudo mode, so protected API routes refuse them.
- **Server code.** Updates without a session user, such as scheduled jobs, webhooks and CLI commands, and code that impersonates are not checked.
- **Nested fields.** `sudo: true` applies to fields at the top level of a blueprint.

---

Next: Continue with [Architecture](./architecture.md)
