# Architecture

Kirby Sudo uses Kirby's own extension points and changes no core files. It wraps three core pieces, the Panel menu and view header components and the API authentication handler, and calls the originals inside, so their behavior stays Kirby's.

## Server

| Part | Kirby extension point | Role |
| --- | --- | --- |
| `Sudo` | Auth challenges, password check, rate limits, session | Verifies the user and keeps the grant |
| `Protection` | Options, the `panel.menu` option, area extensions, blueprints, Kirby's security routes, Panel routes | Decides what needs sudo mode and which strict scopes a Panel path belongs to |
| `PanelGuard` | `panel.route:before` hook | Wraps the action of a protected Panel route |
| `ApiGuard` | API `authentication` handler | Runs Kirby's handler, then refuses protected API requests |
| `ContentGuard` | `*.update:before` hooks | Refuses changes to protected fields and models |

The grant is one session value with the user ID, the method, the verification time, the expiry and the strict scopes it holds, such as `area:banking` or `page:contracts/a`. A started verification keeps Kirby's pending challenge data in a second session value until it succeeds or expires. Kirby Sudo stores nothing else, and logging out removes both values.

`PanelGuard` keeps a protected route's pattern, attributes and arguments and only wraps its action. A locked view of an area never runs the original action. A locked view of a model runs it for the title and breadcrumb only. A view with protected fields runs it and removes their values from the content versions and their props from the tab.

On every view request, `PanelGuard` compares the strict scopes of the requested view with those of the view the tab is on, which the Panel sends as `X-Panel-Referrer`. A scope that only one of the two belongs to ends. A verification names the Panel path it is for, and the grant adds the strict scopes of that path. A lock that names a path ends only the strict scopes of that path.

Every response that depends on sudo mode carries the prop `sudo`. A view of a strict scope also carries `sudoScopes`, such as `['area:banking']`, so that its view button knows which unlock it needs and which one its Lock ends. Kirby's default view buttons get the `sudo` button first.

`ApiGuard` reads the request path the way Kirby's router does. It refuses requests before their action runs, so Kirby returns the refusal as a JSON error with status `423`.

## Panel

| Part | Role |
| --- | --- |
| `src/sudo.js` | Mirrors the grant, counts down, extends it after activity, announces a lock, syncs tabs with a `BroadcastChannel` and reloads what depends on it |
| `src/menu.js` | Wraps Kirby's `k-panel-menu` and adds the lock button to the items it receives |
| `src/header.js` | Wraps Kirby's `k-header` and adds the view button to the header of a protected view, unless the view places it already |
| `k-sudo-dialog` | Verifies with one of the user's methods and opens a locked dialog or drawer again |
| `k-sudo-view`, `k-sudo-drawer`, `k-sudo-field` | Locked placeholders that the server sends instead of protected content |
| `k-sudo-view-button` | The view button, which shows Unlock or Lock for the current view from its `sudo` and `sudoScopes` props and the session |
| `k-sudo-locked` | The placeholder of locked drawers and plugin content, with an Unlock button |
| `k-sudo-locked-stats`, `k-sudo-locked-table`, `k-sudo-locked-list` | Locked stand-ins for Kirby's stats, tables and lists in plugin views in `values` mode |
| `k-sudo-area-layout` | Renders a plugin view with only its layout props until the server answers a lock or unlock, so the answer mounts the plugin's component again |

Activity reaches the server at most every tenth of the timeout, between 5 and 30 seconds, and once more shortly before the grant would end. The server derives the limit of the `duration` option from the verification time in the grant, and the Panel stops sending activity once it can no longer extend the grant. A prepared passkey challenge on hover or focus lets the browser prompt follow the click right away.

The notice before a lock is Kirby's own `panel.notification`, so it shows in an open dialog or drawer without replacing it. It only appears while a lock would take protected content off the screen: 30 seconds before inactivity ends sudo mode, one minute before the `duration` does, and never earlier than half of the timeout. Kirby has one notice at a time, so it waits while another one is open.

Kirby keeps its WebAuthn Panel helper internal. `src/webauthn.js` mirrors its encoding, so the payload matches what Kirby's WebAuthn service verifies.

---

Next: Continue with [Contributions](../contributions/index.md)
