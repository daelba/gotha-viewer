#!/bin/bash
# Smoke testy pro Gotha viewer
# Usage: bash tests/smoke/smoke.sh [BASE_URL]
# Bez parametru se BASE_URL dopočítá z .env v kořeni projektu:
#   BASE = APP_DOMAIN + APP_PATH   (APP_PATH včetně /public)
# Fallback: http://127.0.0.1:8080 (vestavěný PHP server).
#
# Pozn.: RESTful URL jsou implementovány v index.php routeru, takže fungují
# i s vestavěným PHP serverem (php -S -t public), i bez .htaccess.

set -u

ENV_FILE="$(cd "$(dirname "$0")/../.." && pwd)/.env"

if [ -n "${1:-}" ]; then
    BASE="$1"
elif [ -r "$ENV_FILE" ]; then
    APP_DOMAIN=$(grep -E '^APP_DOMAIN=' "$ENV_FILE" | cut -d= -f2- | tr -d '[:space:]')
    APP_PATH=$(grep -E '^APP_PATH=' "$ENV_FILE" | cut -d= -f2- | sed 's/[[:space:]]*$//')
    BASE="${APP_DOMAIN}${APP_PATH}"
    if [ "$BASE" = "" ]; then
        BASE="http://127.0.0.1:8080"
    fi
    echo "(BASE URL načtena z .env: $BASE)"
else
    BASE="http://127.0.0.1:8080"
fi
FAIL=0

check() {
    local desc="$1" url="$2" expect="${3:-200}"
    local code
    code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 40 "$url")
    if [ "$code" = "$expect" ]; then
        echo "  OK   [$code] $desc"
    else
        echo "  FAIL [$code ≠ $expect] $desc → $url"
        FAIL=1
    fi
}

check_grep() {
    local desc="$1" url="$2" needle="$3"
    if curl -s --max-time 40 "$url" | grep -q "$needle"; then
        echo "  OK   $desc"
    else
        echo "  FAIL ${desc} (nenalezeno '${needle}') → ${url}"
        FAIL=1
    fi
}

check_grep_not() {
    local desc="$1" url="$2" needle="$3"
    if curl -s --max-time 40 "$url" | grep -q "$needle"; then
        echo "  FAIL ${desc} (nalezeno zakázané '${needle}') → ${url}"
        FAIL=1
    else
        echo "  OK   $desc"
    fi
}

check_no_store() {
    local desc="$1" url="$2" headers
    headers=$(curl -fsS -D - --max-time 40 "$url" -o /dev/null)
    if printf '%s' "$headers" | grep -qi '^Cache-Control:[[:space:]]*no-store'; then
        echo "  OK   $desc"
    else
        echo "  FAIL $desc (chybí Cache-Control: no-store)"
        FAIL=1
    fi
}

echo "== Gotha viewer smoke testy @ $BASE =="
echo "POZOR: data tečou přes gotha-api; při nezatížené cache mohou některé requesty trvat déle."

check "Úvodní stránka vrací 200" "$BASE/"
check_grep "Úvodní stránka obsahuje tabulku rodů" "$BASE/" "families-table"

check "Přepnutí jazyka (de) vrací 200" "$BASE/?lang=de"

check "Kontrola integrity vrací 200" "$BASE/check"
check_no_store "Kontrola integrity se nesmí cachovat" "$BASE/check"
integrity_html=$(curl -sS --max-time 40 "$BASE/check")
for name in duplicate_wikidata spouse_parent one_way_marriage multiple_births multiple_deaths birth_after_death multiple_fathers multiple_mothers female_fathers male_mothers self_parent self_spouse same_father_mother multiple_genders parent_cycle relative_not_person child_born_before_parent child_born_after_mother_death child_long_after_father_death future_births future_deaths extreme_lifespan young_parents old_mothers old_fathers; do
    if printf '%s' "$integrity_html" | grep -q "id=\"integrity-$name\""; then
        echo "  OK   Kontrola integrity obsahuje sekci $name"
    else
        echo "  FAIL Kontrola integrity neobsahuje sekci $name"
        FAIL=1
    fi
done
qlever_count=$(printf '%s' "$integrity_html" | grep -c 'class="integrity-query-link"')
if [ "$qlever_count" = 25 ]; then
    echo "  OK   Každá kontrola má odkaz na QLever dotaz"
else
    echo "  FAIL Počet QLever odkazů je $qlever_count místo 25"
    FAIL=1
fi
warning_count=$(printf '%s' "$integrity_html" | grep -c 'class="integrity-warning"')
if [ "$warning_count" = 7 ]; then
    echo "  OK   Sedm heuristik je označeno jako upozornění"
else
    echo "  FAIL Počet upozornění je $warning_count místo 7"
    FAIL=1
fi
check_grep "Stránka integrity je scrollovatelná v hlavním obsahu" "$BASE/check" '<main class="integrity-page">'
check_grep "QLever odkaz spustí dotaz" "$BASE/check" '&amp;exec=1'
check_grep "Kontrola integrity v angličtině" "$BASE/check?lang=en" "Data integrity checks"
check_grep "Kontrola integrity v němčině" "$BASE/check?lang=de" "Datenintegrität prüfen"

# Referenční rod pro testy: Q135 (Fuggerové z Babenhausenu) — má členy se vazbami,
# takže ověří jak 200, tak obsah stromu.
FAMILY_QID="Q135"
check "Detail rodu ($FAMILY_QID) vrací 200" "$BASE/family/$FAMILY_QID"
check_grep "Detail rodu obsahuje strom nebo hlášku" "$BASE/family/$FAMILY_QID" "tree-canvas\|family.no_members\|no-members"

# Tlačítko „Aktualizovat data": /refresh musí přesměrovat zpět na stránku rodu
# s ?force=1 i bez Refereru (centrální proxy nasazuje Referrer-Policy: no-referrer).
loc=$(curl -sI --max-time 40 "$BASE/refresh?back=%2Ffamily%2F$FAMILY_QID" \
    | tr -d '\r' | sed -n 's/^[Ll]ocation:[[:space:]]*//p')
if [[ "$loc" == *"/family/$FAMILY_QID?force=1" ]]; then
    echo "  OK   /refresh?back přesměruje zpět na stránku rodu s ?force=1"
else
    echo "  FAIL /refresh?back → neočekávané Location: '$loc'"
    FAIL=1
fi

# API osoby – první node z detailu rodu
PERSON_QID=$(curl -s --max-time 40 "$BASE/family/$FAMILY_QID" | grep -oP 'data-id="(Q[0-9]+)"' | head -1 | grep -oP 'Q[0-9]+')
if [ -n "$PERSON_QID" ]; then
    check "API osoby ($PERSON_QID) vrací 200" "$BASE/api/person/$PERSON_QID"
    check_grep "API osoby vrací jméno" "$BASE/api/person/$PERSON_QID" '"name"'
else
    echo "  SKIP API osoby (rod $FAMILY_QID nemá členy)"
fi

check "API s neplatným ID vrací 400" "$BASE/api/person/XXX" 400
check "Neexistující rod vrací 404" "$BASE/family/Q9999999999" 404

# Šablona panelu (config/panel-fields.json): referenční osoba Q662 má P33 = 1800-01-13
# a zároveň P1 i P10, takže prověří české datum, sloučené tituly i skryté vlastnosti.
PANEL_QID="Q662"
check "API osoby ($PANEL_QID) vrací 200" "$BASE/api/person/$PANEL_QID"
check_grep "Šablona formátuje datum česky (13. ledna 1800)" "$BASE/api/person/$PANEL_QID" "13. ledna 1800"
check_grep "Šablona slučuje tituly (P38) do jednoho řádku" "$BASE/api/person/$PANEL_QID" '"join":", "'
check_grep_not "Šablona skrývá typ záznamu (P1)" "$BASE/api/person/$PANEL_QID" "typ záznamu"
check_grep_not "Šablona skrývá Wikidata ID entity (P10)" "$BASE/api/person/$PANEL_QID" "Wikidata ID entity"

check "CSS je dostupné" "$BASE/css/style.css"
check "JS je dostupné" "$BASE/js/app.js"
check "Ikona Wikidata je dostupná" "$BASE/icons/wikidata.svg"

# Statické testy stromu a integrity.
# PHP CLI na hostu typicky není → testy se pouštějí v kontejneru gotha-viewer.
# Pro izolované testování lze kontejner přepsat GOTHA_VIEWER_TEST_CONTAINER.
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
php_run() {
    local name="$1"
    if [ -n "${GOTHA_VIEWER_TEST_CONTAINER:-}" ]; then
        docker exec "$GOTHA_VIEWER_TEST_CONTAINER" php "/var/www/html/tests/smoke/$name" > /dev/null 2>&1
    elif docker compose -f "$PROJECT_ROOT/docker-compose.yml" ps --services --filter status=running 2>/dev/null \
        | grep -qx gotha-viewer; then
        docker compose -f "$PROJECT_ROOT/docker-compose.yml" exec -T gotha-viewer \
            php "/var/www/html/tests/smoke/$name" > /dev/null 2>&1
    elif command -v php > /dev/null 2>&1; then
        php "$SCRIPT_DIR/$name" > /dev/null 2>&1
    else
        return 127
    fi
}
for t in "$SCRIPT_DIR"/tree_*.php "$SCRIPT_DIR"/integrity_*.php; do
    [ -f "$t" ] || continue
    name=$(basename "$t")
    if php_run "$name"; then
        echo "  OK   $name"
    elif [ $? -eq 127 ]; then
        echo "  SKIP $name (php není k dispozici – ani host, ani kontejner)"
    else
        echo "  FAIL $name"
        FAIL=1
    fi
done

echo
if [ "$FAIL" = 0 ]; then
    echo "VŠECHNY SMOKE TESTY PROŠLY ✔"
    exit 0
else
    echo "NĚKTERÉ TESTY SELHALY ✘"
    exit 1
fi
