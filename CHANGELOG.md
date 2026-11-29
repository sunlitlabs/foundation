# Changelog

All notable changes to `sunlitlabs/foundation`. Versions follow semver: apps require `^1.0`, so minor and patch releases must stay backwards compatible.

## v1.2.0 - 2026-11-28

- New `shared-services` skill, synced into every app: the signals for code that belongs in the foundation, how to extract it, and how to log a `shared-candidate` issue on this repository.
- The managed `CLAUDE.md` block gains "Living on the foundation" (managed files, customisation seams, staying current) and "Shared first" (watch, decide, end each task with a **Shared:** line).
- README: an adopting-app checklist, and a "Shared candidates" section (replacing "Ideas for later") that points to the issue label. There is also an issue template.

## v1.1.4 - 2026-11-27

- Docker stubs: `.dockerignore` excludes `bootstrap/cache/*.php` (the local package cache named dev-only providers and broke the image build). The runtime stage creates the `/data/storage` tree before `package:discover`, and the test stage generates a throwaway APP_KEY. Found while building sunlitlabs/laravel-starter.

## v1.1.3 - 2026-11-27

- `docker/artisan`: run Artisan in a running container with the server's environment (generated APP_KEY, SQLite path, VAPID keys): `docker exec <c> sh /app/vendor/sunlitlabs/foundation/docker/artisan foundation:doctor`.
- `foundation:doctor` warns, instead of failing, when the key exists in the data volume but the shell can't see it, and names the wrapper.

## v1.1.2 - 2026-11-27

- The `admin` gate and the `admin`, `foundation.setup` and `foundation.headers` middleware aliases are registered only if the app hasn't defined its own. An app's definitions always win.

## v1.1.1 - 2026-11-27

- `SettingsStore` is a scoped binding (reset between requests and queued jobs), so workers don't keep stale settings. Resolve it when needed instead of holding it in a singleton.

## v1.1.0 - 2026-11-27

- App config deep-merges over the package defaults, so `config/foundation.php` only needs the keys it changes. Lists such as `setup.except` replace the default.
- `foundation:install` publishes the config only with `--config`.

## v1.0.0 - 2026-11-27

First release, extracted from Haven, Tabletop Hub, LabMan and Playmark.

- Site admins: `Admins`, the `admin` gate and middleware, and `HasAdminFlag`.
- First-run setup: `SetupState` and the `foundation.setup` middleware.
- `SettingsStore` for install-wide settings, with a configurable table, columns, encoding and timestamps.
- Extensions: `HookRegistry`, `ExtensionHooks`, `SettingDefinition` and `SettingType`.
- The `RegistrationMode` enum, `QrCode`, the `foundation.headers` middleware and `Foundation::trustProxies()`.
- `foundation:doctor`, `foundation:sync` and `foundation:install`.
- Docker: `docker/lib.sh`, the Caddyfile, php.ini, and Dockerfile/entrypoint/compose stubs.
- Claude Code: the managed `CLAUDE.md` block, plus the `sunlit-foundation` and `feature-tracker` skills.
