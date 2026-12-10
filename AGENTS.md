# DoliFisc – Agent Instructions

Dolibarr module (Dolibarr 24–25, PHP 8.2+) for French companies only: French UI (`fr_FR` only) and docs.

- **Read first and follow:** [`.agents/rules/dolifisc.md`](.agents/rules/dolifisc.md) (conventions, security, translations, packaging). It overrides generic Dolibarr skills (`skill-doli-*`).
- **Local reference** (Dolibarr core sources and official Dolibarr skills): see [`.agents/skills/dolifisc/SKILL.md`](.agents/skills/dolifisc/SKILL.md). If `dev/dolibarr/` is missing, run `python3 dev/setup/sync-refs.py --if-older-than 7d` and consult it before searching the web.
- **Local test lab**: `dev/lab/up.sh` starts a disposable Dolibarr with DoliFisc on `http://127.0.0.1:8094` (admin/admin), without containers; `dev/lab/down.sh` stops it. DoliFisc is copied into it: re-run `up.sh` after each code change. Details in the same `SKILL.md`.
- **Headless browser**: `dev/lab/browse.sh <page> [actions]` opens a lab page logged in, takes a screenshot (read it to check the rendering) and reports JS console errors, failed requests and new PHP errors; install it with `dev/setup/fetch-tools.sh browser`. Use it after changing pages, JS or CSS. Details in the same `SKILL.md`.
- **Never commit or push** unless the user explicitly asks.
- Keep dev-only tooling inside `.agents/` or `dev/` (plus this file and `.claude/`, which `dev/packager.sh` strips from release zips).
