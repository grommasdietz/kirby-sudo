# Architecture

Document the plugin internals here as its architecture develops:

- Main runtime entry points (`index.php`, compiled Panel assets, optional routes/hooks)
- Data flow between Panel/UI and PHP runtime
- Storage concerns (content fields, cache, external APIs, filesystem paths). Follow the [storage tiers](./storage.md)
- Important extension points (blueprints, snippets, templates, custom APIs)
- Constraints and tradeoffs future contributors should keep in mind

Keep this page focused on implementation concepts, not onboarding steps.

---

Next: Continue with [Storage](./storage.md)
