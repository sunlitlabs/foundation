# Changelog

All notable changes to `sunlitlabs/foundation`. Versions follow semver: apps require `^1.0`, so minor and patch releases must stay backwards compatible.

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
