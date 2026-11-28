# Releasing

The Git tag is the release identifier, while the same explicit version is committed to `composer.json` and `package.json`. Kirby needs the Composer metadata when a plugin is installed from a ZIP or Git submodule.

Semantic Release performs one release transaction:

1. determines the next version from Conventional Commits.
2. updates `CHANGELOG.md`.
3. writes the version to both metadata files.
4. refreshes `composer.lock` without changing dependency versions.
5. commits those release files and creates the tag and GitHub release.

The release job uses the Grommas Dietz GitHub App so it can write the release commit through protected branches. The organization or repository must provide `GD_RELEASE_BOT_CLIENT_ID` as a variable and `GD_RELEASE_BOT_PRIVATE_KEY` as a secret, and the app must be installed for the repository. Pull-request CI does not need these values.

---

## Before the public release

The repository stays private until the plugin is published, and its Actions minutes are limited. Until then:

- Run `composer run verify` and `pnpm run verify` locally before every merge. A pull request is ready only when both pass.
- Keep the CI workflow disabled in the repository settings or with `gh workflow disable CI`, so that merges neither use minutes nor start a release. Enable it again with `gh workflow enable CI` once the repository is public.

## Versions before 1.0.0

Kirby Sudo is released as `0.x` until it is complete. Semantic Release starts at `1.0.0` in a repository without tags, so the first version is tagged by hand when a site needs a release:

```bash
git switch main && git pull
composer run verify && pnpm run verify
git tag v0.1.0
git push origin v0.1.0
gh release create v0.1.0 --title v0.1.0 --generate-notes --prerelease
```

`composer.json` and `package.json` already contain `0.1.0`. From this tag on, Semantic Release continues in `0.x`: a `fix` releases `0.1.1` and a `feat` releases `0.2.0`. The first breaking change, a `feat!:` commit or a `BREAKING CHANGE:` footer, releases `1.0.0`. Use it deliberately for the finished version.

Sites install a tagged version with Composer. Until a site needs a release, install the local checkout through a Composer path repository, as the staging site does.

---

## Installation and archives

The boilerplate itself intentionally exports its complete setup surface. During repository cleanup, `tools/cleanup-template.php --apply` replaces `.gitattributes` with the runtime-only policy described below.

For dependency-free plugins, the source ZIP generated automatically for the GitHub tag is the manual installation archive. Do not upload another copy through Actions.

For plugins with unbundled runtime Composer dependencies, support Composer installation only unless there is a deliberate, tested reason to distribute dependencies. Never create vendor-inclusive archives by default.

Compiled Panel assets must be committed because both Composer installs and GitHub source archives need runtime-ready files.

---

## Third-party notices

After changing dependencies, run `php tools/generate-third-party-notices.php` and review [THIRD_PARTY_NOTICES.md](../../THIRD_PARTY_NOTICES.md). Retain attribution for bundled assets.

## Release checklist

- [ ] `composer.json` and `package.json` contain the same version
- [ ] The README documents the actual supported installation method
- [ ] `composer run verify` passes
- [ ] `pnpm run verify` passes
- [ ] `pnpm run test:archive` passes
- [ ] `THIRD_PARTY_NOTICES.md` is current
- [ ] Generated Panel assets remain unchanged during `pnpm run build:check`
- [ ] No environment files, credentials, accounts, sessions, caches, databases, test artifacts, or local symlinks are present
- [ ] The [release-candidate acceptance checklist](./release-candidate.md) is complete

---

Next: Continue with [Release-candidate acceptance](./release-candidate.md)
