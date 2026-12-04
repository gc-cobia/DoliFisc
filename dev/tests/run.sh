#!/bin/bash
# Tests de DoliFisc.
#
# Usage (depuis n'importe quel dossier) :
#   dev/tests/run.sh unit          fonctions pures (sans lab)
#   dev/tests/run.sh lang          clés de traduction utilisées et définies (sans lab)
#   dev/tests/run.sh seed          jeu de données dans le lab (dev/lab/up.sh d'abord)
#   dev/tests/run.sh integration   déclarations calculées dans le lab, avec les valeurs attendues
#   dev/tests/run.sh http          pages, actions et droits par HTTP
#   dev/tests/run.sh pdf [dossier] PDF avec toutes les cases remplies (sans lab après le premier lancement)
#   dev/tests/run.sh all           unit, lang, seed, integration, http
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
DEV="$(cd "$DIR/.." && pwd -P)"
PHP="$DEV/php/php"

run_php() {
    local args=()
    [ -f "$DEV/lab/var/run/ca-bundle.pem" ] && args+=(-d "curl.cainfo=$DEV/lab/var/run/ca-bundle.pem")
    "$PHP" "${args[@]}" -d display_errors=1 -d error_reporting=E_ALL "$@"
}

case "${1:-all}" in
    unit)        run_php "$DIR/unit.php" ;;
    lang)        run_php "$DIR/lang.php" ;;
    seed)        run_php "$DIR/seed.php" ;;
    integration) run_php "$DIR/integration.php" ;;
    http)        python3 -I "$DIR/http_test.py" ;;
    pdf)         run_php "$DIR/pdf_fill.php" "${2:-$DEV/.tmp-tests}" "${@:3}" ;;
    all)
        for step in unit lang seed integration http; do
            echo "=== $step ==="
            "${BASH_SOURCE[0]}" "$step"
        done
        ;;
    *) sed -n '2,12p' "${BASH_SOURCE[0]}"; exit 1 ;;
esac
