# Storage

Plugins built from this template place files by how replaceable the data is. Only regenerable data may go into cache or runtime folders. Deploys, `cache:clear` and operators delete those folders without warning.

## Tiers

| Tier | What | Default location | Fallback without a project root |
| --- | --- | --- | --- |
| Durable | Databases of record, journals, evidence, issued documents, tokens, durable locks | `<storage>/<vendor>/<plugin>/` | `<site>/storage/<vendor>/<plugin>/` |
| Backups | Snapshots created by the plugin | `<durable>/backups/` | same |
| Cache | Key/value data that can be rebuilt | Kirby plugin cache `<vendor>.<plugin>[.<name>]`, registered in the plugin `options.cache` | Kirby's `cache` root |
| Runtime files | Regenerable file trees, job state, transient locks | `<runtime>/<vendor>/<plugin>/` | `<cache>/<vendor>/<plugin>/` |
| Logs | Plugin log files | `<logs>/<vendor>/<plugin>/` | Kirby's `logs` root |

`storage` and `runtime` are project roots, for example `data/storage` and `data/runtime` in the kirby-vite boilerplate. Kirby itself does not define them.

## Rules

- The path segment is the plugin ID (`grommasdietz/lido`), not `plugins/<vendor>/<plugin>`, so it can't be mistaken for `site/plugins`.
- Offer one directory option, `<vendor>.<plugin>.storage.root`. File-level options and environment variables stay authoritative when set.
- Refuse durable paths below `index` (when the public root is split), `content`, `media`, `cache` or `runtime`. Refuse runtime paths below public or content roots.
- Keep locks that protect a durable file next to that file, on the same filesystem.
- Create directories with `0700` and files with `0600` where the platform supports POSIX permissions.
- Never print absolute storage paths in Panel, API or CLI output. Use relative labels such as `storage/grommasdietz/lido`.

## Moving a layout

When a plugin changes its default location, keep reading the old location while it is the only one that exists. Report it in diagnostics. Offer a confirmed CLI command that renames the directory atomically while the plugin's locks are held. Refuse to run when both locations exist.

---

Next: Continue with [Contributions](../contributions/index.md)
