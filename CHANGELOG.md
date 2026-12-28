# Changelog

> [!NOTE]
> This file is maintained automatically by semantic-release.

## [1.4.0](https://github.com/grommasdietz/kirby-sudo/compare/v1.3.0...v1.4.0) (2026-12-28)

### Features

* **panel:** announce a lock with a notice ([#19](https://github.com/grommasdietz/kirby-sudo/issues/19)) ([ef6f154](https://github.com/grommasdietz/kirby-sudo/commit/ef6f1547558c2c8f6be6e4d976740a1dbe8b198b))

## [1.3.0](https://github.com/grommasdietz/kirby-sudo/compare/v1.2.0...v1.3.0) (2026-12-28)

### Features

* limit how long sudo mode lasts with a duration option ([#18](https://github.com/grommasdietz/kirby-sudo/issues/18)) ([63fb5dc](https://github.com/grommasdietz/kirby-sudo/commit/63fb5dcf700ece7c57a33dd86192124a4f40c3e2)), references [#17](https://github.com/grommasdietz/kirby-sudo/issues/17)

## [1.2.0](https://github.com/grommasdietz/kirby-sudo/compare/v1.1.0...v1.2.0) (2026-12-04)

### Features

* **panel:** let locked stats take the props of k-stats ([ccb8516](https://github.com/grommasdietz/kirby-sudo/commit/ccb85168f6801d5d10fe7a70109e2cfdad2cf6ef))

## [1.1.0](https://github.com/grommasdietz/kirby-sudo/compare/v1.0.0...v1.1.0) (2026-12-01)

### Features

* unlock each protected view from its header ([e0631a4](https://github.com/grommasdietz/kirby-sudo/commit/e0631a46227f498451f3b282942b490653b5d766))

### Bug Fixes

* **panel:** verify once when the view mounts the unlock dialog again ([5683d65](https://github.com/grommasdietz/kirby-sudo/commit/5683d65acef0256e09d03b24826b578bb2328e6f))

## [1.0.0](https://github.com/grommasdietz/kirby-sudo/compare/v0.4.2...v1.0.0) (2026-11-30)

- First stable release. Options, blueprint `sudo` values, the PHP API, the plugin integration and the `k-sudo-*` Panel components follow semantic versioning from now on.

## 0.4.2 (2026-11-29)

- Remount protected Panel views after unlocking so their tabs and records load immediately.
- Use one integration pattern for areas that keep their layout visible while locked.

## 0.4.1 (2026-11-29)

- Locked statistics show their labels and lock icons with the values hidden. Locked tables keep their headers, and locked tables and lists show a single translated message in place of placeholder rows.

## 0.4.0 (2026-11-29)

- Protected areas can retain their tabs, tables, lists and statistics while locked. On relock, the Panel discards the old values and shows the safe layout immediately.
- The Panel menu can unlock the current strict area even while sudo mode is active elsewhere. Area outlines use the menu by default, and blueprints can still include an Unlock button.
- Cancelling a passkey prompt leaves the view locked. Choose Unlock again to use another configured method.

## 0.3.0 (2026-11-28)

- Default model headers offer Unlock when protected fields are locked. Strict fields have their own Unlock action, and custom headers that omit `sudo` leave an Unlock action on each locked field.
- Locked area outlines retain their tabs and offer a single Unlock action for the current view.
- Locking immediately hides the current protected view. Once the server confirms the lock, the Panel restores the guarded view at the same path and query and shares the lock with other tabs.

## 0.2.1 (2026-11-28)

- Server-rendered views in values mode reload on lock, including Accounting, Office and Mail.
- Panel tabs share strict scope changes after navigation. Views that hide their values in place continue to do so.
- A stale countdown respects a grant extended by another tab. A forced state load uses a fresh request and ignores superseded responses.
- Strict unlocks continue to follow navigation after signing in without a browser reload.
