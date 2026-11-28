# Changelog

> [!NOTE]
> This file is maintained automatically by semantic-release.

## 0.3.0 (2026-11-28)

- Default model headers offer Unlock when protected fields are locked. Strict fields have their own Unlock action, and custom headers that omit `sudo` leave an Unlock action on each locked field.
- Locked area outlines retain their tabs and offer a single Unlock action for the current view.
- Locking immediately hides the current protected view. Once the server confirms the lock, the Panel restores the guarded view at the same path and query and shares the lock with other tabs.

## 0.2.1 (2026-11-28)

- Server-rendered views in values mode reload on lock, including Accounting, Office and Mail.
- Panel tabs share strict scope changes after navigation. Views that hide their values in place continue to do so.
- A stale countdown respects a grant extended by another tab. A forced state load uses a fresh request and ignores superseded responses.
- Strict unlocks continue to follow navigation after signing in without a browser reload.
