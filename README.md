# sunlitlabs/foundation

The shared baseline for Sunlit Labs Laravel apps. Code, Docker runtime and Claude Code guidance that more than one app needs live here once. Each app requires the package, so a fix released here reaches all of them on their next `composer update`. Dependabot opens that update as a pull request daily.

**Used by:** [Haven](https://github.com/sunlitlabs/haven), [Tabletop Hub](https://github.com/sunlitlabs/tabletop-hub), [Delve](https://github.com/sunlitlabs/delve), [Switchboard](https://github.com/sunlitlabs/switchboard), [Printshop](https://github.com/sunlitlabs/printshop), [LabMan](https://github.com/sunlitlabs/labman), [Playmark](https://github.com/sunlitlabs/youtube-manager). New apps start from [sunlitlabs/laravel-starter](https://github.com/sunlitlabs/laravel-starter).

Requires PHP 8.2+ and Laravel 12 or 13. Its only runtime dependencies are Laravel's own components. QR codes optionally use `bacon/bacon-qr-code`.

## What's inside

| Area | What you get |
|---|---|
| **Site admins** | `Admins` (boolean column, default `is_admin`, or a custom resolver), the `admin` gate, the `admin` middleware (404 for non-admins), the `HasAdminFlag` trait (`$user->isAdmin()`), `isLast()` to protect the last admin, an opt-in system admin area (versions, health checks, who is an admin) and `php artisan foundation:admin` (see [Admin area](#admin-area-roles-and-version-readout)) |
| **Version readout** | `<x-foundation::version />`: which build of the app and of foundation is running |
| **First-run setup** | `SetupState` + the `foundation.setup` middleware: every page redirects to `/setup` until an admin exists. Completion is cached forever once true and never cached while false. An optional setup page (`setup.routes`) creates the first system admin, and apps add questions with `SetupWizard`. |
| **Settings** | `SettingsStore`: an install-wide key/value table (JSON or raw values), config defaults, per-process and cache memoisation, and `flush()` for long-running loops |
| **Extensions** | `HookRegistry`, `ExtensionHooks` and `SettingDefinition`: filter/action hooks for per-tenant modules and plugins, which run only where the extension is enabled (Haven's modules, Tabletop Hub's plugins) |
| **Site extensions** | `SiteExtensionManager` and the `foundation.extension` middleware: install-wide modules for single-site apps (see [Site extensions](#site-extensions-single-site-apps)) |
| **Tenancy kit** | `PermissionRegistry`, the `Extension` base and `ExtensionManager` (enable/disable, dependencies, default permissions, typed per-tenant settings), and member/role/tenant traits (see [Tenancy kit](#tenancy-kit-members-roles-and-per-tenant-extensions)) |
| **Registration** | the `RegistrationMode` enum (open / approval / invite / closed; defaults to invite only), `Registration` (site name, sign-up mode, `open()`, `approvalRequired()`), the `HasApproval` trait and the Admin → Site page (see [Site name, sign-up and approval](#site-name-sign-up-and-approval)) |
| **HTTP** | the `foundation.headers` middleware (CSP, frame, referrer, nosniff) and `Foundation::trustProxies()` reading `TRUSTED_PROXIES` |
| **QR codes** | `Support\QrCode::svg($url)` |
| **Times and timezones** | UTC for storage and exchange (`Support\Utc::iso()`, a doctor check), `Support\Timezone::current()`, the `HasTimezone` trait, `<x-foundation::time>` and `@foundationTime` (`Support\Time`) with `<x-foundation::time-script />`, `<x-foundation::timezone-detect />`, `<x-foundation::timezone-setting />` (see [Times and timezones](#times-and-timezones)) |
| **Relative time** | `Support\RelativeTime::describe()` and `FoundationTime.relative()`: "5 minutes ago", the same words in PHP and the browser (see [Relative time](#relative-time-5-minutes-ago)) |
| **Toasts** | `<x-foundation::toasts />` once in the layout, `SendsToasts` for Livewire (`$this->toast('Saved.')`) and `Toast::flash()` before a redirect (see [Toasts](#toasts)) |
| **Unsaved changes** | `<x-foundation::unsaved-changes />` once in the layout, `x-unsaved` on each form or editor, `GuardsUnsavedChanges` (`$this->markSaved()`) for Livewire: leaving with unsaved input asks first (see [Unsaved changes](#unsaved-changes)) |
| **Join codes and invites** | `HasJoinCode` for tenants, `Invitations\JoinCode`, `Invitations\PendingInvite` (an invite that waits through sign-up), `<x-foundation::invite-card>` (see [Join codes and invites](#join-codes-and-invites)) |
| **Text messages** | `Sms\Sms`: double opt-in consent, STOP/HELP keywords, confirm links, swappable providers (log, Twilio, carrier gateway), a notification channel (see [Text messages](#text-messages-sms-with-consent)) |
| **Notifications** | `AppNotification` (in-app list + web push, per-kind user switches), `HasNotificationPreferences`, the push subscription routes, a service worker and `<x-foundation::push-device />` (see [Notifications and web push](#notifications-and-web-push)) |
| **MCP + OAuth** | `Foundation::mcp()` for `routes/ai.php` (Sanctum tokens, plus opt-in OAuth 2.1 on Passport so Claude can add the app as a custom connector), a consent screen, and connected-apps pages for users and admins, and `<x-foundation::access-tokens />` for personal tokens (see [MCP servers and OAuth](#mcp-servers-and-oauth-connect-from-claude)) |
| **AI** | `Ai\Ai`: one call for Anthropic, OpenAI or Google Gemini (text, images and PDFs in; text or shaped data out), keys and model chosen on Admin → AI providers, monthly and rate limits, usage and estimated cost, a test fake. Off until turned on (see [AI](#ai)) |
| **Legal pages** | a generic privacy policy and SMS terms at `/privacy` and `/sms-terms` |
| **Health** | `php artisan foundation:doctor [--json]`, with checks apps can extend (also shown on the System page) |
| **Docker** | `docker/lib.sh` entrypoint steps (data volume, generated APP_KEY, SQLite, migrations, caches, supervised queue worker and scheduler, VAPID keys, FrankenPHP), plus a shared Caddyfile and php.ini |
| **Claude Code** | `php artisan foundation:sync` keeps a short managed block in `CLAUDE.md` (workflow, conventions, design, pointers to the skills) and cuts the Laravel Boost sections it replaces (`foundation.claude.trim_boost`), the `sunlit-foundation`, `shared-services`, `feature-tracker` and `windows-dev-machine` skills, and the Boost MCP entry in `.mcp.json` |
| **Feature tracker** | a prompt for a claude.ai artifact where you add features and sub-features and Claude writes progress (see [Feature tracker](#feature-tracker)) |

## Installing in an app

```jsonc
// composer.json
"repositories": [
    { "type": "vcs", "url": "https://github.com/sunlitlabs/foundation" }
],
"require": {
    "sunlitlabs/foundation": "^1.0"
}
```

```bash
composer update sunlitlabs/foundation
php artisan foundation:install            # composer hook, Dependabot, Claude files
php artisan foundation:install --config   # also config/foundation.php (keep only the keys you change: it deep-merges)
php artisan foundation:install --docker   # also deploy/Dockerfile, deploy/entrypoint.sh, docker-compose.yml
php artisan foundation:install --settings # also the settings table migration
php artisan foundation:install --sms      # also the sms_consents table migration
```

`foundation:install` never overwrites a file that already exists. It adds `@php artisan foundation:sync --ansi` to `post-update-cmd`, so every `composer update` refreshes the Claude files.

### Adopting in an existing app

Swap one piece at a time and keep the app's tests green:

- **Admins**: set `foundation.admin.column` to the existing column (`is_super_admin`), or call `app(Admins::class)->resolveUsing(...)` for role columns. Replace the app's own admin middleware with `admin`.
- **Setup**: replace the app's redirect middleware with `foundation.setup`. Point `foundation.setup.path` at the wizard and give the cache key the app already uses.
- **Settings**: point `foundation.settings.table`, the columns, `encoding` and `timestamps` at the existing table. No data migration is needed. Keep a thin app class with typed helpers (`title()`, `registrationMode()`) that reads from `SettingsStore`.
- **Hooks**: make the app's registry `extends \Sunlit\Foundation\Extensions\HookRegistry {}` and its hooks slice `extends ExtensionHooks {}`. Call sites don't change.
- **Docker**: source `lib.sh` in the entrypoint, and copy the Caddyfile and php.ini from `vendor/sunlitlabs/foundation/docker/` in the Dockerfile's runtime stage.

### Checklist for an adopting app

- `composer.json` has the `vcs` repository, `"sunlitlabs/foundation": "^1.1"`, and `@php artisan foundation:sync --ansi` in `post-update-cmd`. `.github/dependabot.yml` watches composer.
- `CLAUDE.md` starts with an app section (what the app is, its default branch, how to run its tests), followed by the managed block. App rules stay outside the block.
- The README says the app is built on sunlitlabs/foundation, and so does the GitHub description.
- Nothing in the app duplicates the "What's inside" table. Leftovers are deleted or logged as shared candidates.
- `php artisan foundation:sync --check` passes (CI can run it), and `foundation:doctor` is clean in the Docker image.
- Tailwind scans the package's views, so the classes its components use get compiled. Add `'./vendor/sunlitlabs/foundation/resources/views/**/*.blade.php'` to `content` in `tailwind.config.js` (Tailwind 3), or `@source '../../vendor/sunlitlabs/foundation/resources/views';` to `app.css` (Tailwind 4).
- Package screens render the app's own `x-primary-button` / `x-secondary-button` (Breeze names) when they exist, through `<x-foundation::button>`, so they pick up the app's theme. Without them they fall back to neutral gray buttons.

## Docker

```sh
#!/bin/sh
set -eu
FDN_NAME=myapp
. /app/vendor/sunlitlabs/foundation/docker/lib.sh

fdn_boot            # storage tree in /data, APP_KEY (generated once into /data/app.key), SQLite file, migrate
fdn_warn_app_url    # warn when APP_URL is unset (links in notifications)
fdn_optimize        # config/route/view/event caches; failures only warn
fdn_vapid_keys      # optional: web push keys generated once into /data/vapid.env
fdn_passport_keys   # optional: MCP OAuth keys generated once into storage (after fdn_boot)
fdn_queue_worker    # supervised queue:work (skipped when QUEUE_CONNECTION=sync)
fdn_scheduler       # supervised schedule:work
fdn_supervise monitor php artisan myapp:monitor   # any other resident process
fdn_serve           # exec FrankenPHP; keep last
```

To run Artisan inside a running container with the server's environment, including the generated APP_KEY (a plain `docker exec … php artisan` doesn't see it):

```sh
docker exec <container> sh /app/vendor/sunlitlabs/foundation/docker/artisan foundation:doctor
```

Everything persistent lives in `/data` (`APP_DATA_DIR`), the image runs as a non-root user, and `/up` is the health check. See `stubs/docker/` for the full Dockerfile, with `assets`, `vendor`, `test` and `runtime` stages.

### While an app is updating

Both parts arrive with `composer update` and an image rebuild; no app code changes, and an app's own Caddyfile makes no difference.

- **While the container boots** (from `fdn_prepare_storage`, part of `fdn_boot`, until `fdn_serve`), port 8080 answers everything with a self-refreshing "Updating" page and status 503, so `/up` is not healthy yet. A failed migration still stops the container. `FDN_UPDATING_PAGE=0` turns it off; `FDN_UPDATING_ADDRESS` (default `:8080`) is for an app that serves on another port. It needs an entrypoint that uses `docker/lib.sh` and ends in `fdn_serve`.
- **Open pages** of the `web` group get a small script. When a Livewire or `fetch` request gets 502, 503, 504 or no answer, it shows "Updating, reconnecting…" instead of Livewire's error modal, keeps what was typed, and clears once `/up` answers. A `wire:navigate` visit waits and then completes. Nothing is reloaded, and a failed action is not sent again: press the button once the notice is gone. Other errors (500, 4xx) behave as before. Change it under `foundation.updating` (`enabled`, `health_path`, `message`). Not covered: plain form posts and links, which load a whole page, and `XMLHttpRequest` (axios).

Neither helps while **no container is listening** (the old one stopped, the new one not up yet), or while a proxy that only routes to healthy containers has none. Then only the proxy can answer, and it shows a bare 502. Two ways to close that gap follow. **`composer update` does neither**: both are changes on the proxy or the host.

#### A page on Nginx Proxy Manager

[`docker/npm-updating-page/`](docker/npm-updating-page/) replaces NPM's own 502 and 504 with a "Back shortly" page that retries every 10 seconds. The downtime stays; only what people see changes.

On each NPM (inside its container, `/data` is its volume):

1. Copy `__updating.html`, then `server_proxy.conf`, to `/data/nginx/custom/`. If a `server_proxy.conf` is already there, add the lines to it instead.
2. Run `nginx -t`. A broken file here can break every host on that NPM, so go on only if it passes.
3. Run `nginx -s reload`.

To undo, delete the two files (or just the added lines), then `nginx -t` and reload.

Trade-offs:

- The status is 503 with `Retry-After: 10` and `Cache-Control: no-store`, so API, webhook and health clients still see a failure. They get HTML with it.
- It applies to **every host** on that NPM, admin pages, APIs and non-foundation apps included.
- It also shows in real outages, and after a request that runs past NPM's 90 s timeout, so it says "may be updating".
- A form being submitted at that moment is lost: the page reloads with a GET.
- An app's own 502, 503 and 504 (the boot page included) pass through unchanged.

Tested with `docker/npm-updating-page/test.sh` against stock nginx. **Not tested** on a real NPM, behind Cloudflare, or through two NPMs.

#### Rolling updates (Coolify)

A rolling update starts the new container before stopping the old one, so there is no gap. Coolify cannot roll an app with **any** of: a port published on the host, a consistent or custom container name, a custom IP, or Docker Compose (services included). See [Coolify's rolling updates](https://coolify.io/docs/knowledge-base/rolling-updates). Without a host port and fixed name, the proxy needs another route to the container (for example Coolify's own proxy).

It also needs a **health check** that fails until the app can serve, or a started container counts as ready. The stub Dockerfile's `HEALTHCHECK` on `/up` already fails on the boot page's 503.

With SQLite, old and new run on one volume for a moment. Check first:

- **Locking:** needs a local volume (not NFS), WAL and a busy timeout, or expect "database is locked".
- **Migrations** run at boot while the old code is still serving, so each must work with the previous release.
- **Queue workers and the scheduler** run twice during the overlap.

## Text messages (SMS) with consent

`Sunlit\Foundation\Sms\Sms` sends texts with double opt-in built in, so an app can pass carrier (A2P 10DLC) review:

- **Nothing is sent to a number until its owner confirms**, by replying YES or tapping the link in the one confirmation text. `send()` returns false for anyone else.
- **Self sign-up** (`ConsentSource::Registration` / `Profile`): an unchecked, optional checkbox beside `<x-foundation::sms-disclosure />`. The disclosure, IP and browser are stored as evidence.
- **Added by someone else** (`ConsentSource::Invited`, with `inviter:`): one text says who added the number and why, and nothing follows unless they agree. A number that ever replied STOP is never re-invited.
- **Keywords**: STOP (and synonyms) opts out, START or YES confirms, HELP answers. Twilio answers STOP/START/HELP itself, so the app only records them there.
- **Evidence**: each `SmsConsent` row keeps the status, source, owner (any model), who requested it, the words agreed to, and a dated log. `SmsConsentChanged` fires on every change.
- **Providers are swappable**: `log` (default), `twilio` (Messaging Service or number, signed webhooks), `gateway` (free carrier email-to-text; link confirmation only). Add one with `app(SmsManager::class)->extend('name', fn () => new MyProvider)` implementing `Contracts\SmsProvider`. Nothing outside the provider knows which service is in use.
- **Notifications**: `via()` returns `Sunlit\Foundation\Sms\SmsChannel::class`; the notifiable's `routeNotificationForSms()` returns a phone (or `['phone' => ..., 'gateway' => ...]`).

```php
$sms->requestConsent($request->phone, ConsentSource::Registration, owner: $user);
$sms->requestConsent($staff->phone, ConsentSource::Invited, owner: $staff, requestedBy: $manager, inviter: $manager->name);
$sms->send($phone, 'Pickup moved to Friday.');   // only if confirmed
$sms->optOut($phone, 'web');                     // a "texts off" switch
```

**Answering replies.** To ask people questions by text ("Reply YES 12 to take the shift"), register a handler, for example in a service provider's `boot()`. It sees texts from confirmed numbers only, after STOP and HELP are handled, and START/UNSTOP never reach it. Return the reply text, `''` to claim the text without replying, or `null` to pass to the next handler (and finally to foundation's own YES/"already confirmed" reply). `$message->from` is E.164, `text()` is the trimmed body, and `keyword()` is the first word in capitals.

```php
app(Sms::class)->onReply(function (InboundMessage $message, SmsConsent $consent): ?string {
    if (! in_array($message->keyword(), ['YES', 'NO'], true)) {
        return null;
    }
    // find the open offer for $consent->owner, accept or decline it...
    return 'Thanks, you have the 9am shift.';
});
```

Give the User model `use Sunlit\Foundation\Sms\Concerns\ReceivesTexts;` (with `phone` fillable). It adds `smsConsent()`, `wantsText()` and `routeNotificationForSms()`, reading the `phone` column (set `$smsPhoneColumn` to use another).

Set up: `php artisan foundation:install --sms` (publishes the `sms_consents` and `users.phone` migrations), then in `config/foundation.php` set `'sms' => ['routes' => true]` and point the provider's incoming-message webhook at `POST /sms/inbound`. Env: `SMS_DRIVER`, `TWILIO_SID`, `TWILIO_TOKEN`, `TWILIO_MESSAGING_SERVICE_SID` (or `TWILIO_FROM`), `SMS_PROGRAM_NAME`. Every message's wording is in `foundation.sms.messages`.

**Checking that texting works: Admin → Texting.** With `admin.routes` and `sms.routes` on, system admins get a **Texting** page (`/admin/system/texting`, linked from the System page). It shows how texts are sent and whether that is working (for Switchboard, the same check as `foundation:doctor`), the address the provider should call, and when the provider last called the app (a reply or a consent change), so "is anything arriving at all?" has an answer. Then a three-step test with a number: it must **agree** first (the page sends the same double opt-in request as everywhere else; there is no way around consent), a **test text** goes out, and the owner replies `TEST`: the page watches for it and shows when the reply arrived, so you know texting works both ways. A number that texted STOP is shown the way back instead. `foundation.sms.admin_page` turns it off, `admin_path` moves it, and the two test texts are `messages.selftest_out` / `selftest_reply`.

### Texting through Switchboard

Switchboard is the homelab's shared messaging service: it owns the number, and apps send and receive through it instead of holding a messaging service each. Set `SMS_DRIVER=switchboard` and the rest of this section is all an app does. Everything else (`Sms::requestConsent()`, `send()`, `onReply()`, the opt-in checkbox, the confirmation page, `/sms-terms` and `/privacy`) is unchanged, and **people never see Switchboard**: every text opens with the app's own name, its confirmation link is on the app's own site, and the terms and privacy pages are the app's own.

```
SMS_DRIVER=switchboard
SWITCHBOARD_URL=https://switchboard.example.test
SWITCHBOARD_TOKEN=sb_...             # this app's client token (an admin makes it in Switchboard, Apps)
SWITCHBOARD_CALLBACK_SECRET=...      # the secret Switchboard signs its webhooks to this app with
```

Also set `'sms' => ['routes' => true]` and `'legal' => ['routes' => true]` in `config/foundation.php` (and fill in `legal.company` and `legal.contact_email`, `sms.program` and `sms.purpose`, as for any app), then run `php artisan foundation:install --sms` and migrate. In Switchboard an admin sets the app's callback URL to `https://your-app.example.test/sms/inbound` and its callback secret. `php artisan foundation:switchboard` checks the connection and prints that URL; `--sync` sends Switchboard the app's name, purpose, site, terms and privacy URLs. `foundation:doctor` has a **Switchboard** check.

How it works:

- **Consent stays the app's.** The person ticks the app's own box and gets a text in the app's words with the app's own confirm link (`/sms/confirm/{token}`); the app keeps the evidence. The request goes to Switchboard as a consent request (`POST /api/v1/consent`) carrying that text and the evidence (the words agreed to, confirm, terms and privacy URLs, IP, browser). A YES reply, or a tap on the app's confirm page, makes them agreed both in the app and in Switchboard. `Sms::send()` still texts only people who agreed *in this app*, so one app's opt-in never lets another app text them.
- **Out:** each text is `POST /api/v1/messages` with the app's token. With `Sms::onReply()` handlers registered, the text also asks Switchboard to route that number's replies to the app for `listen_ttl_seconds` (48 hours); pass `['listen' => false]` to skip or an array for your own listener, and `['reference' => ...]` to get it back with the reply.
- **In:** Switchboard posts replies the app is listening for, and consent changes, to `POST /sms/inbound` with `X-Switchboard-Signature: sha256=<HMAC of the body with the callback secret>`. A reply is handled like any text (`onReply()` handlers run for people who agreed) and the answer is sent back as a message. STOP, START and HELP belong to Switchboard: the app is only told someone opted out, which updates its own record. Unsigned requests are refused, and so are all of them while the callback secret is empty.

- **Contacts go one way, app to Switchboard.** When someone agrees to texts, the app tells Switchboard their name next to their number (`PUT /api/v1/contacts`), so its inbox shows "Ann Example" instead of a bare number; when they opt out, or replace their number, the app takes it back (`DELETE /api/v1/contacts`). Only people who agreed are shared, and Switchboard never sends contacts back. A queued job does it (`SyncSwitchboardContact`) and checks the person's consent when it runs. Add `ReceivesTexts` to the User model and it also follows name, email and number changes (`syncSmsContact()` if you change them some other way). The name is the model's `name`; shape it, or add the email, with a `smsContact()` method and `foundation.sms.switchboard.contact_fields`. The opt-in disclosure gets one extra sentence saying the name and number are shared with the messaging service (`messages.disclosure_shared`), which the privacy page already covers as the provider that delivers the texts.

- **Consent is per app, opt-out is per number.** Twilio ties consent to the business that collected it and does not let it be transferred, so each app asks for and records its own. Someone who agreed to Haven still gets Tabletop Hub's own confirmation when they sign up there; STOP, though, stops the whole number, for every app. A number that opted out is opted out here at once (Switchboard's answer to the consent request says so), and `php artisan foundation:switchboard --reconcile` (scheduled hourly on its own while the driver is switchboard, so the app needs the scheduler running) catches a YES or STOP whose webhook was lost: Switchboard retries a few times and gives up. It only confirms people Switchboard says agreed to *this* app and opts out people who opted out; a person this app has as confirmed that Switchboard does not is reported and left alone.
- **STOP, and turning texts off in the app.** Someone who texted STOP can only be texted again after they text START to the number, whatever the app's checkbox says, so the app should say so: `$consent->optedOutByText()` is true for them, and `<x-foundation::sms-restart />` renders "You replied STOP, so no texts can be sent. To turn them back on, text START to the number that texted you." (`messages.restart`). Turning texts off in the app is different: foundation withdraws only this app's agreement at Switchboard (`DELETE /api/v1/consent`), so ticking the box again asks, and the person confirms again, instead of the old yes quietly counting.
- **Shared number, several apps listening.** Switchboard hands a reply to one app (the newest listener). An app answers with `{"ok": true, "claimed": false}` when nobody in it wanted the text (no `onReply()` handler took it, and it was not a STOP, HELP or sign-up YES), so Switchboard can pass it to the next listener or the inbox. Put an offer number in anything people answer ("Reply YES 12"), so the reply names what it is for.
- **Registered brand.** Carriers compare the opt-in pages with the brand the A2P campaign is registered to. Set `SMS_BRAND_NAME="Sunlit Labs"` and every text and page reads "Haven by Sunlit Labs"; no doubling if the name already says it.
- **Terms link.** The opt-in text ends with `Terms: <the app's /sms-terms>` when texts go through Switchboard (`foundation.sms.terms_in_request` forces it on or off for any driver).
- **STOP, START and HELP replies.** Twilio can answer these itself with one message for the whole number, which cannot carry each app's name. That is Switchboard's and the Twilio account's to settle (Switchboard answering them itself in the asking app's name, or the Twilio opt-out messages naming the brand); the app only records the result.

Setup checklist per app: an admin makes the app in Switchboard (Apps) and copies the token and callback secret; the app's `.env` gets `SMS_DRIVER`, `SWITCHBOARD_URL`, `SWITCHBOARD_TOKEN`, `SWITCHBOARD_CALLBACK_SECRET` (commented lines are in the Docker compose stub); Switchboard's callback URL for the app is `{APP_URL}/sms/inbound`, which `foundation:switchboard` prints; the app and Switchboard must each reach the other's URL on your network; a queue worker and the scheduler run (contact sync and reconcile); `php artisan foundation:switchboard --sync`; then `foundation:doctor`.

What Switchboard's client API needs for this (the contract an install must meet before an app can use it end to end):

| Call | Meaning |
|---|---|
| `POST /api/v1/consent` with `to`, `body`, `evidence` | Send exactly `body` as the opt-in request, from the app, to an address that has not agreed *to this app* (even if another app's people already agreed it) and has not opted out, and record `evidence` (and the app) on the pending consent. Answers 202 `requested` (also when another app's people agreed the number), 200 `opted_out` (the number said STOP: the app opts them out at once) or 200 `agreed` (this app already has them: the app confirms them at once). The reply YES then agrees them for the app that asked. |
| `DELETE /api/v1/consent` with `to` | The person turned texts off in this app: mark only this app's agreement withdrawn (not STOP, which is per number); the person can ask again later. 200 whether or not there was one. Older installs answering 404 or 405 are tolerated. |
| `GET /api/v1/consent?to=` | `{status: agreed\|pending\|opted_out\|none, since, via, asked_by_you}` for this app: `agreed` means agreed to this app. Used by `--reconcile`. |
| `POST /api/v1/consent/confirm` with `to`, `via`, `evidence` | The person confirmed on the app's own page: mark them agreed, only when this app asked them. No text is sent; the app sends its own welcome as an ordinary message. |
| Webhook `{"type": "consent", "status": "agreed" or "opted_out", "address": "sms:+1...", "via": "sms"}` | Posted to the apps that asked or texted that address when they reply YES or STOP at the number. Replies keep the shape `{"message": {"address", "body", ...}}`. The app answers 200 `{"ok": true, "claimed": false}` for a reply nobody in it wanted: pass it to the next listener or the inbox. |
| `PUT /api/v1/contacts` with `address`, `name`, optional `email`; `DELETE /api/v1/contacts` with `address` | The app's name for an address, kept per app (the inbox can show "Ann Example (Haven)"). One way: nothing in Switchboard writes back to an app. Deleting removes only what that app shared; the consent history stays. |
| `PATCH /api/v1/client` with `program_name`, `purpose`, `site_url`, `terms_url`, `privacy_url` | How the app is presented. `GET /api/v1/client` echoes what it kept. |

## Tenancy kit: members, roles and per-tenant extensions

For apps where people belong to groups (a homestead, a campaign, a team) and each group turns modules or plugins on for itself. Haven and Tabletop Hub run on it.

| Piece | What it does |
|---|---|
| `Tenancy\PermissionRegistry` | Bind as a singleton. Core code and extensions `register()` permissions with the role templates that get them by default, and `registerRoleTemplate()`. `coreDefaultsFor($role)` seeds a new tenant's system roles; `extensionOf($permission)` says which extension owns one. |
| `Extensions\Extension` | Base class for a module or plugin: `key()`, `name()`, `dependencies()`, `permissions()`, `settings()`, `boot()`, `routes()`, `hooks()`. Add a public `enabled($tenant)` for per-tenant setup; it runs after each enable. |
| `Extensions\ExtensionManager` | Subclass it, set `$model` (the pivot model), `$tenantColumn`, `$keyColumn` and `$exception`, and bind it as a singleton. It handles `register()`, `enable()`/`disable()` with dependency checks both ways, granting an extension's default permissions to system roles **the first time** it is enabled, `isEnabled()`/`enabled()`, and typed per-tenant `settings()`/`updateSettings()` checked against each setting's scope permission. Seams: `registering()`, `guardEnable()`, `afterEnabling()`, `changed()`, `grantDefaults()`, `allows()`, `settingPermission()`. |
| `Extensions\ExtensionException` | Subclass with `$noun = 'Module'` and `$tenantNoun = 'homestead'` to keep the app's wording. |
| `Extensions\SettingDefinition` | Typed settings (boolean, integer, text, select, members) with an optional `section`. Subclass and override `defaultScope()` to return your scope enum; an enum with a `permission()` method names the permission needed to change the setting. |
| `Tenancy\Concerns\ResolvesMemberPermissions` | `allows($user, $permission)` for the tenant model: an extension's permissions are held by nobody while it is disabled; otherwise admins hold everything and members hold what their roles grant. The model provides `memberFor($user)` and `extensionManager()`. |
| `Tenancy\Concerns\HoldsRoles` / `HasRolePermissions` | `hasRole()`, `permissions()` and `hasPermission()` for the member model (roles add up), and `hasPermission()` for the role model (array-cast `permissions`). |

The pivot table holds one row per tenant and extension: the tenant id, the key, `enabled` and a nullable JSON `settings`, unique on tenant id + key. An app's own subclass must declare a constructor that type-hints its app `HookRegistry` subclass, so the container hands it the same singleton the rest of the app uses:

```php
final class ModuleManager extends ExtensionManager
{
    protected string $model = HomesteadModule::class;
    protected string $tenantColumn = 'homestead_id';
    protected string $keyColumn = 'module_key';
    protected string $exception = ModuleException::class;

    public function __construct(PermissionRegistry $permissions, HookRegistry $hooks)
    {
        parent::__construct($permissions, $hooks);
    }
}
```

## Site extensions (single-site apps)

Apps without tenants (Printshop, LabMan) use `Extensions\SiteExtensionManager`: the same `Extension` classes, but enabled or disabled for the whole install. It is bound as a singleton (along with `HookRegistry`), so `app(SiteExtensionManager::class)->register(new DocumentsModule)` in a provider is enough.

- State lives in the settings table (`extensions.{key}` in the `SettingsStore`: `enabled` plus `settings`), so there's no extra migration.
- `enable()`/`disable()` check dependencies both ways; `settings()`, `setting()` and `updateSettings()` cast values through each `SettingDefinition`. Authorise callers yourself (usually the `admin` gate); setting scopes and `permissions()` are not used.
- Hooks an extension registers run for **unscoped** calls (`$hooks->filter('nav', $items)`) while it is enabled (`HookRegistry::resolveUnscopedUsing()`).
- `->middleware('foundation.extension:documents')` answers 404 while the extension is off.
- Extensions are off until switched on. Override `enabledByDefault()` in a subclass for core pieces that should start on. Other seams: `registering()`, `guardEnable()`, `afterEnabling()` (calls the extension's `enabled()`), `changed()`.

## Notifications and web push

In-app and browser push notifications on [laravel-notification-channels/webpush](https://github.com/laravel-notification-channels/webpush). Tabletop Hub runs on it.

1. `composer require laravel-notification-channels/webpush`, publish its migration (`vendor:publish --provider="NotificationChannels\WebPush\WebPushServiceProvider" --tag=migrations`), and run `php artisan foundation:install --push`. That adds `public/sw.js`, `resources/js/push.js` (import it from `app.js`) and a `notification_preferences` migration.
2. Set `'push' => ['routes' => true]`. This adds `POST`/`DELETE /push/subscriptions` (`push.subscribe`/`push.unsubscribe`, web + auth).
3. The User model uses `HasPushSubscriptions` and `Notifications\Concerns\HasNotificationPreferences` (cast `notification_preferences` to array, and list the kinds in a `NOTIFICATION_KINDS` constant that includes `push`).
4. Notifications extend `Notifications\AppNotification` with `kind()`, `title()`, `body()` and `url()`. Each one is stored for the in-app list and pushed to subscribed devices unless the user switched that kind, or push, off. Override `channels()` to add more (for example `SmsChannel`).
5. Put `<x-foundation::push-device />` on the profile page for the "this device" on/off buttons. iOS needs the app added to the Home Screen first, and the component says so.

**Ask first, then let the browser ask.** A browser shows its notification prompt once per site: a "Block" is permanent and only the person's browser settings can undo it, so asking cold on page load wastes the one chance. Put `<x-foundation::push-prompt />` once in the layout. It shows an in-app card explaining why, and only calls the browser prompt after the person picks **Turn on**. **Not now** never touches the browser's permission: it stays quiet for 14 days, then 60, then stops (**Don't ask again** stops at once), remembered per browser. It stays hidden when this browser can't get push, is already subscribed or blocked, or the person switched push off. To ask at a good moment instead of after load, dispatch `$dispatch('ask-notifications')` (after they join a group, say); that ignores a snooze but not "never". If the browser prompt itself is closed without choosing, that counts as Not now. The device switch on the profile page now explains how to unblock when the browser has blocked the site, and its buttons use `<x-foundation::button>`. Copy `stubs/push/push.js` again to get the blocked-state detection (older copies still work, they just don't detect it).

**Menu count badges.** `<x-foundation::nav-badge :count="$item['badge'] ?? null" class="ms-auto" />` at the end of a sidebar link marks something that needs action: nothing at zero, "99+" past 99, a screen-reader label (`label=`), and `tone="attention|accent|neutral"`. Pass a number or a closure (`fn () => $campaign->openRequests()->count()`); a closure runs only when the item is rendered and counts as zero if it throws. Menus that build items from arrays can carry a `'badge'` key the same way.

**The inbox and the bones to send one.** `php artisan foundation:install --notifications` adds the `notifications` table (Laravel's `make:notifications-table`); set `'notifications' => ['routes' => true]` and migrate. That gives each signed-in user `/notifications` (route `foundation.notifications`): their in-app list from `AppNotification` (unread dot, Open marks it read and goes to its `url()` when it is a same-site path, mark all read, delete), the per-kind switches (label them with `notificationKindLabels()` on the User model), this device's push controls and a **Send a test** button (`foundation.notifications.test`, throttled, sends `Notifications\TestNotification` end to end). Put `<x-foundation::notification-bell />` in the header for the link with an unread count. Sending one is `$user->notify(new OrderShipped($order))`, with `OrderShipped extends AppNotification` and four methods (`kind()`, `title()`, `body()`, `url()`); channels come from `channels()`, which you can extend with `SmsChannel` or `mail`. `foundation:doctor` fails when the page is on and the table is missing.

**Opening the thing marks it read.** When a signed-in person loads the page an unread notification's `url()` points to (from the bell, a push, an e-mail or the app's own menus), it is marked read. The path must match and so must any query parameters in the `url()`; extra ones and `#fragments` are ignored. Pages that redirect or fail don't count. So give each notification the most specific address there is: one that points at a list is read as soon as the list is opened. When something is opened without a page visit (a Livewire modal, an API or MCP call), call `Notifications\Opened::mark($user, $url)`. Switch the behaviour off with `'notifications' => ['read_on_open' => false]`.

VAPID keys come from `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`; in Docker `fdn_vapid_keys` generates them. `foundation:doctor` fails when push is on without keys.

## MCP servers and OAuth (connect from Claude)

Every app has the same two addresses, each switched on and off on **Admin → AI access** (`/admin/system/ai`). Nothing about them is set in `.env`.

| Address | For | Who | Tools |
|---|---|---|---|
| `/mcp` (**personal access**) | The app's normal features, as yourself | Every approved account | The server the app registers with `Foundation::mcp()` |
| `/mcp/system` (**system access**) | Running the site | System Admin (and any role given `mcp.use`) | Built in: status and health, site settings, people, approvals, invitations, feedback tickets. Plus `foundation.mcp.system_tools` |

The third switch, **sign-in (OAuth)**, lets people add either address as a **custom connector** in Claude (claude.ai, desktop and mobile) by signing in. Personal access tokens (Sanctum, `Authorization: Bearer <token>`) always work on whatever is switched on. A token reaches the system address only if "System access" was ticked when it was made. An OAuth sign-in carries what the person themselves may do, so a system admin's connection works on both addresses: point an agent only at the one you mean.

With sign-in on, the package answers:

| Endpoint | What it is |
|---|---|
| `GET /.well-known/oauth-protected-resource[/mcp]` | Protected resource metadata (RFC 9728) |
| `GET /.well-known/oauth-authorization-server` | Authorization server metadata (RFC 8414) |
| `POST /oauth/register` | Dynamic client registration (RFC 7591), public clients only |
| `GET /oauth/authorize` | Consent screen, behind the app's own login, with PKCE required (S256 only) |
| `POST /oauth/token` | Authorization code and refresh token grants |
| `401` on the MCP endpoint | `WWW-Authenticate: Bearer realm="mcp", resource_metadata="…"` |
| `/connected-apps`, `<x-foundation::connected-apps />` | Each user sees and disconnects their own connected apps |
| `/admin/connected-apps` | Admins see every connection and can block a client (admin gate; 404 for others) |

The defaults are deliberately conservative:

- Access tokens last 60 minutes. Refresh tokens last 30 days and rotate on every use.
- PKCE is required.
- Redirect URIs must be https, or http on localhost, 127.0.0.1 or [::1]. Custom schemes, credentials in the URI and fragments are refused, and `redirect_hosts` can narrow https to a list such as `['claude.ai', 'claude.com']`.
- Registration, token and authorization requests are rate limited per IP, and the MCP endpoint per user.
- There is one scope, `mcp:use`, which is also the default when a client asks for none. An OAuth token without it gets `403 insufficient_scope`.

### The switches

A fresh install starts from `foundation.mcp.defaults` (`system` and `oauth` on, `personal` off); an app with its own tools sets `'defaults' => ['personal' => true]`. After that the switches on the page win. An address that is switched off answers 404, as do the sign-in routes while sign-in is off.

The page also shows each address, the admin's own tokens and copy-paste steps for **Claude**, **Claude Code**, **ChatGPT**, **Codex CLI**, **Cursor**, **VS Code**, **Gemini CLI** and any other MCP client (`<x-foundation::mcp-connect />` elsewhere).

Sign-in keys need no setup: `storage/oauth-*.key` or `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY` are used when present, and otherwise a pair is made on first use and kept, encrypted with `APP_KEY`, in the settings table. The one thing still taken from the environment is the site's own address: discovery and OAuth URLs are built from `APP_URL` (never from the incoming request), and Claude needs it to be https.

### Adding it to an app

1. `composer update sunlitlabs/foundation` brings laravel/mcp, Passport and Sanctum.
2. `php artisan foundation:install --mcp` publishes the token and sign-in tables; add `Laravel\Sanctum\HasApiTokens` to `User`; `php artisan migrate`.
3. For the app's own features, in `routes/ai.php`: `Foundation::mcp('/mcp', AppServer::class);`. Put only what an ordinary person may do on this server.
4. List admin tools in `config/foundation.php` (`'mcp' => ['system_tools' => [CreateThing::class]]`). If tools are built at run time, or a built-in tool doesn't fit the app's accounts, extend `Mcp\SystemServer` (call `parent::boot()`, then change `$this->tools`) and name it in `mcp.system_server`.
5. Put `<x-foundation::access-tokens />` and `<x-foundation::connected-apps />` on the profile page, and schedule `passport:purge` daily.
6. `php artisan foundation:doctor` flags a missing table, guard or route, a non-https address, and a leftover `MCP_OAUTH`.

For tools that change data, check `McpOAuth::tokenCan($user, 'write')`. A session user may do anything. An OAuth token needs `mcp:use`, which counts as everything the person's roles allow. A personal access token needs the ability itself.

The User model keeps Sanctum's `HasApiTokens`; Passport's trait isn't needed. Passport's guard is defined as `api` when the app has none (`foundation.mcp.oauth_guard`). The consent screen renders inside the app's `guest-layout` and the admin page inside `app-layout`, falling back to the package layout.

### Connect from Claude

1. In Claude, open **Settings → Connectors → Add custom connector**.
2. Enter `https://<app-host>/mcp` and choose **Connect**.
3. Sign in to the app if asked, then choose **Authorize** on the consent screen.

For other agents, see Admin → AI access in the app. It shows each one's steps with the real address filled in.

To disconnect, remove the connector in Claude, or use **Disconnect** under Connected apps on your profile.

## Join codes and invites

A tenant (homestead, campaign, team) with a join code lets people in through `/join/{code}`, a QR code, or the code read out loud. Haven and Tabletop Hub use it.

- `Invitations\Concerns\HasJoinCode` goes on the tenant model, which needs a unique `invite_code` column and an `invites_enabled` boolean. Override `joinCodeColumn()` / `joinsEnabledColumn()` for other names. It provides `Model::newJoinCode()` for a new tenant, `Model::findByJoinCode($code)` (case-insensitive, and null while invites are off), `$model->regenerateJoinCode()` and `$model->joinsEnabled()`.
- `Invitations\JoinCode`: `generate()`, `normalize()`, and `fromPasted($text)`, which takes a code or a whole `/join/…` link.
- `Invitations\PendingInvite` is for someone who opens a join link before they have an account. `remember($code)` holds it in the session (several kinds can wait, e.g. `remember($token, 'token')`); after login or registration the app calls `pull()` and joins them. `get()` peeks without using it up, which suits a banner on the login page.
- `<x-foundation::invite-card :url="route('teams.join', $team->invite_code)" :code="$team->invite_code" :enabled="$team->invites_enabled" class="card p-4">` shows the QR code, the code and a Share button (the share sheet on phones, otherwise copy the link). Put your own wording in the slot and your buttons (new code, turn invites off) in `<x-slot:actions>`. Add `stacked` to keep the QR code above the text in a narrow column on wide screens (the row layout otherwise switches at the `sm:` viewport width). Needs `bacon/bacon-qr-code`.

Links for one person, with a role or other choices, are in [One invite flow](#one-invite-flow), where a join code is "one link for several people".

## Personal access tokens

`<x-foundation::access-tokens />` is a profile section where people create Sanctum tokens for the MCP server or scripts: read only, or read and write with "Allow changes". The plain token is shown once, and each token can be revoked. Turn on `'mcp' => ['tokens' => ['routes' => true]]`, which adds `POST /access-tokens` and `DELETE /access-tokens/{id}` (web + auth). The User model needs Sanctum's `HasApiTokens`. Abilities come from `foundation.mcp.tokens.read_abilities` / `write_abilities` (default `read` / `read`, `write`). In tools, check them with `McpOAuth::tokenCan($user, 'write')`.

## Feedback

One place for **problems, ideas and questions**, answered by people who hold a support role. Everything goes through `Tickets`, so the forms, the send window and the MCP tools can't disagree.

- **Turn it on:** `'feedback' => ['enabled' => true]` (and admin levels, so Support exists: `'admin' => ['roles' => ['enabled' => true], 'routes' => true]`), then `php artisan migrate`; the package loads its own tables. Put `<x-foundation::feedback />` once in the app layout and `<x-foundation::feedback-link />` in the account area (above Admin). The ticket MCP tools are already on `/mcp/system`; there is nothing to add to the app's own server.
- **The person's side:** the send window (a native dialog: choose Problem, Idea or Question, answer one question, send) and `/feedback` (their tickets, open and done, with a "new reply" marker), the conversation page (reply, edit, close, reopen, delete, rate the answer), and `/feedback/new` as a full page. Deleting and editing are soft: the team still sees the ticket, marked deleted, and what an edit replaced is kept.
- **Problem reports are as automatic as they can be.** The window asks one question. Behind it the page quietly keeps a short list of recent errors, failed requests and what was tapped (never what was typed), and sends with the report: the page, browser, screen, app version, who is signed in, the last server errors from their session, and (if they leave it ticked) a screenshot with password fields and anything marked `data-feedback-hide` left out. Secrets in addresses and messages are masked, and the person sees what is sent. Pictures and files can be added or pasted. The screenshot library is served by the package (`/feedback/assets/html-to-image.js`), so a strict content policy needs no outside site.
- **Ideas board:** `/feedback/ideas` lists public ideas to search, vote on and comment on; while someone types an idea it offers similar ones to vote for instead. Planned and shipped ideas have their own tabs, and everyone who voted or commented is told when one changes. An idea can be kept private by its author or by staff.
- **The team's side (Admin → Feedback):** a queue with tabs (needs an answer, mine, unassigned, waiting on them, planned, done, everything, deleted), filters, search, sort by wait or priority, bulk actions and CSV export. A ticket shows the whole conversation, the team's private notes (`@Name` tells a teammate), the timeline, the technical details and screenshot, saved replies (`{name}` and `{number}` fill in), status, assignment, priority, tags, merge duplicates, and the person's open and closed tickets. **Notes about an account** are private to the team, per person and per account: `app(Feedback::class)->resolveAccountUsing(fn ($user) => $user->household)` and `->accountModel('household', Household::class, 'Household')` give households or groups their own page.
- **Who may do what:** abilities `tickets.view`, `tickets.reply` (answer, notes, status, assign), `tickets.manage` (priority, tags, merge, delete, restore, saved replies, export, bulk delete), `accounts.view`, `accounts.notes`. Support holds the first two and the last two; Admin adds manage; System Admin everything.
- **Knowing something is waiting:** the Admin menu badge, `<x-foundation::nav-badge :count="fn () => app(\Sunlit\Foundation\Feedback\Feedback::class)->attentionCount()" />`, and notifications (in the app and pushed) to the team for new tickets, assignments, mentions and replies, and to people for answers. Each is a switch on the notification page; the person's replies can also be e-mailed (`feedback.notify.mail`, on by default when the app sends real mail).
- **Configurable without code:** `foundation.feedback.types` (labels, prompts, which statuses, whether to ask what they expected, whether it is public), `statuses` (each belongs to a state: open, pending, tracked, resolved, closed), `priorities`, `categories` per type, `help_links` shown before a question, `ideas`, `widget` (`floating` button), `attachments` (disk, size, kinds), `limits` (tickets per hour and day), `retention`. A daily job closes quiet tickets (`auto_close_days`) and removes old screenshots, technical details and long-deleted tickets (`foundation:feedback-tidy`).
- **MCP:** `list_tickets`, `get_ticket`, `reply_to_ticket`, `add_ticket_note`, `set_ticket_status`, `assign_ticket`, `update_ticket`, `ticket_stats`, `get_person_notes`, `add_person_note`. Each is listed only to roles whose abilities allow it, checked again when called, and the ones that change things need a token with the write ability.
## Admin area, roles and version readout

A **system admin** manages the whole install, above any homestead, campaign or team admin. It is the same flag the `admin` gate and middleware already check (`foundation.admin.column`, `is_admin` by default, or `Admins::resolveUsing()`).

- **The Admin area has its own page and menu**, the same in every app: a menu on the left (a drawer behind a button on phones) with Overview, People, Site, Support and the app's own section, then the page. Every Admin screen is drawn inside `<x-foundation::admin.shell>`, which loads the app's compiled styles and scripts (`foundation.admin.assets`, default `resources/css/app.css` and `resources/js/app.js`) and links "Back to the app" (`foundation.admin.home`, default the `dashboard` route). The menu is `Admin\AdminMenu`: foundation's pages are in it already, each shown only to roles holding its ability, with badges for what needs attention. An app adds its screens with `Admins::link($label, $route, $description, ability: 'admin')` (the app's section), or `app(AdminMenu::class)->add($label, $route, ability: 'tickets.view', section: 'Shop', badge: fn () => ...)` for a section of its own. An app's own admin pages are drawn in the same shell, `<x-foundation::admin.shell :title="__('Stock')"> <x-foundation::page> … </x-foundation::page> </x-foundation::admin.shell>`, so the menu follows people onto them. There is no option to keep the app's layout.
- **Turn on the pages**: `'admin' => ['routes' => true]`. Admins get `/admin/system` (`foundation.admin`): links to the app's admin screens, the app and foundation versions, PHP/Laravel/database facts, and the `foundation:doctor` checks. It also lists **failed queue jobs** (time, queue, job class, first line of the error; never the payload) with retry and delete, one at a time or all (ability `queue.manage`: System Admin and Admin). `/admin/system/users` (`foundation.admin.users`) lists everyone, with search, and grants or removes system admin, and adds people directly ("Add a person", whatever the sign-up mode; they get a link to choose a password). It never removes the last admin or your own rights. It also approves waiting accounts when the users table has `approved_at`. Everyone else gets a 404. Change the prefix with `foundation.admin.path`. An app that keeps its own users page links it with `Admins::link()` and sets `foundation.admin.users_link` to false. Badges use the app's `x-badge` (given a `tone` of brand, warning or neutral) when it has one.
- **Grant and revoke in code** with `Admins::grant($user)` and `Admins::revoke($user, $actor)`. They are the same rules as the page and the command: never the last admin, never your own rights, and they approve the account. They throw `CannotChangeAdmin`, whose message is safe to show. An app's own users screen should call these rather than set the column itself.
- **Link the app's own admin screens** in the menu, in a service provider: `app(Admins::class)->link('Site settings', 'admin.settings', 'Sign-ups and mail.')` (a route name or a URL).
- **From the command line**: `php artisan foundation:admin you@example.test` grants it (and approves the account), `--revoke` removes it and `--list` lists the admins. It is the way in on a fresh install and the way back in after a lockout. Apps with a custom resolver manage admins their own way, so the toggle and the command are disabled there.
- **Apps without an admin column** (Tabletop Hub): `php artisan foundation:install --admin` publishes a migration that adds `users.is_admin`.
- **Admin levels (roles).** `'admin' => ['roles' => ['enabled' => true]]` turns the single "system admin" into levels, and the package loads its own two small tables (run `php artisan migrate`). Roles are a tree: each *reports to* the one above it, holds everything the roles beneath it hold, and may give and take away the roles beneath it, never its own level or above. The defaults are **System Admin** (everything, including roles and AI access; this is `Admins::check()`, so existing `is_admin` users are System Admins), **Admin** (most things: the app's admin screens, health checks, Setup, texting, people; not roles or AI access) and **Support** (empty until an app or feature gives it abilities, such as tickets).
  What a role may do is a list of **abilities**, like `tickets.reply`; `*` is all of them and `tickets.*` is a family. Name one with `app(AdminRoles::class)->ability('tickets.reply', 'Reply to tickets', 'Tickets')`. Check one with `@can('admin:tickets.reply')`, `Gate::allows('admin:tickets.reply')`, `AdminRoles::can($user, 'tickets.reply')` or the route middleware `ability:tickets.reply` (404 otherwise; several are "any of"; `ability:panel` is any admin role). The `admin` gate and middleware keep meaning "the app's own admin screens" (System Admin and Admin, not Support).
  An app changes the defaults in a service provider: `AdminRoles::define('support', 'Helpdesk', ['tickets.*'], reportsTo: 'admin')` replaces one, `forget('admin')` drops one, and a new `define()` adds a branch ("Technical support manager" > "Level 3"). Admin → Roles (System Admin) shows the tree and lets admins add custom roles with their own abilities and place in it, stored in the database, so a new branch never needs a migration. **Every role can be edited there, the defaults too**: rename it, change what it may do and where it sits. The change is kept beside the app's definition (run `php artisan migrate` once for the `removed` column), **Put back how it came** restores it, and a role nobody holds can be removed and brought back. System Admin can be renamed but always keeps every ability and stays at the top, so the install can't lock itself out. Admin → People lists everyone with their roles and lets each admin assign the roles beneath theirs. Only a System Admin makes or removes another System Admin, and nobody changes their own roles.
  Abilities used by the package: `panel` (any role), `admin`, `system.view`, `setup.manage`, `texting.manage`, `people.view`, `people.manage`, `roles.assign`, `roles.manage`, `queue.manage`, `mcp.manage`, `mcp.use` and, with AI on, `ai.manage`. `Admins::link($label, $target, $description, ability: 'admin')` shows an app's link only to roles holding that ability. MCP follows `mcp.use`: System Admin always, anyone else only if a role they hold grants it. With levels off nothing changes: one level, whoever `Admins` says is a system admin.
- **Link it from the same place in every app:** the account area at the bottom of the sidebar, as the entry above Profile and Log out, for admins only, labelled "Admin" with a shield icon, for anyone with an admin role: `@can('admin:panel') <a href="{{ route('foundation.admin') }}">Admin</a> @endcan`. Not in the main menu, and not under another name. Every app has it.
- **The checks load after the page.** `/admin/system` opens at once and fetches the health checks from `/admin/system/checks` (JSON), so a check that calls another service (Switchboard) never holds the page. The Switchboard check gives up after a few seconds. Admin → Texting does the same for its connection status.
- **Admin → Setup** (`foundation.admin.setup`, `foundation.admin.setup_page`): keys and connections an admin sets on a page instead of in the environment: the texting provider, Switchboard (address, token, callback secret), Twilio, the web push keys. A saved value wins over the environment, and an empty box falls back to it, so a deploy that sets env vars keeps working. Secrets are stored encrypted and never shown again; "Forget what is saved" returns a group to the environment. It uses the `SettingsStore` table. Apps add their own groups in a service provider with `SystemSetup::group('mail', 'Mail', 'Where e-mail goes.', ['host' => ['label' => 'Server', 'config' => 'mail.mailers.smtp.host'], 'password' => ['label' => 'Password', 'config' => 'mail.mailers.smtp.password', 'secret' => true]])`.

`<x-foundation::version />` prints a small line such as "Haven main@3f2a91c · foundation v1.9.0", with the full detail in a tooltip. Put it at the bottom of the sidebar or footer (`name="Haven"`, `:foundation="false"`, plus a `class` for colour). The app version is `APP_VERSION` when it is set, otherwise the branch and commit read from `.git` (git is not run), otherwise the commit Composer recorded. Docker images have no `.git`, so build with `--build-arg APP_VERSION="$(git describe --tags --always)"`. The stubs pass it through, so `APP_VERSION=... docker compose up -d --build` works.

## AI

One way for every app to ask an AI, whichever brand the admin chose. Off by default; an app that doesn't turn it on is unchanged.

**Turn it on** in `config/foundation.php`: `'ai' => ['enabled' => true]` (with `'admin' => ['routes' => true]` and the settings table), then `php artisan migrate`.

**Set it up** on Admin → AI providers (`/admin/system/ai-providers`; ability `ai.manage`, which only System Admin holds unless a role is given it):

- API keys for Anthropic, OpenAI and Google Gemini. They are stored encrypted with `APP_KEY` and never shown again; no environment variables.
- The one provider and model in use, from a short list with prices, or another model ID with the prices you give. A model with no price can't be used, so a spending limit always holds. **Test connection** looks the model up with the saved key and spends nothing (it can't tell whether the account has credit).
- Limits, and what was used this and last month (requests and estimated cost: total, by person and by group). A warning shows at 80% of the app-wide limit.

**Ask from app code:**

```php
use Sunlit\Foundation\Ai\Ai;
use Sunlit\Foundation\Ai\AiFile;
use Sunlit\Foundation\Ai\Exceptions\AiException;

$ai = app(Ai::class);

if (! $ai->available()) {
    // Off, or no provider, key and model yet: hide the feature.
}

try {
    $reply = $ai->ask(
        'Read this appointment letter.',
        files: [AiFile::fromPath($request->file('letter'))], // images and PDFs
        schema: [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'maxLength' => 120],
                'date' => ['type' => 'string', 'format' => 'date'],
                'notes' => ['type' => 'string'],
            ],
            'required' => ['title', 'date'],
        ],
        instructions: 'Use only what the letter says.',
        tenant: $household,          // optional; person defaults to the signed-in user
    );

    $reply->data;   // matches the schema; without a schema, use $reply->text
} catch (AiException $e) {
    return back()->with('error', $e->getMessage()); // safe to show; $e->detail is for logs
}
```

| Exception (in `Ai\Exceptions`) | When |
|---|---|
| `AiUnavailable` | off or not set up |
| `AiOverLimit` | a monthly limit would be passed; nothing was sent |
| `AiRateLimited` | too many requests a minute, here or at the provider |
| `AiUnsupportedInput` | not a JPEG, PNG, WebP, GIF (not on Gemini) or PDF, judged by content; nothing was sent |
| `AiTooLarge` | text, files or PDF pages over the limits |
| `AiProviderFailed` | bad key, unknown model, empty account, outage, timeout |
| `AiBadReply` (an `AiProviderFailed`) | cut off, refused, or not in the asked shape; usually billed |

- **Schemas** are a JSON Schema subset: `type`, `properties`, `required`, `items`, `enum`, `const`, `anyOf`, `description`, `format`, `minimum`, `maximum`, `minLength`, `maxLength`, `minItems`, `maxItems`, with an object at the top. Anything else throws `InvalidArgumentException`. An optional property the model has nothing for is left out of `data`.
- **Limits** are per calendar month (UTC): requests and/or cost for each person and each tenant, and a cost cap for the whole app. None are set until an admin sets them. Per-minute limits (10 a person, 60 the app), a 10 MB file, 14 MB of files a request, 5 files, 100 PDF pages and 200,000 characters of text are on from the start (`foundation.ai.limits`). Without a `person` (a queued job with nobody signed in) only the tenant and app limits apply, so pass it.
- **A tenant's own limit**, such as by plan, in a service provider: `app(Ai::class)->tenantLimitUsing(fn ($tenant) => $tenant->onProPlan() ? new AiLimit(requests: 500, cost: 10) : null);` (null keeps the admin's).
- **How a limit holds:** before sending, the most the request could plausibly cost is set aside (a generous token estimate and the whole `max_output_tokens`, 4096 unless the call says otherwise), and replaced by the real cost afterwards. Running calls count, so a request can be refused while there is a little room left. Failed calls that were billed (a bad reply, a timeout) count; refused and unbilled ones don't. Costs are estimates from token counts and list prices (cache discounts and surcharges are ignored): the provider's bill is what counts, so set a spending limit there too.
- **Time:** a call waits up to `foundation.ai.timeout` (120 s) and is never retried. For large files ask from a queued job with a longer job timeout. Don't call `ask()` inside a database transaction: a rollback would take the usage record with it.
- **Privacy:** what you send goes to the chosen provider (OpenAI and Gemini are asked not to store it). The usage record holds no prompts, files or replies. The generic privacy policy names the provider while AI is set up; an app that published `legal/privacy` adds that itself.
- **Tests:** `$fake = Ai::fake(['title' => 'Dentist', 'date' => '2027-01-12']);` makes AI available with no HTTP, database or limits. Queue more with `reply()` (text, data checked against the schema, or a closure), simulate errors with `fail(AiRateLimited::class)`, use `unavailable()`, and check `assertAsked(fn (AiRequest $r) => ...)` / `assertNothingAsked()`.

## Site name, sign-up and approval

Apps used to carry a `Site` class and a Settings screen for "site name" and "who may create an account". Configure the keys once and use the package's:

```php
// config/foundation.php
'setup' => [
    'site_name_key' => 'site.name',
    'registration' => ['key' => 'registration.mode', 'modes' => ['open', 'approval', 'closed'], 'default' => 'closed'],
],
```

- `app(Registration::class)` (scoped): `name()` (falls back to `app.name`), `mode()` (a stored mode the app does not offer counts as the default), `open()` (open or approval), `approvalRequired()`, `setName()`, `setMode()`, `offered()`. The first-run page and **Admin → Site** (`foundation.admin.site`, ability `setup.manage`, `admin.site_page`) use the same keys, so there is nothing to keep in step.
- `Registration\Concerns\HasApproval` on the User model (needs a nullable `approved_at`): `isApproved()` (admins always), `approve()`, and the `approved()` / `pendingApproval()` scopes. The app's sign-up page sets `approved_at` when the mode is open and leaves it null for approval; its login form checks `isApproved()`. People are approved, added and deleted on Admin → People, so apps need no users screen.

## Invitations

Turn it on with `foundation.invitations.enabled`. It adds:

- `/invite/{token}`, a single-use link. A signed-in person accepts it; anyone else signs up or logs in first and lands where the invitation leads.
- `/invitations` ("Invite someone") for members who may invite, and **Admin → Invitations** for admins. Both share a link by copy, share sheet, text or email from the person's own phone, QR code, or send it from the server.
- On **Admin → Site**: who may invite (admins, or anyone with an account), an optional limit on how many accounts each person can bring in (a limited beta), and, when `invitations.guests` is set, whether someone with a personal link may make an account.
- A better "Add a person" on Admin → People: the set-password link lasts `invitations.expires_days` instead of the password-reset hour.

| Sign-up mode | On their own | By an admin's invitation | By a member's invitation or join code |
|---|---|---|---|
| Open | yes | yes | yes |
| Approval | yes, then an admin approves | yes, at once | yes, at once, when members may invite |
| Invite only | no | yes | when members may invite |
| Closed | no | yes | no |

**In the app**

```php
// config/foundation.php
'invitations' => ['enabled' => true, 'inviters' => 'members'],   // defaults; admins change them on Admin > Site
'setup' => ['registration' => ['modes' => ['closed', 'invite', 'approval', 'open']]],
```

- The register page asks `app(Invitations\Signup::class)`: `allowed()` in `mount()`, `register($data)` on submit, then redirect to `$result->url` (or say an admin will approve it when `$result->approved` is false). Put `<x-foundation::invite-banner />` above the form and `<x-foundation::signup-link />` under the login form. Signing in redeems a waiting invitation by itself.
- Put `<x-foundation::invite-link />` in the account menu.
- To invite into something (a household, a campaign), implement `Invitations\Contracts\AcceptsInvitations` on that model, then `app(Invitations::class)->create($user, ['subject' => $model, 'email' => $email])` and `send()`. The app checks that `$user` may let people in.
- Join codes: `Invitations::codes(Model::class)` in a provider, and route `/join/{code}` to `app(Invitations::class)->followCode($code)` **without** auth middleware, or a new person can never sign up from the link.
- A guest with a personal link who may become a real account: `firstOrCreate($guestRecord, $inviter, ['guest' => true, 'required' => false])` and link to `$invitation->url()`.
- `<x-foundation::share-link :url="…" />` gives any link the same share controls. Add `qr` to show the QR code straight away.

### One invite flow

One form, one kind of invitation and one landing page, however the link is handed over. Opt in:

```php
// config/foundation.php
'invitations' => ['enabled' => true, 'one_flow' => true, 'rules' => App\Support\HouseholdInvites::class],
```

- **Inviting.** `<x-foundation::invite-someone :subject="$household" />` in any page (Livewire pages too), or without a subject for the site. It asks for an optional name, your choices, and Text, Email, Link or QR code. All four make the same invitation with the same expiry (`expires_days`). It lists the ones waiting, with share, QR code, send again (the same invitation, nothing extra counted) and cancel. Whoever may not invite sees nothing. `/invitations` and Admin → Invitations use the same form.
- **Landing.** Every link opens a page that says who invited them and to what. Opening it does nothing; they press Accept, or, signed out, Create an account, Log in, or Continue without an account where you allow it. An emailed invitation still only works for an account with that email address; the page says so.
- **One link for several people.** A subject with `HasJoinCode`, registered with `Invitations::codes()`, also gets its reusable link, with Turn off and Replace. Same page, same steps. Using it is undone if it would make someone an admin (`InviteRules::isAdmin()`).
- **Your `/join/{code}` route** must call `followCode($code)` for everyone. If it joins signed-in people itself, drop that part, or they skip the landing page. `follow()` and `followCode()` now lead to the landing page, so tests that expect `/register` straight from a link change.
- **Texts** still ask first: the invitation follows the YES, and the sender sees "Waiting for YES" and can share the link meanwhile.

The hooks, all optional except `mayInvite()` for inviting into a subject:

```php
class HouseholdInvites extends \Sunlit\Foundation\Invitations\InviteRules
{
    public function mayInvite(Model $by, Model $subject): bool
    {
        return $subject instanceof Household && $subject->allows($by, 'members.manage');
    }

    // Kept as $invitation->data['role_id']. Offer only what $by may give; anything else is refused.
    public function choices(Model $by, ?Model $subject): array
    {
        return $subject ? [new InviteChoice('role_id', __('Role'), $subject->roles()->pluck('name', 'id')->all())] : [];
    }

    public function inviteeName(Invitation $invitation): string      // before they give a name
    public function needsAccount(?Invitation $invitation, ?Model $subject): bool
    public function guestUrl(?Invitation $invitation, ?Model $subject): ?string   // their own page
}
```

| Hook | Default |
|---|---|
| `mayInvite($by, $subject)` | nobody (the site itself follows Admin → Site) |
| `mayManageCode($by, $subject)` | whoever may invite |
| `choices($by, $subject)` | none |
| `prepare($attributes, $by, $subject)` | unchanged; point the invitation at a record you make for the person |
| `pending($query, $by, $subject)` | those for this subject; widen it if `prepare()` changes the subject |
| `inviteeName($invitation)` | name, email, phone, else "Anyone with the link" |
| `needsAccount($invitation, $subject)` | yes |
| `guestUrl($invitation, $subject)` | none, so no one gets past without an account |
| `accepted($user, $invitation, $subject)` | nothing; what accepting does to the subject stays in `acceptInvitation()` |

`$invitation` is null for the reusable link. After "Continue without an account" the invitation stays usable, so the person can make an account later from the same link; `guestUrl()` can therefore run twice and must return the same place.

## One-time setup page

`'setup' => ['routes' => true]` serves the first-run page at `foundation.setup.path` (`/setup`, route `foundation.setup`). The `foundation.setup` middleware already sends every request there until an admin exists. The page:

- creates the first account (name, email, password; the email counts as verified) and makes it a **system admin** through `Admins::grant()`;
- optionally asks for a site name (`setup.site_name_key`, a SettingsStore key) and who can sign up (`setup.registration.key`, with `modes` to offer and a `default`). Leave a key null to skip that question;
- runs the app's own questions, then signs in and goes to `setup.redirect` (a route name or path). With `close_when_complete`, `/setup` answers 404 afterwards. Otherwise it sends people home.

Apps add questions in a service provider. The view gets `$step` for its heading, and the callback runs in the same transaction as the account:

```php
app(SetupWizard::class)->section('setup.units', ['units' => ['required', 'in:mm,in']],
    fn (Model $admin, array $input) => Site::set('display.units', $input['units']));
```

```blade
<fieldset>
    <x-foundation::setup-step :number="$step">Sizes</x-foundation::setup-step>
    <x-foundation::choice name="units" value="mm" label="Millimetres" :checked="old('units') === 'mm'" />
</fieldset>
```

`afterSetup(fn ($admin, $input) => ...)` runs last. The page uses `setup.layout` (Breeze's `guest-layout` by default). It is off by default, so apps with their own `/setup` keep it until they switch. Apps that decide admins with `Admins::resolveUsing()` get a 404 and keep their own.

## Toasts

Short messages that pop up, say what happened ("Bought a rope.", "Could not save.") and go away by themselves.

1. Put `<x-foundation::toasts />` once in the layout, near the end of `<body>`. It needs Alpine (Livewire and Breeze bring it). Apps with a bottom bar on phones move the stack up: `<x-foundation::toasts position="inset-x-0 bottom-20 lg:bottom-6" />`. The app's Tailwind `content` must include `./vendor/sunlitlabs/foundation/resources/views/**/*.blade.php`.
2. Send one:
   - From a Livewire component: `use Sunlit\Foundation\Support\Concerns\SendsToasts;` then `$this->toast('Saved.')`, `$this->toast('Could not save.', 'error')` or `$this->toast('Bought.', 'success', ['label' => 'View', 'url' => $url])`.
   - Before a redirect (controllers, or a Livewire `redirectRoute`): `Toast::flash('Saved.')`. The next page shows it.
   - From JavaScript: `window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Saved.', tone: 'success' } }))`.

Tones are `success` (the default), `error`, `warning` and `info`. A toast closes after 4.5 s; errors, and toasts with an action link, stay 9 s. Errors are announced as alerts; hovering or focusing a toast pauses it. An action link to a page of the same app opens with `wire:navigate`. The style is neutral (dark, with a coloured icon), so it suits any app.

## Times and timezones

**UTC is the one standard for stored and exchanged times.** `config('app.timezone')` is `UTC` (set `APP_TIMEZONE=UTC` or leave the Laravel default), the Docker stub sets `TZ` to `UTC`, and every `datetime`/`timestamp` column, cache value, queue payload and log line holds UTC. Times in JSON, API and MCP output are ISO 8601 with `Z` (`2026-12-19T14:30:00Z`, from `Support\Utc::iso()`), and the feedback CSV export uses the same. Convert to a person's zone only when displaying; never store a local time, and never call `date_default_timezone_set()` for a user (it changes the whole process). `foundation:doctor` warns ("Time zone is UTC") when `app.timezone` is not UTC.

Display is per viewer: a saved setting, else the browser's zone ([Showing times in the viewer's zone](#showing-times-in-the-viewers-zone)), one time element ([Showing a time](#showing-a-time)) and one wording for "5 minutes ago" ([Relative time](#relative-time-5-minutes-ago)).

**Adopting it in an app** (details in the sections below):

1. `composer update sunlitlabs/foundation`.
2. `php artisan vendor:publish --tag=foundation-timezone-migrations`, then `php artisan migrate` (adds `users.timezone`). Publish once, and commit the migration.
3. Add `Sunlit\Foundation\Support\Concerns\HasTimezone` to the User model.
4. Put `<x-foundation::time-script />` at the end of `<body>` in **every** layout, guest layouts included. It includes `<x-foundation::timezone-detect />`; use that one alone only in a layout that shows no `<x-foundation::time>`. There is no middleware to register: the package adds `DetectTimezone` to the `web` group.
5. Put `<x-foundation::timezone-setting />` on the settings or profile page. It needs Alpine, and the app must not have its own `PUT /timezone` route (else set `foundation.timezone.path`).
6. Replace hand-formatted dates and `diffForHumans()` in views with `<x-foundation::time :value="$at" />` (`format="date|time|datetime|relative"`). In mail, queued work and other non-HTML text use `Support\Time`, which is UTC outside a web request, so say "UTC" there. Leave date-only values (`date` casts, such as a due date) out of this: they are midnight UTC, so converting them shows the previous day west of UTC.
7. Treat typed times as the viewer's: parse form input in `Timezone::current()` and convert to UTC before saving, and convert back when filling the field.
8. Rebuild the front end so Tailwind picks up the setting's classes.
9. Set `app.timezone` to `UTC`. An app that already stores local times converts them in the same release (below), then runs `php artisan foundation:doctor`.

The package's own screens (Admin, feedback, invitations, tokens, notifications) already show times this way; step 6 is only for your own views and any foundation views you published or overrode.

**An app that already stores local times migrates once, per app (not here):**

1. Write a migration that converts each existing time column: read the value as the old zone and write it back as UTC, e.g. `Carbon::parse($value, 'America/Chicago')->utc()` per row (or `CONVERT_TZ(col, 'America/Chicago', 'UTC')` in MySQL), covering `created_at`/`updated_at` too. Run it once.
2. In the same release set `app.timezone` to `UTC`.
3. MySQL: set the session zone to UTC (`'timezone' => '+00:00'` on the connection in `config/database.php`) so `TIMESTAMP` columns read and write consistently.
4. Deploy the migration and the config change together; run `foundation:doctor`.

### Showing times in the viewer's zone

Storage stays UTC; this is display only. `Sunlit\Foundation\Support\Timezone::current()` answers "what zone is this viewer in?": the signed-in user's saved zone, else the zone their browser reported, else `UTC`. Console commands, queues and mail (anything outside a web request) are always `UTC`. Work that runs inside a request (a mailable or notification for another person, a job on the `sync` queue) is not: wrap it in `Timezone::utc(fn () => ...)` to force `UTC` there. `Timezone::show($time)` returns a time converted to it.

1. `php artisan vendor:publish --tag=foundation-timezone-migrations` and migrate: a nullable `timezone` string on `users` (null = "Use my browser's setting").
2. `use Sunlit\Foundation\Support\Concerns\HasTimezone;` on the User model. `$user->timezone()` returns a valid IANA id or null; setting `$user->timezone = 'Mars/Base'` throws, and `''` becomes null.
3. Put `<x-foundation::timezone-detect />` once in the layout. A tiny script (`Intl.DateTimeFormat().resolvedOptions().timeZone`) sets the `foundation_tz` cookie (SameSite=Lax, 1 year). The `DetectTimezone` middleware (added to the `web` group) checks it against the IANA list (legacy names such as `Asia/Calcutta` map to their canonical id; abbreviations like `EST` and offsets like `+05:00` are ignored), and exempts the cookie from encryption. It works signed out once the cookie exists; the very first request has no cookie and shows UTC. Pass `nonce="..."` to the component's script via `$nonce` if the app uses a CSP nonce.
4. On the settings page add `<x-foundation::timezone-setting />`: a labelled select ("Use my browser's setting", "UTC", then every zone grouped by region with its offset) that works without JS (a search box appears with JS), and a line saying the zone in effect, its offset and where it came from. It saves through `PUT /timezone` (`foundation.timezone.update`, `web` + `auth`; change the path with `foundation.timezone.path`) or to `action="..."`. Pass `nonce="..."` for a CSP nonce.

#### Showing a time

Put `<x-foundation::time-script />` once at the **end of `<body>`** in each layout (it includes `timezone-detect`, so nothing else is needed for the cookie; `nonce="..."` for a CSP nonce). It inlines its own script: nothing to publish or build. Foundation's own screens (the Admin shell, `<x-foundation::page>`, `foundation::layout`, the access tokens and connected apps sections) show times this way and load the script themselves; your layouts need it for your own times, and having both is harmless. Then:

```blade
<x-foundation::time :value="$post->created_at" />                    {{-- Dec 19, 2026, 2:30 PM --}}
<x-foundation::time :value="$post->created_at" format="date" />      {{-- Dec 19, 2026 --}}
<x-foundation::time :value="$post->created_at" format="time" />      {{-- 2:30 PM --}}
<x-foundation::time :value="$post->created_at" format="relative" />  {{-- 5 minutes ago --}}
<x-foundation::time :value="$post->sent_at">Not sent yet</x-foundation::time>
@foundationTime($post->created_at, 'datetime')
```

Each is `<time datetime="2026-12-19T14:30:00Z" title="Saturday, December 19, 2026 at 3:30 PM (UTC+01:00)">…</time>`. A null value renders nothing (the component's slot, if given). `zone="Asia/Tokyo"` (third argument of the directive) shows that zone to everyone. In PHP, `Support\Time::date()`, `time()`, `dateTime()` and `title()` take `($when, $zone = null)` and return null for null; a string without a zone is read as UTC. English only.

- **No flash.** The server renders in the zone it knows: the saved setting, else the cookie, else UTC. People without a saved zone get `data-foundation-zone="browser"` on the element, and the script at the end of the body rewrites it in the browser's zone while the page is still being parsed, so a first visit (no cookie yet) or a stale cookie (travel) does not show the wrong time. The same script sets the cookie, so from the next request server and browser agree. That is why it goes after the content and not in a deferred bundle.
- **Relative times stay current** without asking the server: every 30 s under an hour old, every minute under a day, then hourly; no timer while the tab is hidden. The exact time is in `title` and also in visually hidden text, so it does not need a hover. That text (`[data-foundation-exact]`) is rendered `hidden`, and the script makes it visually hidden through the CSSOM, so it works under a CSP without `style-src 'unsafe-inline'`; without the script it stays `hidden` and only `title` has the exact time.
- The script reapplies after `wire:navigate` and Livewire updates (a `MutationObserver`), writes only inside its own `<time>` elements (not inside `contenteditable`) and fires no input events, so `x-unsaved` forms never look changed.
- `tests/fixtures/time-format.json` holds the PHP and JS formats to the same text; change both files and the fixture together.

**Browser mode is not written to the user.** Choosing "Use my browser's setting" keeps `timezone` null and the browser's cookie is the memory, so travelling or a new laptop just works and nothing is saved that the person did not choose. (Copying the detected zone into the user would freeze it at the first visit.) Anyone who wants a fixed zone picks one.

## Relative time ("5 minutes ago")

`Sunlit\Foundation\Support\RelativeTime::describe($when, $now = null)` describes a moment in words relative to now, past and future. `$when` and `$now` take a Carbon/DateTime, a parseable string or a Unix timestamp (seconds); `$now` defaults to the current time. The browser twin is `window.FoundationTime.relative(date, now)` (Date, ISO string or milliseconds), shipped as `resources/assets/foundation-time.js`; publish it with `php artisan vendor:publish --tag=foundation-assets` (to `public/vendor/foundation/foundation-time.js`) and load it with a `<script>`. Both give identical output. English only; the wording sits in one `WORDS` table in each file. No timezone logic: only the gap between two moments matters. In Blade, use `format="relative"` (see "Showing a time"), which needs no publishing.

d is the whole seconds between the two moments (sub-second parts dropped). Past reads "… ago", future "in …".

| d | Words | N |
|---|---|---|
| 0-44 s | just now (both directions) | |
| 45-89 s | a minute ago / in a minute | |
| 90 s - 44 min 59 s | N minutes | round(d/60), half up: 2-45 |
| 45-89 min | about an hour | |
| 90 min - 21 h 59 min | about N hours | round(d/3600), half up: 2-22 |
| 22-47 h | about 1 day | |
| 2-6 days | about N days | floor(d/1 day) |
| 7-13 days | about 1 week | |
| 14-29 days | about N weeks | floor(d/7 days): 2-4 |
| 30-59 days | about 1 month | |
| 60-364 days | about N months | floor(d/30 days), at most 11 |
| 365 days and over | over a year | |

Minutes and hours round to the nearest (1 h 40 reads "about 2 hours"); from days up the number truncates, so a thing is never described as older or further off than it is. A month is 30 days and a year 365: calendar-exact months are not worth a PHP/JS mismatch risk for a vague phrase. Integer maths only, so the two cannot round differently.

**Keeping PHP and JS identical:** `tests/fixtures/relative-time.json` lists moments around every boundary (both directions) with the expected words. PHPUnit checks the PHP side against it, and runs the JS side too when `node` is installed. By hand: `node tests/fixtures/relative-time.test.js`. Change a threshold in `RelativeTime.php`, `foundation-time.js`, this table and the fixture together.

## Unsaved changes

**Rule for every app:** a form or editor that can lose what someone typed or chose must ask before they leave it unsaved. Foundation's own forms (Site, AI access, Setup, People, Roles, Invitations, Notifications, Feedback, saved replies, access tokens) already do.

When something in a guarded form changed and was not saved, leaving asks "You have unsaved changes. Leave without saving?":

- closing the tab, reloading or typing an address: the browser's own prompt (browsers don't let pages choose its words);
- links, `wire:navigate`, `Livewire.navigate()`, redirects with `navigate: true`, the back button between `wire:navigate` pages, tabs and modal close buttons marked `data-unsaved-confirm`: an in-page dialog. "Stay on this page" is focused; Escape stays; focus goes back where it was. It is a native `<dialog>` with `role="alertdialog"`, so it traps focus and screen readers announce it.

It does not ask when nothing changed (typing something and deleting it again counts as nothing), after a save, when a submit is saving that very form, or after a cancel or discard on purpose. It does ask after a failed validation: the input is still unsaved.

1. Put `<x-foundation::unsaved-changes />` once in each layout, near the end of `<body>` (beside `<x-foundation::toasts />`). Alpine is optional. Package pages and the Admin shell include it themselves; it renders once a page.
   - Strict CSP: its script, like `<x-foundation::feedback />`'s, carries `Vite::cspNonce()` when the app sets one; `nonce="..."` passes another. Call `Vite::useCspNonce($nonce)` (it works without a Vite build) rather than only passing the prop: package pages render the component before your layout does, so only the Vite nonce reaches them.
2. Add `x-unsaved` to each form or editor (and, with Alpine, `x-data` if the element has none). Without Alpine the script attaches them itself: those on the page when it loads, and ones added later when first used (for `data-unsaved-dirty` on one added later, call `window.FoundationUnsaved.attach(el)`). `$unsaved` is Alpine only:

   ```blade
   <form method="POST" action="{{ route('posts.update', $post) }}" x-data x-unsaved> ... </form>
   <form wire:submit="save" x-data x-unsaved> ... </form>
   <div x-data x-unsaved="notes"> ...an editor... </div>
   ```

3. Livewire: `use Sunlit\Foundation\Support\Concerns\GuardsUnsavedChanges;` and call `$this->markSaved()` after the save worked, and in a deliberate cancel or discard action. `validate()` throws first when the input is wrong, so a failed save stays unsaved. `markSaved('notes')` cleans only `x-unsaved="notes"`; without a name it cleans the guards inside that component. It is marked before a redirect in the same response runs, so save-then-redirect does not ask.
4. Mark what doesn't count and what is deliberate:
   - `data-unsaved-ignore` on a field or a wrapper: filters, search boxes, "show 50 per page", anything that loses nothing.
   - `data-unsaved-discard` on a Cancel or Discard button or link: throws the changes away without asking (`data-unsaved-discard="#form"` for a form elsewhere). It works on `wire:navigate` links too (it is noted when the link is pressed and kept until Livewire navigates, a frame after mouseup, or for 1 s at most). It never discards while the question is open, so choosing "Stay" keeps the form unsaved.
   - `data-unsaved-confirm` on a tab, a "close" button of a modal, or anything else that would discard the form inside the page: asks first, and only then runs its click (`data-unsaved-confirm="#form"` to ask only about that form).
   - From Alpine: `$unsaved.dirty`, `$unsaved.confirm()` (a promise of true when it's fine to go on, for Escape or a backdrop click: `x-on:keydown.escape="$unsaved.confirm().then(ok => ok && (open = false))"`), `$unsaved.saved()`, `$unsaved.discard()`, and `$unsaved.changed()` for editors that don't use form fields. From plain JS: `window.FoundationUnsaved.isDirty()`, `.confirm()`, `.saved()`, `.discard()`.
   - `data-unsaved-dirty` on the guard starts it unsaved. Plain (non-Livewire) forms start unsaved by themselves when the page came back with validation errors, so on a page with several forms, all of them do.

Changes are read from what the person does (input and change events on fields, `contenteditable` included), compared with the value the field had before. The guard never writes to the page or to Livewire, so polling, `wire:poll` and background refreshes neither make a form look changed nor lose its changes, and the dialog has `wire:ignore`. Test it in the app: the page renders `x-unsaved`, and the Livewire save calls `markSaved()` (assert the `foundation-unsaved-saved` dispatch: `->assertDispatched('foundation-unsaved-saved')`).

The dialog brings its own styles, so it needs no Tailwind. To restyle it, use these hooks in the app's stylesheet; they are stable: `#foundation-unsaved-dialog` (and `::backdrop`), `#foundation-unsaved-title`, `#foundation-unsaved-message`, and inside the dialog `[data-unsaved-actions]` (the button row), `[data-unsaved-stay]` and `[data-unsaved-leave]`.

```css
#foundation-unsaved-dialog { border-radius: .5rem; }
#foundation-unsaved-dialog [data-unsaved-stay] { background: #1d4ed8; }
```

## Package screens in the app's style

The setup, System and users pages draw with the app's components when it has them, and fall back to neutral gray when it doesn't:

| Package | Uses the app's |
|---|---|
| `x-foundation::card` | `x-card` |
| `x-foundation::page-header` (title, subtitle, eyebrow, `actions` slot) | `x-page-header` |
| `x-foundation::input`, `x-foundation::field` | `x-text-input` (Breeze) |
| `x-foundation::button` | `x-primary-button` / `x-secondary-button` |
| `x-foundation::badge` | `x-badge` (`tone`) |

Two more settings: `--foundation-accent` in the app's CSS colours selected choices and step numbers, for example `:root { --foundation-accent: theme('colors.brand.600') }`. `foundation.ui.page_class` sets the width and padding inside the app layout; use `'max-w-5xl'` when the layout already pads. Package views are only styled once the app's Tailwind `content` includes `./vendor/sunlitlabs/foundation/resources/views/**/*.blade.php`. Rebuild with `npm run build` after updating.

## Content Security Policy

Foundation's views use no inline event handlers. Confirmations, filter selects and select-on-focus are `data-foundation-confirm="…"`, `data-foundation-submit-on-change` and `data-foundation-select-on-focus`, run by `<x-foundation::actions-script />` (served at `/foundation/actions.js`, nonce from `Vite::cspNonce()` or `nonce="..."`). `<x-foundation::page>`, the share link and the access tokens section load it; put the component in your layout to use the attributes elsewhere.

The views also use Alpine, whose standard build needs `'unsafe-eval'` in `script-src`. The Alpine CSP build is not supported: many of the views' expressions are beyond what it can parse.

## Privacy policy and SMS terms

`'legal' => ['routes' => true]` serves a generic privacy policy at `/privacy` and SMS terms at `/sms-terms` (`foundation.privacy`, `foundation.sms-terms`), with the carrier-required statements (no sharing of mobile numbers or consent for marketing, STOP/HELP, rates, frequency). Set `LEGAL_COMPANY`, `LEGAL_CONTACT_EMAIL` and optionally `LEGAL_MAILING_ADDRESS`, `LEGAL_JURISDICTION`. To change the wording, `php artisan vendor:publish --tag=foundation-views`. `foundation.legal.layout` names the Blade component that wraps the pages. The text is a reasonable starting point, not legal advice.

## Feature tracker

Each app can have a **Feature tracker**: a private claude.ai artifact page backed by a shared database. You add features and sub-features there, from your phone or desktop. Claude reads them before starting work and writes status changes and progress notes (milestones, decisions, blockers, questions, commit SHAs) as it goes.

To create one, open Claude Code in the app and say *"Set up the feature tracker"*. The `feature-tracker` skill (synced into `.claude/skills/`) contains the full prompt and the data model. The prompt is also in [resources/claude/skills/feature-tracker/SKILL.md](resources/claude/skills/feature-tracker/SKILL.md) if you want to paste it yourself. Claude records the tracker's URL in the app's `CLAUDE.md`, so later sessions find it.

## Releasing

1. Make the change on a `feature/…` or `fix/…` branch off `dev`, with tests (`vendor/bin/phpunit`), merge it to `dev`, then merge `dev` into `main`.
2. Add a dated `## vX.Y.Z - YYYY-MM-DD` heading to `CHANGELOG.md`, in the change that releases it. Keep changes backwards compatible within a major version, and make new behaviour opt-in.
3. Don't tag by hand. On each push to `main`, the `tag release` workflow (`.github/tag-releases.sh`) tags every dated heading above v1.40.0 that has no tag, at the commit on `main` that added it. It never moves a tag. A release is out only once `git ls-remote --tags origin` shows it; if the run failed, push the tag it names: `git push origin <commit>:refs/tags/vX.Y.Z`.
4. Apps get a Dependabot PR, or run `composer update sunlitlabs/foundation`. Apps require a caret constraint (`^1.x`), so updating is enough: don't run `composer require` to move to a new version. On Windows, `composer` is a `.bat` that goes through cmd.exe, which eats `^`. So `composer require "sunlitlabs/foundation:^1.9"` saves an exact `1.9` and stops further updates. If you must change the constraint, edit `composer.json` by hand or use `~1.9`. A `composer.json` that shows `"1.9"` without the caret is this bug.

To try an unreleased change in an app, add `{ "type": "path", "url": "../foundation" }` above the `vcs` repository and run `composer update sunlitlabs/foundation`. Revert both before committing.

## Shared candidates

Code that should move here next is tracked as [issues labelled `shared-candidate`](https://github.com/sunlitlabs/foundation/issues?q=is%3Aissue+is%3Aopen+label%3Ashared-candidate). Claude sessions in every app watch for these while they build, following the `shared-services` skill (synced into each app). They use what the package has, extract small shared pieces on the spot, and log bigger ones as issues that list where each copy lives. To file one by hand, use the "Shared candidate" issue template.

## License

MIT
