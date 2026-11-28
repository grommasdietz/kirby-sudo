# Changelog

> [!NOTE]
> This file is maintained automatically by semantic-release.

## 0.2.1 (2026-11-28)

- Server-rendered views in values mode reload on lock, including Accounting, Office and Mail.
- Panel tabs share strict scope changes after navigation. Views that hide their values in place continue to do so.
- A stale countdown respects a grant extended by another tab. A forced state load uses a fresh request and ignores superseded responses.
- Strict unlocks continue to follow navigation after signing in without a browser reload.
