---
name: dolifisc
description: >-
  Use this skill when developing DoliFisc: checking Dolibarr core
  APIs/conventions, bootstrapping and refreshing the local Dolibarr reference
  in dev/, running local code checks (php -l, PHPStan, Biome for JS/CSS) and
  the module tests (dev/tests/run.sh),
  running the module in the local test lab (dev/lab/: Dolibarr + DoliFisc,
  no containers), inspecting how lab pages render in a headless browser
  (dev/lab/browse.sh: screenshots, JS console and HTTP errors), or building the release zip (dev/packager.sh).
---

# DoliFisc Development & Local References

Local development references live under `dev/` at the repository root (gitignored and excluded from release zips by `dev/packager.sh`):

- `dev/dolibarr/` — Latest stable non-dev Dolibarr release from GitHub (also exposes official Dolibarr skills via `.agents/skills.json`).

## Bootstrap or Refresh the Reference

Before relying on the local reference in a task (or after a fresh `git clone`), run from the repository root:

```bash
python3 dev/setup/sync-refs.py --if-older-than 7d
```

- When `dev/dolibarr/` exists and is less than 7 days old, this reads only local metadata (`.sync-meta.json`) and exits immediately with zero network calls.
- Otherwise it downloads the reference or checks for a newer release.

Manual options:
- Check and update immediately regardless of age: `python3 dev/setup/sync-refs.py`
- Pin a Dolibarr tag if needed: `python3 dev/setup/sync-refs.py --dolibarr-version 24.0.4`.
- Force re-download: add `--force`.

Note: After bootstrapping `dev/dolibarr/` on a fresh clone, start a new conversation if you need `.agents/skills.json` to load the newly downloaded Dolibarr skills (`skill-doli-devmodule`, `skill-doli-dev`, `skill-doli-code-review`, `skill-doli-translation`, `skill-doli-test-*`).

## Local Code Checks (PHP CLI, PHPStan, Biome)

No system PHP or Node is required: the dev tooling installs its own, under gitignored folders excluded from release zips.

```bash
dev/setup/fetch-php.sh    # static PHP CLI into dev/php/ (latest; --version 8.2.30 to test the 8.2 minimum)
dev/setup/fetch-tools.sh  # PHPStan, Biome, MariaDB (for the lab) and the headless browser into dev/tools/ (pinned versions, SHA256
                          # checked before use); name tools to limit it, e.g. `fetch-tools.sh phpstan biome` skips the 435 MB
                          # MariaDB download, `fetch-tools.sh browser` installs only the browser
dev/php/php -l <file>     # PHP syntax check
dev/checks/phpstan.sh     # PHP static analysis (needs dev/dolibarr/ from sync-refs.py)
dev/checks/biome.sh       # JavaScript (js/) and CSS (css/) lint (nothing to check while these folders do not exist)
```

- `dev/checks/phpstan.neon` analyses every PHP file of the repository except `dev/`, at level 5, for every supported PHP version, 8.2 to 8.5 (`phpVersion` range; raise `max` when a new PHP version comes out); Dolibarr sources are scanned only to resolve symbols.
- Known errors live in `dev/checks/phpstan-baseline.neon` (empty for now), so `dev/checks/phpstan.sh` reports only new ones: run it after changing PHP code and fix what it reports. Never add new entries to the baseline to silence an error; after fixing baselined errors, shrink it with `dev/checks/phpstan.sh --generate-baseline`.
- `dev/checks/biome.jsonc` uses Biome's recommended rules plus `noUndeclaredVariables` (only `$`/`jQuery` are declared globals), with a few style-only rules turned off; formatting is disabled. Run `dev/checks/biome.sh` after changing JS or CSS: it fails on any warning or error: fix what it reports. Do not reformat files or disable rules to silence a finding.

## Tests (`dev/tests/run.sh`)

```bash
dev/tests/run.sh unit         # pure functions, no lab: run after changing calculation, periods or forms
dev/tests/run.sh lang         # translation keys used and defined, no lab: run after changing langs/ or a trans() call
dev/tests/run.sh seed         # lab: test data set (third parties, invoices, users...)
dev/tests/run.sh integration  # lab, after seed: expected amounts and statuses; DELETES every declaration of the lab
dev/tests/run.sh http         # lab, after integration: pages, actions, tokens, permissions
dev/tests/run.sh pdf <folder> # lab: PDFs with every box filled, for the visual check of the positions
```

- `seed`, `integration` and `http` write to the lab database: **never run them, nor `all` (the default), on a lab holding an imported dump** (see below). Use a second lab.
- Details (order, fresh lab, rendering PDFs to PNG): `docs/developpement.md`. These are plain PHP and Python scripts, not PHPUnit or Hurl: ignore `skill-doli-test-*`.

## Local Test Lab (`dev/lab/`)

A disposable Dolibarr with DoliFisc enabled, to check behaviour in a real instance. It uses no containers and installs nothing system-wide: MariaDB from `dev/tools/mariadb/` and the PHP built-in server (`dev/php/php -S`), both run as the current user and listen on 127.0.0.1 only. Use it to verify changes in a running Dolibarr instead of setting up podman/docker.

```bash
dev/lab/up.sh            # start; first run installs everything (~20 s)
dev/lab/up.sh --reset    # stop, delete dev/lab/var/ and reinstall from scratch
dev/lab/up.sh --import dump.sql.gz  # reset, then load a production MariaDB/MySQL dump, sanitized (lib/sanitize.sql), with autologin
dev/lab/down.sh          # stop, from any environment (data is kept in dev/lab/var/)
```

- Prerequisites: `dev/setup/fetch-php.sh`, `dev/setup/fetch-tools.sh mariadb`, `python3 dev/setup/sync-refs.py` (the lab copies `dev/dolibarr/`). `up.sh` says which one is missing.
- URL `http://127.0.0.1:8094`, login `admin` / `admin`. Overrides: `LAB_HTTP_PORT`, `LAB_DB_PORT` (33307), `LAB_LANG` (fr_FR), `LAB_ADMIN_LOGIN`, `LAB_ADMIN_PASS`, `LAB_IDLE_TIMEOUT` (14400). The default ports differ from the QontoSync lab, so both can run side by side.
- **Imported production dump**: `dev/lab/var/db-prefix` exists only when the lab was filled with `up.sh --import`. Check it before any action other than plain `up.sh` / `down.sh`. If it exists:
  - never run `up.sh --reset`, `up.sh --import` or the lab tests without the user's explicit agreement: they destroy or alter the imported data;
  - the data is real and personal: print only structure, settings and aggregates;
  - use a second lab for tests and screenshots (next point).
- **Second lab**, leaving the main one untouched (other ports, copy of the working tree, shared tools). `<dir>` is a new empty folder with a short path, outside the repository:
  ```bash
  tar --exclude=./.git --exclude=./dev/lab/var --exclude=./dev/dolibarr --exclude=./dev/tools --exclude=./dev/php -cf - . | tar -x -C <dir>
  for d in dolibarr tools php; do ln -s "$PWD/dev/$d" "<dir>/dev/$d"; done
  cd <dir> && export LAB_HTTP_PORT=8194 LAB_DB_PORT=33407   # same ports for up.sh, browse.sh, the tests and down.sh
  dev/lab/up.sh                                             # redo the tar after a code change; dev/lab/down.sh, then delete <dir>
  ```
- Add any new external-facing module to `lib/sanitize.sql`.
- The lab company is French (country FR, currency EUR).
- **DoliFisc is a copy, not a link**: `up.sh` copies the working tree into `dev/lab/var/dolibarr/htdocs/custom/dolifisc/` (same exclusions as `dev/packager.sh`). **Re-run `dev/lab/up.sh` after every code change** before testing; it only recopies the module and restarts what is stopped. Never edit files under `dev/lab/var/`: they are overwritten and are not the source.
- `up.sh` activates `modDoliFisc` (and the modules it depends on) once `core/modules/modDoliFisc.class.php` exists; before that, it sets up Dolibarr without it.
- Dolibarr is copied once, at install. To test a newer mirror after `sync-refs.py`, use `up.sh --reset` (or a second lab if a dump was imported).
- `up.sh` without options is idempotent: each step is skipped when already done, so it is always safe to run.
- Logs in `dev/lab/var/log/`: `php-error.log` (PHP errors and warnings of web requests, empty when all is well: check it after testing a page), `php-server.log` (requests), `mariadb.log`, `dolibarr-install.log`, `configure.log`.
- Database: `dev/tools/mariadb/bin/mariadb --no-defaults -h127.0.0.1 -P33307 -udolibarr -p"$(cat dev/lab/var/db-password)" dolibarr` (tables prefixed `llx_`, or by the content of `dev/lab/var/db-prefix` after an import).
- HTTP checks with curl (an imported lab logs in automatically: skip the login): fetch the login form token, post it, then reuse the cookie jar:
  ```bash
  J=$(mktemp); B=http://127.0.0.1:8094
  T=$(curl -s -c "$J" -b "$J" "$B/index.php" | grep -o 'name="token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
  curl -s -c "$J" -b "$J" -o /dev/null --data-urlencode "token=$T" -d "actionlogin=login&loginfunction=loginfunction&username=admin&password=admin" "$B/index.php"
  curl -s -b "$J" -o /dev/null -w "%{http_code}\n" "$B/custom/dolifisc/index.php"
  ```
- Run module code from the CLI against the lab: `dev/php/php -d curl.cainfo=dev/lab/var/run/ca-bundle.pem script.php` (the script requires `dev/lab/var/dolibarr/htdocs/master.inc.php`).
- It runs the PHP of `dev/php/` (latest by default). To test the 8.2 minimum: `dev/setup/fetch-php.sh --version 8.2.30`, then `dev/lab/down.sh && dev/lab/up.sh` (this replaces the PHP used by the code checks too).
- **Stopping works from any environment.** VS Code runs as a Flatpak: processes started in its terminal (or by Claude Code) live in another PID namespace than those started in a normal host terminal, while the filesystem and the 127.0.0.1 ports are shared. So `up.sh` also starts a small watcher (`dev/lab/lib/watch.sh`, log `dev/lab/var/log/watch.log`) in the same namespace as the lab. `down.sh` creates `dev/lab/var/run/stop`; the watcher (checks every 2 s) then stops the web server and MariaDB, removes the PID files and exits. `down.sh` also stops what it can see itself (PID files, MariaDB through its shared socket) and says "Lab arrêté" only once the ports are really closed.
- **Idle auto-stop**: every web request touches `dev/lab/var/run/last-request` (`lib/server-prepend.php`); the watcher stops the lab when that file is older than `LAB_IDLE_TIMEOUT` seconds (default 14400 = 4 h, `0` disables; read when `up.sh` starts the watcher: `LAB_IDLE_TIMEOUT=600 dev/lab/up.sh`). The reason of any stop is in `watch.log`. If the lab stopped by itself, just run `up.sh` again.
- **If `down.sh` fails** (exit 1, "Le lab répond encore sur le(s) port(s) ..."): the lab runs in another environment without a watcher (e.g. started by an older `up.sh`), and its PIDs are invisible from here. Do not delete PID files; ask the user to copy into a terminal of the host machine the `kill $(ss -ltnp | ...)` command printed by `down.sh` (it kills every PID listening on the lab ports, including the workers of the PHP web server, with a plain `kill`), then to run `dev/lab/down.sh` again to clean up. `ss`, `fuser` and `lsof` are not available inside the Flatpak sandbox: probe ports with bash `/dev/tcp` or curl.
- `up.sh` on a lab already running from another environment (ports answer, PIDs invisible) starts no second instance, never a second MariaDB on the same data, and says so; the module copy and the PHP CLI configuration still run.
- Stop the lab with `dev/lab/down.sh` when your task is done, unless the user wants it kept running.
- Not available on arm64 (MariaDB publishes no arm64 Linux archive).

## Headless Browser (`dev/lab/browse.sh`)

Use it to **see** what a lab page looks like and to catch front-end errors, after any change to pages, JS (`js/`) or CSS (`css/`): open the page, then read the PNG it prints with the Read tool. `curl` only shows the HTML; this runs the JavaScript and the AJAX calls.

- Install: `dev/setup/fetch-tools.sh browser` (`chrome-headless-shell` from Chrome for Testing in `dev/tools/chrome-headless-shell/`, a standalone Python from python-build-standalone in `dev/tools/python/`, Playwright in the venv `dev/tools/playwright/` built on that Python, and Liberation fonts in `dev/tools/fonts/` only when the system has no font; all pinned and SHA256 checked; Playwright downloads no browser). The lab must be running (`dev/lab/up.sh`, re-run after code changes); `browse.sh` says so when it is not.
- **Not fully self-contained**, unlike PHP and Biome: it does not depend on the system Python, but Chromium needs glibc 2.28+, system shared libraries (NSS, GLib, ATK, X11/xcb, libgbm, ALSA, libudev...; no display needed) and `tar`/`gzip`. These cannot be downloaded. `fetch-tools.sh browser` checks them at every run (even when already installed): it lists missing libraries with the Fedora `dnf` command, installs the Liberation fonts when the system has none, and starts Chromium once. When the browser fails, run it and report its diagnosis to the user: never install system packages yourself. `browse.sh` refuses to start when a library is missing or when the venv is broken (re-run `fetch-tools.sh browser`).
- **Imported production dump** (`up.sh --import`): pages hold real personal data. Do not read screenshots, `--text` or `--html` of business pages (third parties, invoices, declarations...): keep to settings pages, or use `--no-shot` with `--eval` on structure only. For visual checks, use a second lab (see above).
- Chromium runs with `--no-sandbox` (Playwright default; user namespaces are often unavailable, e.g. in Flatpak): only open lab pages or trusted URLs with it.
- It logs in as `admin` when the login form shows up (session kept in `dev/lab/var/browser/`), opens the page, waits until no request has been pending for 500 ms (AJAX included, 10 s max), runs the actions in command-line order, takes a screenshot into `dev/lab/var/screenshots/<page>.png`, and prints every problem seen: `console.error`/`console.warning`, uncaught JS exceptions, failed requests, HTTP ≥ 400 responses, new lines of `dev/lab/var/log/php-error.log`. Exit 0 when the page displayed (even with problems), 1 on a timeout or navigation error (then `screenshots/error.png` shows the state).

```bash
dev/lab/browse.sh custom/dolifisc/index.php                              # screenshot + problem report
dev/lab/browse.sh custom/dolifisc/index.php --full --size 390x844 -o dev/lab/var/screenshots/mobile.png
dev/lab/browse.sh custom/dolifisc/index.php --text '.fiche' --no-shot     # visible text only
dev/lab/browse.sh custom/dolifisc/admin/setup.php --eval "document.querySelectorAll('select').length" --no-shot
```

- Options: `--full` (whole page height), `--size 390x844` (viewport, default 1440x900), `--element SEL` (screenshot one element), `--dark`, `--no-shot`, `--no-login`, `--text [SEL]`, `--html [SEL]`, `--timeout S`. Actions, run in order and repeatable: `--click SEL`, `--fill SEL=VALUE`, `--select SEL=VALUE` (value or label; works on selects hidden by select2), `--press KEY`, `--wait SEL`, `--wait-ms N`, `--eval JS` (prints the JSON result; promises are awaited), `--goto PAGE`, `--shot NAME` (intermediate screenshot). Dialogs (`confirm`, `alert`) are accepted and printed. `dev/lab/browse.sh --help` lists them all.
- Selectors are Playwright selectors (CSS, `text=...`, `:has-text()`). Dolibarr buttons are often `<input type="submit" value="...">`, not `<button>`, and the left menu has its own « Rechercher » field: prefer ids or `input[value=...]`, and when unsure list the candidates first with `--eval "[...document.querySelectorAll('input[type=submit], button')].map(e => e.outerHTML)" --no-shot`.
- The PHP built-in server serves the nearest parent `index.php` for a missing page, instead of a 404: check the URL printed on the `🌐` line.

## Release Zip

`dev/packager.sh` builds `dev/module_dolifisc-<version>.zip` from the current commit (`git archive HEAD`), reading the version from `core/modules/modDoliFisc.class.php`. It refuses a dirty working tree and checks that `VERSION` names an existing tag. It strips `.agents/`, `.claude/`, `AGENTS.md`, `.gitignore`, `VERSION`, `dev/` and `docs/`.

## How to Use the Dolibarr Reference

- Inspect `dev/dolibarr/htdocs/` for core classes, hooks, triggers, module descriptor patterns (`core/modules/DolibarrModules.class.php`, `modulebuilder/template/`) and accounting/tax APIs matching the latest stable release.
