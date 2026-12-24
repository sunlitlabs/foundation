# Sunlit Labs baseline (from sunlitlabs/foundation)

Synced from **sunlitlabs/foundation** on every `composer update`: put app-specific rules outside this block. It wins over Laravel Boost guidelines.

## Foundation first

Before building anything with no domain words in it, open the `sunlit-foundation` skill (namespace `Sunlit\Foundation`). Never hand-roll: admin checks, a users/approvals screen, site name or sign-up settings, invitations or join codes, SMS, push and notifications, toasts, unsaved-changes warnings (`beforeunload`), feedback, contact or bug-report pages, MCP tokens or OAuth, trusted proxies, security headers, health checks, Docker entrypoint steps. If the package almost fits, improve it instead of forking.

- Check abilities (`@can('admin:tickets.reply')`, `ability:` middleware), never `is_admin` or a role name. Grant or revoke admin only with `Admins::grant()`/`revoke()`.
- Admin screens: list with `Admins::link()`, draw in `<x-foundation::admin.shell :title="...">` (never the app layout or your own admin menu). The "Admin" link sits above Profile and Log out, shield icon, `@can('admin:panel')`. Keys and connections go on Admin > Setup, not `.env` instructions.
- MCP and OAuth are switched on Admin > AI access: never add env vars or config that turn them on.
- Never call `Notification.requestPermission()` cold; use `<x-foundation::push-prompt />`. Texts only through `Sms\Sms`.
- Don't edit this block, the synced skills or `vendor/sunlitlabs/foundation`: they are overwritten. Customise through `config/foundation.php` (only keys that differ), resolvers, your own gate or middleware alias, or subclasses.
- Something off: `php artisan foundation:doctor`. After a foundation update, read its `CHANGELOG.md`.
- Code another Sunlit app has or will need belongs in the package (`shared-services` skill). End every task summary with a **Shared:** line (used, extracted, logged, or "nothing new").

## Workflow

- One named branch per chunk (`feature/`, `fix/`, `chore/`, `refactor/`), merge into `dev`, delete it. When stable, merge `dev` into `main` (the only release branch; never `master`) and push. Do this without being asked.
- Commit and push as the last step of every task, only when tests pass. Never commit `.env`, keys or tokens.
- Ask whether a new repository belongs to `sunlitlabs` or a personal account before `gh repo create`.
- Update documentation without being asked, in the same change as the code.
- Track feature work in the feature tracker when the app has one (`feature-tracker` skill).

## Code

- Laravel 12/13 and PHPUnit (not Pest). Follow sibling files and reuse existing components. Don't change dependencies or add base folders without approval. Check installed package versions (`composer show`, `package.json`) before relying on an API.
- Create files with `php artisan make:… --no-interaction`; give each model a factory (and seeder); `#[Fillable]`/`#[Hidden]` attributes; named routes; API resources unless the app's API does otherwise.
- PHP: curly braces always, constructor property promotion, explicit parameter and return types, TitleCase enum keys, PHPDoc (with array shapes) over inline comments. After changing PHP, run `vendor/bin/pint --dirty --format agent`.
- Livewire: validate and authorize in actions; follow the existing Volt style.
- Every feature or behaviour change ships with tests (copy or styling only needs none). Fake outside HTTP (`Http::fake`); never call real services. Run the narrowest set: `php artisan test --compact --filter=…`. Apps without local PHP use the Docker `test` target. Tests replace throwaway verification scripts; don't create records with tinker without approval. Use the `testing-best-practices` skill if present.
- New capabilities are opt-in (per-tenant modules or plugins).
- Placeholders only: `example.test`/`example.com` and RFC 5737 addresses (192.0.2.x, 198.51.100.x, 203.0.113.x). Never a real person's address, hostname, IP or name in code, tests, seeders or docs. Demo data: a `DemoSeeder`, `@example.test` users, password `password`.
- With Laravel Boost: use `search-docs` before relying on version-specific Laravel ecosystem APIs, `database-schema` before migrations or models, `get-absolute-url` before sharing a URL. If `.ai/rules/index.md` exists, read the rules covering the files you will touch before editing.

## Design

- Mobile-first: real tap targets, no hover-only controls. Tailwind with one brand colour and a neutral; `x-…` components over repeated classes.
- Page titles, plain labels, saved/failed toasts (`<x-foundation::toasts />`), undo where deletes are cheap, empty states with a next action.
- **Never lose input:** every form or editor gets `x-unsaved` (layout: `<x-foundation::unsaved-changes />`). Read "Unsaved changes" (`sunlit-foundation` skill) before adding or changing one.
- **Times are UTC** in storage and exchange; show with `<x-foundation::time :value="$at" />`, never `->format()` or `diffForHumans()`. Read "Times and timezones" (same skill) before storing, parsing or showing times.
- Check UI changes with headless Playwright, never the connected Chrome, before calling them done.
