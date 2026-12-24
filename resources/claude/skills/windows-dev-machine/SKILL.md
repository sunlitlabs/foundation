---
name: windows-dev-machine
description: Windows only. Use before running PHP, Composer, tinker, git commit or file-editing shell commands on the developer's Windows machine (Herd, PowerShell, BOM, composer.bat). Do not load on Linux or macOS.
---

<!-- Managed by sunlitlabs/foundation (php artisan foundation:sync). Do not edit in the app. -->

# The developer's Windows machine

- PHP and Composer come from Herd: run them from PowerShell, not Git Bash. Docker Desktop is available.
- PowerShell: `Set-Content -Encoding utf8` writes a BOM that breaks PHP (use the Write tool); `>` inside `tinker --execute` becomes a redirect (use a scratch file); `git commit -F -` with a here-string fails (write the message to a file).
- `composer` is a `.bat` that strips `^`: `composer require "pkg:^1.9"` saves an exact `1.9`. To take a foundation release run `composer update sunlitlabs/foundation`; to change a constraint, edit `composer.json` by hand.
- Heredocs with apostrophes and `sed` edits containing PHP namespaces fail silently: use the Edit/Write tools for code.
- The connected Chrome (Claude in Chrome) is the developer's work browser: don't use it.
