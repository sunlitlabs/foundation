# Changelog

All notable changes to `sunlitlabs/foundation`. Versions follow semver: apps require `^1.0`, so minor and patch releases must stay backwards compatible.

## v1.45.1 - 2026-12-28

- Changed: a toast with an action link stays up for 9 s, like an error, not 4.5 s. Its link has a 44px tap target, and a link to a page of the same app opens with `wire:navigate`.
- Fixed: a toast that was both hovered and focused could close too soon.
- Compatible: `composer update sunlitlabs/foundation`, then rebuild the front end. No app change needed; classes an app added for the tap target can be removed.

## v1.45.0 - 2026-12-28

- Added: shared AI, off until `foundation.ai.enabled` (README "AI"). `Ai\Ai::ask()` sends text, images and PDFs to Anthropic, OpenAI or Google Gemini and returns text or data matching a schema, with distinct errors, `available()` and `Ai::fake()` for tests. Admin → AI providers (ability `ai.manage`, System Admin) holds the encrypted keys, the provider and model, a connection test, monthly and rate limits, and usage with estimated cost. The generic privacy policy names the provider while AI is set up.
- Compatible: `composer update sunlitlabs/foundation`. Nothing changes unless AI is turned on; then run `php artisan migrate`. Apps that published `legal/privacy` add the AI paragraph.

## v1.44.0 - 2026-12-24

- Fixed: v1.41.0, v1.42.0 and v1.43.0 were listed here but never tagged, so no app could install them (the 502 error popup from v1.41.0 included). A workflow now tags dated headings on each push to `main`, and fills in those three.
- Compatible: `composer update sunlitlabs/foundation`, then follow the notes for v1.41.0 to v1.43.0 below.

## v1.43.0 - 2026-12-24

- Changed: the `CLAUDE.md` an app gets is much shorter. The synced block is about 5.1k characters (was 8.1k), with the detail on unsaved changes and times in the `sunlit-foundation` skill and this README, and the Windows notes in a new `windows-dev-machine` skill.
- Changed: `foundation:sync` cuts the generic Laravel Boost sections from the Boost block (their useful rules are restated in ours), and `boost:update` leaves them out too. Override a section in `.ai/guidelines` to keep it, or set `foundation.claude.trim_boost` to false.
- Compatible: `composer update sunlitlabs/foundation`, then commit the changed `CLAUDE.md` and `.claude/skills/`. No migration.

## v1.42.0 - 2026-12-24

- Added: `docker/npm-updating-page/`, a "Back shortly" page (503, `Retry-After`) for Nginx Proxy Manager, for when no container is listening during a redeploy. README "While an app is updating" also covers Coolify rolling updates.
- Compatible: `composer update` changes nothing for a running app. The page works only once its two files are copied to the proxy by hand; tested on stock nginx, not on NPM itself.

## v1.41.0 - 2026-12-24

- **Updates no longer show raw errors.** While the container migrates and caches, `docker/lib.sh` holds port 8080 with a self-refreshing "Updating" page (503). Open pages show "Updating, reconnecting…" instead of Livewire's error modal or a dead click, keep typed input, and clear it once `/up` answers. README "While an app is updating".
- Changed: HTML pages of the `web` group get a script and stylesheet before `</body>` (with `Vite::cspNonce()`); `foundation.updating.enabled` turns it off. A test that compares a whole page's HTML needs that or a looser assertion.
- Compatible: `composer update sunlitlabs/foundation`, then rebuild the image. No migration, no app code change, apps with their own Caddyfile included.

## v1.40.0 - 2026-12-23

- **One invite flow** (opt-in: `foundation.invitations.one_flow`). `<x-foundation::invite-someone :subject="$household" />` is one form for text, email, link and QR code: each makes the same invitation, listed at once with share, QR code, send again and cancel. Every link, reusable join links included, opens one landing page that says who invited you and to what, and nothing happens until a button is pressed: Accept, or signed out, Create an account, Log in and, where the app allows it, Continue without an account. `/invitations` and Admin → Invitations use the same form.
- Added: `Invitations\InviteRules`, the app's hooks for the flow (who may invite, extra choices such as a role, the account rule and where people without one go, what an invitee is called), named in `foundation.invitations.rules`. README "One invite flow".
- Added: the reusable link can be turned off, on or replaced from the component (`HasJoinCode::setJoinsEnabled()`), and in the one flow is refused when it would make someone an admin.
- Added: `<x-foundation::share-link qr />` opens with the QR code showing.
- Compatible: `composer update sunlitlabs/foundation`. No migration. With `one_flow` off (the default) every link and screen works as before; existing links and pending invitations keep working when it is turned on. Rebuild the front end before turning it on. Apps that published `invitations/index` keep their own page.
- Fixed: on the Connected apps Admin screen, Disconnect and Block now ask before they are sent, have 44px touch targets, and the screen matches the other Admin screens (header, cards, headings and secondary text). Apps that published `oauth/admin` copy the change.
- Fixed: `<x-foundation::connected-apps />` now matches the other profile panels (heading size, secondary text, 44px Disconnect button) and asks before disconnecting.
- Fixed: in `<x-foundation::mcp-connect />` the "Sign in" and "Needs OAuth" badges no longer wrap on narrow screens.
- Changed: the "This device" heading of `<x-foundation::push-device />` is a section heading (h2); pass `level="h3"` where it sits under another heading.
- Apps that published these views copy the changes.

## v1.39.0 - 2026-12-21

- Changed: the invitation email's subject names the inviter and the place when both are known ("Ada invited you to Acme on Dispatch"), else keeps "You are invited to :site". The body opens with the same sentence, and the plain-text part no longer starts with a bare "App: http://..." line (it is written by the notification now; the HTML is the new `foundation::mail.invitation` view).
- Added: pending invitations on the invitations screens (yours and the admin list) have a "Copy link" button, so a link can be handed over when mail is not set up.
- Changed: the MCP profile section (access tokens and connect-assistant) uses the accent tokens, 44px touch targets and consistent headings and labels, and the SMS consent text names the site. Apps that published these views copy the change.
- Compatible: `composer update sunlitlabs/foundation`. No migration.

## v1.38.0 - 2026-12-20

- `<x-foundation::unsaved-changes />` works under a strict CSP and without Alpine or Tailwind: it takes `nonce="..."` (else uses `Vite::cspNonce()`), attaches `[x-unsaved]` elements itself when Alpine is absent, and its dialog has its own styles (a stylesheet the package serves at `/foundation/unsaved.css`); README "Unsaved changes" lists the hooks for restyling it. Apps that attach by hand or add the nonce to the rendered tags can drop that (a rewritten nonce would give a tag two). Apps that published the view keep the old one until they update it.
- Fixed: under a strict CSP, `<x-foundation::time format="relative">` showed its screen-reader text and logged a violation, because it was hidden with a `style` attribute. It is now rendered `hidden` and `<x-foundation::time-script />` makes it visually hidden; `[data-foundation-exact]` is unchanged, and apps that re-hid it in their own CSS can drop that. Apps that published `foundation-assets` republish it (an old copy leaves the text `hidden`).
- Fixed: under a strict script CSP, deletes and revokes on foundation's screens were sent without asking, the feedback filter and idea sort selects did nothing, and the share link was not selected on focus. The inline `on…` handlers are now `data-foundation-*` attributes, read by a script the package serves at `/foundation/actions.js`. Apps that published these views keep the inline handlers until they update them.
- Fixed: a strict CSP (`default-src 'self'`) blocked inline styles in foundation's views: the standalone pages lost all styling, and the Admin screens lost role indents, scrollbar and checkbox tweaks and `x-cloak`. They now use Tailwind classes and two stylesheets the package serves (`/foundation/page.css`, `/foundation/admin.css`), so no CSP change is needed. Rebuild the app's assets on update so the new classes compile. Apps that published these views keep the inline styles until they update them.
- Fixed: under a strict CSP the unsaved-changes guard and the feedback widget (and the screenshot library it loads) were blocked. They now carry `Vite::cspNonce()`, as do the stylesheet links of `foundation::layout` and the Admin shell; `<x-foundation::unsaved-changes />` and `<x-foundation::feedback />` also take `nonce="..."`. Apps that published these views copy the change.
- Fixed: `<x-foundation::timezone-setting :nonce="..." />` dropped the nonce, so a strict CSP blocked its search box script. Apps that published the setting's view add `'nonce' => null` to its `@props`.
- Compatible: `composer update sunlitlabs/foundation`, then rebuild the front end. No migration. Apps that published views or `foundation-assets` see the notes above.

## v1.37.1 - 2026-12-20

- Fixed: reading `$user->timezone` on a `HasTimezone` model loaded without the column (a user just created without one, as at registration, or a partial select) threw `LogicException`; it is now null.
- Fixed: typing in the search box of `<x-foundation::timezone-setting />` and leaving no longer asks about unsaved changes.
- README adoption step 6 warns not to pass date-only values to `<x-foundation::time>`.
- Compatible: `composer update sunlitlabs/foundation`. No migration. Apps that published the setting's view add `data-unsaved-ignore` to its search input.

## v1.37.0 - 2026-12-19

- **Foundation's own screens show times in the viewer's zone.** Admin (feedback, texting, failed jobs, connected apps), feedback, invitations, access tokens, notifications and connected apps use `<x-foundation::time>` and load `<x-foundation::time-script />` themselves. Relative wording is now foundation's ("about 1 day ago"), and failed jobs no longer show seconds. Emails still give dates in UTC. Apps that published or overrode these views keep their old formatting until they update them.
- **Show a time in the viewer's zone.** `<x-foundation::time :value="$at" format="date|time|datetime|relative" />`, `@foundationTime($at, 'datetime')` and `Support\Time::date()/time()/dateTime($when, $zone = null)`, output as `<time datetime="…Z" title="exact date and time">`. Relative times keep themselves current in the browser. Opt in: add `<x-foundation::time-script />` at the end of each layout's `<body>`. README "Showing a time".
- **Per-user time zone and one place to ask for it.** `Support\Timezone::current()` (saved zone, else browser cookie `foundation_tz`, else UTC; always UTC outside a web request), `Concerns\HasTimezone` (`$user->timezone()`, validated on set), the `foundation-timezone-migrations` publish tag (nullable `users.timezone`), `DetectTimezone` middleware (added to `web`), `<x-foundation::timezone-detect />` and `<x-foundation::timezone-setting />` with a `PUT /timezone` route. Browser mode is not written to the user. Compatible: opt in per app; no change without the migration and trait. README "Showing times in the viewer's zone".
- **Relative time in words, same in PHP and the browser.** `Support\RelativeTime::describe($when, $now = null)` and `window.FoundationTime.relative(date, now)` (`foundation-assets` publish tag): "just now", "5 minutes ago", "in about 2 hours", "over a year ago". Thresholds in a README table; a shared JSON fixture keeps both identical.
- **UTC is the standard for stored and exchanged times.** `foundation:doctor` warns when `app.timezone` is not UTC; times in MCP, SMS and feedback output and the feedback CSV are ISO 8601 with `Z`; synced `CLAUDE.md` rule and README "Times and timezones" (with how an app migrates local times).
- Compatible: `composer update sunlitlabs/foundation`, then rebuild the front end. To show times per viewer: publish `foundation-timezone-migrations` and migrate, add `HasTimezone` to User, `<x-foundation::time-script />` at the end of each layout's `<body>`, `<x-foundation::timezone-setting />` on the settings page, and use `<x-foundation::time>` for dates (README "Times and timezones" has the numbered list). Without that, only these change: the `web` group gets `DetectTimezone`, a signed-in `PUT /timezone` route exists, the outputs above gain `Z`, and `foundation:doctor` warns if `app.timezone` is not UTC. Foundation's own screens show times per viewer without any of those steps.

## v1.36.0 - 2026-12-18

- **Leaving a form with unsaved changes asks first.** `<x-foundation::unsaved-changes />` (once in the layout) plus `x-unsaved` on a form or editor: closing the tab or reloading gets the browser's prompt; links, `wire:navigate`, back/forward between `wire:navigate` pages, and tabs or modal closes marked `data-unsaved-confirm` get an accessible in-page dialog ("You have unsaved changes. Leave without saving?"). No prompt when nothing changed, after a save or a deliberate discard (`data-unsaved-discard`); a failed validation still counts as unsaved. `data-unsaved-ignore` for fields that don't count. Livewire: `Support\Concerns\GuardsUnsavedChanges` (`$this->markSaved()`). It never writes to the page, so polling and background refreshes are unaffected.
- Foundation's own forms use it (Site, AI access, Setup, People, Roles, Invitations, Notifications, Feedback, saved replies, access tokens), and the Admin shell includes the component.
- **New rule in the synced `CLAUDE.md`:** every form or editor that can lose input warns before leaving unsaved, using the guard. README "Unsaved changes".
- `data-unsaved-discard` and `data-unsaved-confirm` work on `wire:navigate` links (Livewire navigates one animation frame after mouseup, or on Enter, before the click; the press is remembered until then, up to 1 s): a discard leaves without asking, a confirm asks once, and nothing is counted as discarded while the question is open.
- A save that redirects in the same response (`$this->markSaved()` then `redirect()`, with or without `navigate: true`) does not ask: the guard reads `markSaved()` from Livewire's `effects` hook, which Livewire 3.8 and 4.4 run before the redirect. The browser event comes three microtasks later and the `commit` hook's success callback later still, which is why it asked before.
- Compatible: `composer update sunlitlabs/foundation`, add `<x-foundation::unsaved-changes />` to the app's layouts, then rebuild the front end. No migration.

## v1.35.0 - 2026-12-17

- **Notifications are marked read when the thing they are about is opened.** Visiting the page an unread notification's `url()` points to marks it read, however the person got there. On by default; switch off with `foundation.notifications.read_on_open`. For something opened without a page visit (a Livewire modal, an API call), call `Notifications\Opened::mark($user, $url)`.
- Compatible: `composer update sunlitlabs/foundation`. No migration.

## v1.34.0 - 2026-12-17

- **Failed queue jobs are on the Admin page**: time, queue, job class and the first line of the error (never the payload), newest 50, with **Retry** and **Delete** per job and **Retry all** and **Clear all**. No more `artisan` inside a container. Deleting asks first. It reads through Laravel's failer, so apps with no `failed_jobs` table just don't show it.
- New ability **`queue.manage`** (System Admin and Admin). If an app redefines the `admin` role, or someone edited it on Admin → Roles, add the ability there.
- The **Queue** health check no longer says a worker must be run when all it knows is that jobs failed; it says where to deal with them.
- Compatible: `composer update sunlitlabs/foundation`, then rebuild the front end (the new view uses Tailwind classes). No migration.

## v1.33.0 - 2026-12-15

- **The Admin area is its own view with its own menu**, the same in every app. `<x-foundation::admin.shell>` draws every Admin page (a menu on the left, a drawer on phones, "Back to the app", who you are, the version) and loads the app's compiled assets from `foundation.admin.assets` (default `resources/css/app.css`, `resources/js/app.js`). **`foundation.admin.layout` is gone**: Admin no longer borrows the app's layout. People's own pages (their tickets, ideas, invitations, notifications) keep using the app's layout.
- **`Admin\AdminMenu`** is the menu: foundation's pages are registered, each shown by ability with optional count badges, and `Admins::link()` adds the app's own screens (now a section named after the app). `AdminMenu::add()` adds a section of your own. The Overview shows the same list on phones.
- **Default roles are editable.** System Admin, Admin, Support and any role an app defines in code can be renamed, given other abilities and moved on Admin → Roles; **Put back how it came** restores one, and a role nobody holds can be removed and brought back. System Admin keeps every ability and stays at the top. Needs `php artisan migrate` (a `removed` column; editing works without it, removing does not).
- `foundation.admin.home` (where "Back to the app" goes). The "‹ Admin" back links on Admin pages are gone (the menu does it).
- Compatible: apps need `composer update`, `php artisan migrate`, and a rebuilt front end (Tailwind must scan the package views, as before).

## v1.32.1 - 2026-12-14

- **The synced `CLAUDE.md` block is less than half the size** (13 KB to 6 KB). Every session in every app reads it, so the long "use the foundation" list moved out: the `sunlit-foundation` skill, which loads on demand, already held it. The block keeps the rules that are easy to get wrong, workflow, conventions, design and the machine's gotchas.
- Docs and messages no longer say to add `Foundation::mcpTools()` to an app's MCP server: it has returned nothing since 1.31.0 and the ticket tools are on `/mcp/system` (README "Feedback", `foundation:install --feedback`, the skill).
- README "Used by", the sibling table in the `shared-services` skill and "Releasing" now list every app and the one branch flow (feature branch, `dev`, then `main`).

## v1.32.0 - 2026-12-14

- **`foundation.mcp.system_server`** names a subclass of `Mcp\SystemServer` to serve at the system address, so an app can add tools it builds at run time or leave a built-in one out.

## v1.31.0 - 2026-12-14

- **MCP is set in Admin, not the environment.** Admin → AI access has three switches: **personal access** (`/mcp`, the app's own features as yourself), **system access** (`/mcp/system`, new, System Admins only) and **sign-in** (OAuth). `MCP_OAUTH` and `foundation.mcp.access` are gone; `foundation.mcp.defaults` only seeds a fresh install.
- **The system server is built in:** status, site settings, people, approvals, invitations and feedback tickets, plus the app's `foundation.mcp.system_tools`.
- **OAuth keys make themselves** when there are none, and are kept encrypted in the settings table.
- laravel/mcp, laravel/passport and laravel/sanctum are now requirements.

**To upgrade:** `composer update`; `php artisan foundation:install --mcp` in an app that had no MCP tables, add `HasApiTokens` to `User`, migrate. In an app with its own server: set `mcp.defaults.personal`, move admin tools to `mcp.system_tools`, and remove `MCP_OAUTH` from `.env`. `Foundation::mcpTools()` now returns nothing (the ticket tools are on the system server), so staff and admins connect to `/mcp/system` for them, with a new token that has "System access".

## v1.30.0 - 2026-12-12

- **Invitations** (`foundation.invitations.enabled`): single-use `/invite/{token}` links, a member "Invite someone" page, **Admin → Invitations**, sharing by copy, text, email or QR code, and server-sent email and text (a text waits for the person to reply YES). Join codes can let new people sign up (`Invitations::codes()`, `followCode()`), a guest's personal link can become an account, and `Invitations\Signup` is the one sign-up path for every app's register page. See the README, "Invitations".
- **Admin → Site** adds who may invite, a per-person invitation limit and guest accounts.
- **Invite only** and **Closed** now say what they do: admins' invitations work in every mode.
- With invitations on, "Add a person" gives a set-password link that lasts days, not the password-reset hour, with share controls.

## v1.29.0 - 2026-12-08

- **Site name, sign-up mode and approval, once:** `Registration\Registration` (`name()`, `mode()`, `open()`, `approvalRequired()`, setters) reads and writes the keys `foundation.setup.site_name_key` and `foundation.setup.registration.*` already name, `Registration\Concerns\HasApproval` gives a User `isApproved()`, `approve()` and `approved()`/`pendingApproval()` scopes, and **Admin → Site** (`foundation.admin.site`, `admin.site_page`) edits the name and mode. Printshop, Switchboard, Delve and laravel-starter each carried a copy of the `Site` class, the Settings screen and `isApproved()`; they can delete them. Shows only when one of the keys is set, so nothing changes for apps that don't.
- **AI guidance:** the `sunlit-foundation` skill gains a "Find it first" section (read the CHANGELOG and README, search the package, namespace and component map, what never to hand-roll) and a row for the above; the synced CLAUDE.md block says the same.

## v1.28.0 - 2026-12-08

- **Admins can delete an account from Admin > People** (`people.manage`; System Admin and Admin). Never your own, and never a system admin (remove that first). Their role assignments go with it. This is what kept Printshop and Switchboard on their own Users screens, which had no roles and no way to add a person.

## v1.27.1 - 2026-12-08

- **No stray scroll bars on the feedback tabs:** the row of views in Admin > Feedback (and on the ideas board) showed a horizontal and a vertical scroll bar. It now scrolls sideways when it must, with no bars.

## v1.27.0 - 2026-12-08

- **Admins can add a person:** Admin â†’ People has an "Add a person" form (name and email) for anyone holding `people.manage` (System Admin and Admin). It works in every sign-up mode, closed included, which had no other way to add someone. The account is approved at once, and the person gets a one-time link to choose their own password, shown to the admin and optionally emailed. It needs the app's standard `password.reset` route; without one the account is still made.

## v1.26.1 - 2026-12-07

- **The screenshot works on pages built with Alpine and Livewire:** the picture is drawn from a detached copy of the page, and attributes like `@click` and `x-on:click` are not valid XML, so the copy failed to draw. They are now left out of the copy (never the live page), scripts and dialogs are skipped, and fonts are not fetched. Checked in a real browser.
- Smaller fixes from that check: the "waiting" status reads "Waiting for a reply" (it showed to the team as "Waiting on you"), the technical details call the route "Route" instead of a second "Screen", and a page change that fires several events is recorded once in "what they did before".

## v1.26.0 - 2026-12-07

- **Feedback:** problems, ideas and questions in every app, from one switch (`'feedback' => ['enabled' => true]`; the package loads its own tables). A send window (`<x-foundation::feedback />`, opened by `<x-foundation::feedback-link />`) takes one question and captures the page, browser, app version, recent errors, failed requests, what was tapped, the last server errors of the session and an optional screenshot, with secrets masked and passwords left out. People have `/feedback` (their tickets, replies, edit, close, reopen, soft delete, rate) and a public ideas board with votes, comments and "similar ideas" while typing. The team has Admin â†’ Feedback: a queue with views, filters, bulk actions and CSV export; a ticket page with the conversation, private notes and `@` mentions, saved replies, status, assignment, priority, tags, merging, technical details and the person's other tickets; and private notes per person or account (`Feedback::resolveAccountUsing()`, `accountModel()`). Statuses, types, priorities and categories are config. New abilities `tickets.view|reply|manage` and `accounts.view|notes` (Support, Admin and System Admin hold them by default). Notifications (in app, push, optional e-mail) with their own switches, an Admin badge count (`Feedback::attentionCount()`), a daily `foundation:feedback-tidy`, and ten MCP tools added with `Foundation::mcpTools()`, each limited by the person's role.
## v1.25.0 - 2026-12-07

- **The admin area is just "Admin":** the page, its back links and the docs no longer say "System" or "System admin" (that is now the name of one role). Link it from the account area as "Admin" for `@can('admin:panel')`, any admin role.
- **Admin levels:** `'admin' => ['roles' => ['enabled' => true]]` adds System Admin, Admin and Support as a tree of roles. A role reports to the one above it, holds what the roles beneath it hold, and manages them. Apps add or change roles with `AdminRoles::define()`/`forget()` and name abilities with `ability()`; admins add custom roles (their own abilities and place in the tree) on Admin â†’ Roles, stored in the database so a new branch never needs a migration. Admin â†’ People assigns roles (the ones beneath your own; never your own). Check abilities with `@can('admin:tickets.reply')`, `Gate::allows('admin:â€¦')`, `AdminRoles::can()` or the `ability:` route middleware. The package loads its own migrations for the two tables when roles are on. Off by default; with it off, nothing changes.
- **Pages by ability:** the Admin page, People, Roles, Setup, Texting, health checks and AI access each need their own ability, so a Support user sees only their part. `Admins::link()` takes the ability a link needs. The `admin` gate still means "the app's own admin screens" (System Admin and Admin, not Support). MCP follows the `mcp.use` ability: System Admin always, others only if a role grants it.
## v1.24.0 - 2026-12-05

- **Roles can sit under other roles:** give the role model a `parent()` relation (a belongs-to over a nullable `parent_id`) and a role holds everything its parents grant, so a Babysitter under Staff has Staff's permissions plus its own. `HasRolePermissions` gains `effectivePermissions()`, `roleChain()` and `isOrInherits($key)`; `hasPermission()` uses them, and `HoldsRoles::permissions()` and `hasRole($key)` follow the chain (a member holding Babysitter also `hasRole('staff')`). Parents never gain what a child grants. A loop, or a chain deeper than ten, stops quietly. Without a `parent()` relation nothing changes, so existing apps are unaffected.

## v1.23.1 - 2026-12-05

- **The texting test listens for TEST only, and stops when it is answered:** through Switchboard, System â†’ Texting used to register a listener for *any* reply from the number for two days, and each test text added another. It now asks for the word TEST (any capitalisation) for as long as the test is remembered (3 hours), and ends that listener itself once the TEST reply arrives (`SwitchboardClient::endListener()`). Apps' own reply handlers (`Sms::onReply`) still listen for any reply, because they can't say in advance which words they want.

## v1.23.0 - 2026-12-04

- **System opens at once; the checks load after it:** `/admin/system` no longer waits for the health checks (the Switchboard one called out over HTTP and could hang the page). It renders, then fetches `/admin/system/checks` (JSON, route `foundation.admin.checks`) and fills in the banner and list, with a spinner and a "Try again" if the fetch fails. The Switchboard check now gives up after 4 seconds. System â†’ Texting loads its connection status the same way (`foundation.admin.texting.connection`).
- **System â†’ Setup:** keys and connections on a page instead of in the environment (`foundation.admin.setup`, `'admin' => ['setup_page' => true]`): the texting provider, Switchboard (address, token, callback secret), Twilio and the web push keys. A saved value wins over the environment and an empty box falls back to it, so existing env-based deploys are unchanged. Secrets are encrypted at rest and never shown again; one button forgets a group's saved values. Stored in the `SettingsStore` table. Apps add groups with `SystemSetup::group()`. Linked first on the System page.
- **One place for System admin:** documented and in the synced guidelines: the account area at the bottom of the sidebar, above Profile and Log out, admins only, in every app.

## v1.22.0 - 2026-12-04

- **The version line can show the git tag:** the Docker stub gains a `version` stage that runs `git describe --tags --always` over the build context's `.git`, so a tagged commit reads `v1.4.0` and later ones `v1.4.0-3-g3f2a91c` (the short commit when there is no tag), written to `/app/.version`, which `AppVersion` reads when `APP_VERSION` is empty. An explicit `APP_VERSION` build argument still wins. It needs `.git` in the build context: the `.dockerignore` stub no longer excludes it, and the vendor stage deletes it before the image is assembled. Without `.git` it is empty and the line falls back to the build time. Existing apps copy the three changes into their `deploy/Dockerfile` and `.dockerignore`.

## v1.21.1 - 2026-12-04

- **The version line no longer reads "unknown" in a Docker image built without `APP_VERSION`:** it falls back to when the assets were built ("built Dec 4 17:20", from Vite's manifest, which the image keeps), so a new deploy still reads differently from the last. For the commit, pass the build argument (`--build-arg APP_VERSION="$(git describe --tags --always)"`, or `APP_VERSION` for compose); the hover text also shows the build time.

## v1.21.0 - 2026-12-04

- **System â†’ Texting** (`/admin/system/texting`): a page for system admins to check that texting works out and in. It shows how texts are sent and whether that works, the callback address, and when the provider last called the app; then ask a number to agree (the usual double opt-in, no way around consent), send it a test text, and watch for its `TEST` reply, so one page proves both directions. Needs `admin.routes` and `sms.routes`; `foundation.sms.admin_page` / `admin_path`. `SmsSelfTest`, `SmsAdminController`.

## v1.20.1 - 2026-12-04

- A number that texted STOP is no longer sent a new opt-in request when the person ticks the box again (it was blocked at the carrier and never arrived); the app shows the START hint instead. Switching texts off in the app is unchanged: ticking the box again asks.

## v1.20.0 - 2026-12-04

- **Someone who texted STOP is told the way back:** `SmsConsent::optedOutByText()`, `Sms::restartInstruction()` and `<x-foundation::sms-restart />` ("text START to the number that texted you"). Before, an app showed "we sent a text, reply YES" to someone who could only come back by texting START.
- **Turning texts off in the app withdraws this app's agreement at Switchboard** (`DELETE /api/v1/consent`, `TracksConsent::consentRevoked()`), so ticking the box again asks and confirms again. STOP stays Switchboard's, per number. An install without the call answers 404/405 and is left alone.

## v1.19.1 - 2026-12-04

- Switchboard now keeps consent per app (and STOP per number), so a consent request it answers `agreed` means *this* app already has the person: the app confirms them at once instead of waiting for the reconcile run. Checked against a live Switchboard.

## v1.19.0 - 2026-12-04

Closing the gaps found in the Switchboard integration.

- **Opted out is opted out here at once:** a consent request Switchboard answers `opted_out` marks the person opted out locally (before, the app kept a pending record forever). `SwitchboardClient::requestConsent()` now returns Switchboard's answer, and there is `consentStatus()`.
- **`php artisan foundation:switchboard --reconcile`**, scheduled hourly while the driver is switchboard: confirms people Switchboard says agreed to this app, opts out people who opted out, and reports (never revokes) people confirmed here but not there. Catches YES/STOP webhooks Switchboard gave up retrying.
- **Unclaimed texts are passed on:** the webhook answer carries `claimed`. A text nobody in the app wanted (and a YES from someone who already agreed) is `claimed: false` and gets no reply, so a number shared by several apps can hand it to the next listener or the inbox. `Sms::wasClaimed()`.
- **`foundation.sms.brand` / `SMS_BRAND_NAME`:** every text and page names "{program} by {brand}", to match the company the A2P campaign is registered to.
- **Terms link in the opt-in text** (`Terms: <app>/sms-terms`) when texts go through Switchboard; `foundation.sms.terms_in_request` forces it on or off for any driver.
- Commented `SWITCHBOARD_*` lines in the Docker compose stub; a per-app setup checklist and the per-app-consent / per-number-STOP rules in the README.
- The contract for Switchboard is now per app: the opt-in request must be sent even when another app's people already agreed the number.

## v1.18.0 - 2026-12-04

- **Contacts sync to Switchboard, one way:** with `SMS_DRIVER=switchboard`, someone who agrees to texts is shared with Switchboard by name (`PUT /api/v1/contacts`) so its inbox shows a name instead of a bare number, and removed when they opt out or replace their number. Nothing flows back. `foundation.sms.switchboard.contact_fields` (default `['name']`; add `'email'` only if the privacy policy says so), a `smsContact()` hook on the person model, `ReceivesTexts::syncSmsContact()` (also runs on its own when name, email or number is saved), and a queued `SyncSwitchboardContact` job that checks consent when it runs.
- The opt-in disclosure gains "Your name and number are shared with the messaging service that delivers our texts." when texts go through Switchboard (`messages.disclosure_shared`).

## v1.17.0 - 2026-12-04

Texting through Switchboard.

- **`SMS_DRIVER=switchboard`:** texts go through a Switchboard install (the homelab's shared messaging service) instead of a messaging service of the app's own. The opt-in box, the confirmation page and link, the terms and the privacy policy stay the app's own, so people never see Switchboard. New: `Providers\SwitchboardProvider`, `SwitchboardClient`, `foundation.sms.switchboard` (`SWITCHBOARD_URL`, `SWITCHBOARD_TOKEN`, `SWITCHBOARD_CALLBACK_SECRET`), `php artisan foundation:switchboard [--sync]` and a **Switchboard** check in `foundation:doctor`. See "Texting through Switchboard" in the README, including what Switchboard's client API must offer (consent request with the app's own text and evidence, confirm on the app's page, consent-change webhooks, terms and privacy URLs).
- Providers can implement `Contracts\HandlesInboundEvents` (answer webhook requests that are not texts, before they are parsed) and `Contracts\TracksConsent` (told when someone confirms on the app's own page). `Sms::hasReplyHandlers()`.
- `Sms::requestConsent()` passes `kind` => `consent_request` and an `evidence` array (the words agreed to, confirm/terms/privacy URLs, IP, browser) in the options it hands the provider. Existing providers ignore them.

## v1.16.0 - 2026-12-02

- **`<x-foundation::nav-badge :count="..." />`:** a count pill for a menu item that needs action. Shows nothing at zero or when missing, "99+" past 99, a screen-reader label, tones `attention` (red, default), `accent` (`--foundation-accent`) and `neutral`. `count` may be a closure, so a menu only works out counts for items it shows, and a closure that throws counts as zero. Give a menu item a `'badge' => fn () => $thing->needsAction()->count()` and render the badge at the end of its link.

## v1.15.0 - 2026-12-02

Ask-first notification permission, and the bones to send and read notifications.

- **`<x-foundation::push-prompt />`:** explains in-app before the browser's permission prompt, which only appears after **Turn on**. **Not now** never touches the browser's permission (quiet 14 days, then 60, then never; **Don't ask again** stops at once), so a no can't become a permanent browser block. Ask at a good moment with `$dispatch('ask-notifications')`.
- **Notification page:** `foundation.notifications.routes` adds `/notifications` (the in-app list, mark read / all read / delete, per-kind switches, this device's push controls, a **Send a test** button), `<x-foundation::notification-bell />` (unread count) and `Notifications\TestNotification`. `foundation:install --notifications` adds the table; `foundation:doctor` checks it. A notification's `url()` is only followed when it is a same-site path.
- `<x-foundation::push-device>` explains how to unblock when the browser has blocked the site, and uses `<x-foundation::button>` instead of the app's `x-secondary-button`. `stubs/push/push.js` gains a `denied` state (re-copy it; older copies keep working without the blocked-state help).
- `HasNotificationPreferences::notificationKindLabels()` / `notificationKindLabel()` for the words beside each switch.

## v1.14.3 - 2026-12-01

- **Docker Caddyfile serves `/.well-known/`:** the dotfile rule (`path /.*`) also blocked it, so OAuth discovery (`/.well-known/oauth-authorization-server`, `oauth-protected-resource`), Let's Encrypt ACME challenges, OpenID discovery and `security.txt` returned 404. `.env`, `.git`, `.htaccess`, `/storage` and `/vendor` stay blocked. Apps pick it up on the next image build after `composer update` (the Dockerfile copies the Caddyfile from vendor); an app with its own copy of the rule needs the same change.

## v1.14.2 - 2026-12-01

- **SMS purpose names verification codes:** the default `foundation.sms.purpose` is now "account notices, reminders and sign-in verification codes". It shows in the opt-in box, the confirmation text and the legal pages, so one A2P 10DLC campaign that declares one-time passcodes can cover every app. Apps with their own `purpose` should add the codes too.

## v1.14.1 - 2026-11-30

- **Privacy policy:** the SMS section now states word for word "We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.", the sentence A2P 10DLC campaign review asks for. The existing wording stays after it.

## v1.14.0 - 2026-11-30

- **Toasts:** `<x-foundation::toasts />` (once in the layout, Alpine), `Support\Toast` (`make()`, `flash()` for the next page, `pending()`) and the `Support\Concerns\SendsToasts` trait for Livewire components (`$this->toast('Saved.')`). Tones success, error, warning and info, an optional link action, auto-dismiss that pauses on hover or focus, and `position` for apps with a bottom bar. From Tabletop Hub (buying from the shop). Opt-in: nothing shows until an app adds the component.

## v1.13.0 - 2026-11-30

- **Apps can answer text replies:** `Sms::onReply(fn (InboundMessage $message, SmsConsent $consent) => ?string)`. Handlers see texts from confirmed numbers only, after STOP and HELP; START/UNSTOP never reach them. The first non-null answer is the reply (`''` claims the text without replying). Before, YES from a confirmed number always got the "already confirmed" reply, so an app couldn't ask its own YES/NO questions. For Haven's shift offers.
- `InboundMessage::text()`: the trimmed body.

## v1.12.0 - 2026-11-30

- **https links behind any proxy:** when `APP_URL` is https, every generated link (pages, Vite CSS and JS, mail) is built from it (`URL::forceRootUrl` + `forceScheme`). Before, a proxy forwarding plain http with `TRUSTED_PROXIES` unset made Laravel write `http://` asset links, which browsers block, so pages showed with no CSS (found on Printshop's setup page). `foundation.url.force_app_url` / `FOUNDATION_FORCE_APP_URL=false` turns it off. Apps with their own copy (Printshop's `PublicUrl`) can delete it.
- `foundation:doctor` has an **HTTPS links** check: it warns when `APP_URL` is https, forcing is off and `TRUSTED_PROXIES` is empty.
- `<x-foundation::invite-card stacked>` keeps the QR code above the text in a narrow column on wide screens (the row layout switches at the `sm:` viewport width). The code wraps instead of overflowing. From Haven.

## v1.11.1 - 2026-11-29

- `<x-foundation::mcp-connect />`: long commands and config wrap instead of running off the right edge on phones.
- CHANGELOG v1.11.0: Printshop keeps the admins-only default.

## v1.11.0 - 2026-11-29

MCP becomes a system admin function by default, and admins get an AI access page.

- **Behaviour change:** `foundation.mcp.access` defaults to `'admins'`. Only system admins can call the MCP endpoint (others get `403 access_denied`), create personal tokens, or approve an AI app on the OAuth consent screen. Apps whose MCP tools are for everyone set `'mcp' => ['access' => 'users']` to keep the previous behaviour (Haven does; Printshop and Tabletop Hub chose admins only).
- **System Ã¢â€ â€™ AI access (MCP)** (`/admin/system/ai`, `foundation.admin.mcp`, on with `foundation.admin.routes`, off with `mcp.admin_page => false`): the server address, who can use it, OAuth status, connected apps, the admin's tokens, and copy-paste steps for Claude, Claude Code, ChatGPT, Codex CLI, Cursor, VS Code, Gemini CLI and other clients.
- `<x-foundation::mcp-connect />`: the same connection steps, for apps that offer MCP on their own page.
- `McpOAuth::access()`, `allows($user)`, `serverUrl()` and `adminPageEnabled()`. `foundation.mcp.url` overrides the address shown. `<x-foundation::access-tokens />` shows the real MCP address, and nothing at all for people who may not use MCP. The token routes are registered whenever the AI access page is on.

## v1.10.1 - 2026-11-29

From Tabletop Hub's live deploy.

- Dockerfile stub: the composer `vendor` stage now runs before `assets`, and `assets` copies the package views (and Laravel's pagination views) in before `npm run build`. `.dockerignore` keeps `vendor/` out of the build context, so Tailwind never saw the package views and left out classes only they use (the invite card's QR sizing, the admin pages). Apps with a copied `deploy/Dockerfile` should make the same change.

## v1.10.0 - 2026-11-29

One-time setup in the package, and the system admin screens redrawn.

- **Setup page** (`'setup' => ['routes' => true]`, off by default): creates the first account as a system admin through `Admins::grant()`, optionally asks for the site name and sign-up mode (`setup.site_name_key`, `setup.registration.*`, both SettingsStore keys), runs the app's own questions (`SetupWizard::section()`, `afterSetup()`), signs in and closes. Refused (404) for apps with `Admins::resolveUsing()`.
- **`Admins::grant()` / `Admins::revoke($user, $actor)`** and `CannotChangeAdmin`: one place for the rules (never the last admin, never your own rights, approve new admins). The System users page and `foundation:admin` use them.
- **System page redesign**: a health summary at the top (problems listed first), the app's screens as tappable rows, the install facts in a compact grid and the checks with problems first. The users page has avatars and a back link, and both pages match the app's look.
- **Components that take on the app's style**: `x-foundation::card`, `page-header`, `input`, `field`, `choice`, `setup-step`, `flash`, `page`. Each one uses the app's `x-card` / `x-page-header` / `x-text-input` when it has one. `--foundation-accent` sets the accent colour, and `foundation.ui.page_class` sets the width and padding.
- `RegistrationMode::description()`.

## v1.9.1 - 2026-11-29

From Printshop adopting v1.9.

- `/admin/system/users` rows stack the buttons under the name on phones, so names and emails aren't cut off.
- `<x-foundation::badge tone="brand|warning|neutral">` renders the app's own `x-badge` when it has one (neutral gray fallback, no more indigo). The users page uses it for "System admin" and "Waiting".
- `foundation.admin.users_link => false` hides the package's "Users and system admins" card on the System page, for apps that link their own users page there.

## v1.9.0 - 2026-11-29

System admin area and a version readout.

- `'admin' => ['routes' => true]` adds `/admin/system` (versions, environment, the `foundation:doctor` checks, links to the app's admin screens) and `/admin/system/users` (search, grant or remove system admin, approve waiting accounts). Both are behind the `admin` middleware. Apps add their own screens with `Admins::link($label, $routeOrUrl, $description)`.
- `php artisan foundation:admin {email} [--revoke] [--list]` grants or removes system admin from the command line. It keeps at least one admin.
- `foundation:install --admin` publishes an `add_is_admin_to_users_table` migration (tag `foundation-admin-migrations`) for apps without an admin column.
- `<x-foundation::version />` and `Support\AppVersion`: the app version comes from `APP_VERSION`, then the git checkout (branch@commit), then Composer's root reference. The foundation version is shown too. `foundation.version.app` is the config key.
- `Doctor::run(except: [...])`, `Admins::hasResolver()`, `Admins::model()` and `McpOAuth::resolveLayout()`.
- The Docker stubs take an `APP_VERSION` build arg.

## v1.8.1 - 2026-11-29

From Printshop adopting v1.8.

- `<x-foundation::button variant="primary|secondary">` renders the app's own `x-primary-button` / `x-secondary-button` when they exist (neutral fallback otherwise). The access-tokens, invite-card and OAuth consent screens use it, so their buttons match each app's theme.
- README adoption checklist: add the package views to Tailwind's content (or `@source`) so the components' classes compile.

## v1.8.0 - 2026-11-29

Join codes and the personal access tokens UI, extracted from Haven and Tabletop Hub (shared-candidate #2, and the tokens part of #4).

- `Invitations\Concerns\HasJoinCode` (a tenant trait over `invite_code` / `invites_enabled`), `Invitations\JoinCode` (generate, normalise, read a code out of a pasted link) and `Invitations\PendingInvite` (a session-held invite, redeemed after sign-up or login).
- `<x-foundation::invite-card>`: QR code, code and Share button, with the app's wording in the slot and its buttons in `actions`.
- `<x-foundation::access-tokens />` with `foundation.mcp.tokens.routes` (`POST`/`DELETE /access-tokens`): create read-only or read-and-write Sanctum tokens, show the plain token once, and revoke. It is plain Blade, so the package doesn't need Livewire.
- `bacon/bacon-qr-code` is a dev dependency for the tests. Apps still only get it as a suggestion.

## v1.7.1 - 2026-11-29

From Printshop adopting v1.7.

- `McpOAuth::tokenCan($user, $ability)`: one check for MCP tools that change data. A session user may do anything. An OAuth token needs `mcp:use`. A Sanctum token needs the ability. It replaces the copies in Haven's `HomesteadTool` and Printshop's `PrintshopTool`.
- `/admin/connected-apps` shows its own page title, so it has one in layouts without a `header` slot.

## v1.7.0 - 2026-11-29

MCP OAuth: Claude (claude.ai, desktop, mobile) can add a Sunlit app as a custom connector.

- `Foundation::mcp($path, Server::class)` for `routes/ai.php`: a laravel/mcp server behind `auth:sanctum` (personal access tokens keep working), plus the Passport guard, an `mcp:use` scope check and a per-user throttle when OAuth is on.
- `foundation.mcp.oauth` (env `MCP_OAUTH`, off by default): discovery documents (RFC 9728 / RFC 8414) through laravel/mcp, dynamic client registration (RFC 7591) limited to https or loopback redirect URIs, PKCE required (S256 only), 60-minute access tokens with 30-day rotating refresh tokens, per-IP rate limits, and a consent screen in the app's `guest-layout`.
- Discovery and OAuth URLs come from `APP_URL`, never from the proxied request.
- Connected apps: `<x-foundation::connected-apps />` and `/connected-apps` for each user, and `/admin/connected-apps` for admins (disconnect a person, or block a client everywhere). `McpOAuth::connections()`, `revoke()` and `revokeClient()` are public.
- `foundation:install --mcp-oauth` publishes Passport's migrations and keys. Docker gets `fdn_passport_keys`, and `foundation:doctor` adds "MCP OAuth" and "MCP OAuth discovery" checks.
- laravel/passport and laravel/mcp are suggested, not required.

## v1.6.0 - 2026-11-29

Site extensions for single-site apps (first used by Printshop).

- `Extensions\SiteExtensionManager`: install-wide modules and plugins. It enables and disables them with dependency checks both ways, handles typed settings and calls `enabled()` after each enable. State is stored in the `SettingsStore` (`extensions.{key}`). Extensions start off; override `enabledByDefault()` to change that.
- `HookRegistry::resolveUnscopedUsing()`: an extension's listeners run for hooks called without a scope while it is enabled. Existing scoped behaviour is unchanged.
- `foundation.extension:{key}` middleware: 404 while the site extension is disabled.
- `HookRegistry` and `SiteExtensionManager` are bound as singletons when the app has not bound them.

## v1.5.1 - 2026-11-29

- Claude files: `main` is the only release branch. The workflow rule no longer says to merge into `master`, and the shared-services sibling table lists LabMan and Playmark on `main` (their `master` branches were renamed or deleted).

## v1.5.0 - 2026-11-29

Notifications and web push, extracted from Tabletop Hub (closes shared-candidate #3).

- `Notifications\AppNotification`: an abstract notification (`kind`, `title`, `body`, `url`) that is stored for the in-app list and pushed to subscribed devices. It respects per-kind and push switches, and `channels()` is overridable.
- `Notifications\Concerns\HasNotificationPreferences`: `wantsNotification()`, `wantsPush()`, `setNotificationPreferences()` over a JSON `notification_preferences` column.
- `foundation.push.routes`: `POST`/`DELETE /push/subscriptions` (`push.subscribe`, `push.unsubscribe`) behind web + auth.
- `<x-foundation::push-device />`: the "this device" on/off controls.
- `foundation:install --push`: copies `public/sw.js` and `resources/js/push.js`, and publishes the `notification_preferences` migration (tag `foundation-push-migrations`).
- `foundation:doctor` checks for VAPID keys when push is on.
- `laravel-notification-channels/webpush` is suggested, not required.

## v1.4.0 - 2026-11-29

Tenancy kit, extracted from Haven and Tabletop Hub (closes shared-candidate #1).

- `Tenancy\PermissionRegistry`: permissions, role templates and default grants, with `assignToExtension()`/`extensionOf()` so an extension's permissions only apply where it is enabled.
- `Extensions\Extension`: base class for a module or plugin.
- `Extensions\ExtensionManager`: abstract manager for per-tenant extensions. It covers install, enable and disable with dependency checks both ways, default permissions for system roles on the first enable, an enabled cache, and typed per-tenant settings checked against each setting's scope permission. Seams: `registering()`, `guardEnable()`, `afterEnabling()`, `changed()`, `grantDefaults()`, `allows()`, `settingPermission()`, `hooksFor()`.
- `Extensions\ExtensionException`, with `$noun`/`$tenantNoun` for the app's wording.
- `SettingDefinition`: `defaultScope()` for subclasses (an app enum), an optional `section`, and a `members()` setting type (`SettingType::Members`, a list of user ids). Existing calls behave as before.
- Traits: `Tenancy\Concerns\ResolvesMemberPermissions` (tenant `allows()`), `HoldsRoles` (member) and `HasRolePermissions` (role).
- Text messages: `Sms\Concerns\ReceivesTexts` for the User model (`smsConsent()`, `wantsText()`, `routeNotificationForSms()`), and `foundation:install --sms` now also publishes a `users.phone` migration (tag `foundation-sms-user-migrations`).

## v1.3.0 - 2026-11-28

- Text messages: `Sms\Sms` with double opt-in consent (`SmsConsent`, `sms_consents` table via `foundation:install --sms`). It covers self sign-up and numbers added by someone else, STOP/START/HELP keywords, confirm-by-link pages, and an evidence log. `SmsConsentChanged` fires on every change.
- Providers sit behind `Sms\Contracts\SmsProvider` (`log`, `twilio`, `gateway`) and are extensible through `SmsManager::extend()`. Twilio webhooks are signature-checked, and Twilio can send through a Messaging Service.
- `Sms\SmsChannel` notification channel; it skips numbers that haven't confirmed.
- A generic privacy policy and SMS terms at `/privacy` and `/sms-terms`, plus the `<x-foundation::sms-disclosure />` checkbox wording. Views publish with the `foundation-views` tag.
- Everything new is off until an app sets `foundation.sms.routes` / `foundation.legal.routes`.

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
