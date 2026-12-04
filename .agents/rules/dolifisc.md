---
trigger: always_on
---

# DoliFisc Project Rules

These rules apply to the entire DoliFisc repository and override conflicting instructions from generic Dolibarr skills (`skill-doli-*`).

## Platform & PHP
- Target **Dolibarr 24–25** and **PHP 8.2+**.
- **French audience only**: the module is for French companies (French tax rules, country FR, currency EUR). Do not add support for other countries, languages or currencies unless the user asks.
- Module directory and key: `dolifisc` (descriptor `core/modules/modDoliFisc.class.php`, class `modDoliFisc`).
- PHP 8.x syntax is allowed. Only add `declare(strict_types=1);` on new, self-contained classes where all external inputs/returns are strictly typed (Dolibarr core APIs and DB rows often return strings or `null`).
- Never commit or push unless the user explicitly asks.

## Security & Dolibarr APIs
- Enforce multi-entity isolation (`entity IN (getEntity(...))`) before reading or mutating data.
- Enforce Dolibarr permissions (`$user->hasRight('dolifisc', ...)`), `socid` restrictions for external users, and CSRF validation (`currentToken()` / `newToken()`) on every state-changing action.
- Prevent SQL injection strictly: cast integers with `(int)`, floats with `(float)`, escape strings with `$this->db->escape()`, and always use `$this->db->prefix()` (or `MAIN_DB_PREFIX`).
- Escape dynamic HTML output and attributes with `dol_escape_htmltag()`.
- Prefer Dolibarr wrappers and helpers: `getURLContent()` (never raw cURL), `isModEnabled()`, `getDolGlobalString()`, `getDolGlobalInt()`, `getDolGlobalBool()`, `GETPOST()`, `GETPOSTINT()`.

## Translations & Language (Overrides Dolibarr Core Transifex Rule)
- DoliFisc does **not** use Transifex and ships **French only**: a single file, `langs/fr_FR/dolifisc.lang`. Do not create other locale files.
- Still go through translation keys (`$langs->trans('PascalCaseKey')`), never hard-coded UI strings: Dolibarr falls back from any `fr_XX` locale to `fr_FR`.
- Write UI texts, messages and user documentation in French. Code identifiers stay in English, following Dolibarr conventions.

## Documentation
- User and developer documentation lives in `docs/`, in French. When a change affects what users see or do (setting, page, permission, message, dev tool), update the matching page in the same change. `README.md` stays short, in French, and links to `docs/`.
- `docs/` is excluded from the release zip by `dev/packager.sh`.

## Local References & Packaging
- Consult the local Dolibarr reference (`dev/dolibarr/`) per `.agents/skills/dolifisc/SKILL.md` before searching the web.
- Keep all dev-only tooling inside `.agents/` or `dev/` so `dev/packager.sh` cleanly excludes it from release zips.
- The root `VERSION` file is the latest **published** release, read on `main` by installed instances (`url_last_version`). Never raise it along with `$this->version`: only after the release is tagged and published.
