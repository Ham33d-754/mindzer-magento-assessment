#!/usr/bin/env bash
# Part 3: measures a category page with the ORIGINAL EcoRating code ("before") and/or the FIXED code ("after").
#
# Run in Ubuntu from the project root (~/Sites/magento):
#   bash scripts/measure-part3.sh [before|after|both] [category-url]      (default: both, women/tops-women.html)
# Results are printed and appended to part3-timings.txt.
#
# For each version it:
#   1. puts that EcoRating version in place (the original comes from the commit before the fix, 0bebcaf~1),
#   2. recompiles dependency injection (the two versions have different constructors, and the store uses
#      compiled DI after setup:di:compile, so switching without recompiling breaks the page),
#   3. times 5 requests with full_page + block_html caches DISABLED (the cost of rendering the page),
#   4. times 5 requests with the caches ENABLED and shows the X-Magento-Cache-Debug header (HIT / MISS).
# The original code takes about 30 s per request, so "before" takes about 6 minutes.
# At the end (also after Ctrl+C or an error) the fixed code is restored and recompiled. Nothing is committed.

set -euo pipefail

MODE="${1:-both}"
URL="${2:-https://magento.test/women/tops-women.html}"
MODULE_DIR="src/app/code/Mindzer/EcoRating"
ORIGINAL_REF="0bebcaf~1"
OUT="part3-timings.txt"

case "$MODE" in
    before|after|both) ;;
    *) echo "Usage: bash scripts/measure-part3.sh [before|after|both] [category-url]" >&2; exit 1 ;;
esac

magento() { docker compose exec -T phpfpm bin/magento "$@"; }

if [ -n "$(git status --porcelain -- "$MODULE_DIR")" ]; then
    echo "Uncommitted changes in $MODULE_DIR. Commit or discard them first." >&2
    exit 1
fi

# Log everything to the terminal and to $OUT (in this shell, so the cleanup below sees SWITCHED).
exec > >(tee -a "$OUT") 2>&1

# 1 while the compiled code may not match the fixed EcoRating code.
SWITCHED=1
cleanup() {
    git checkout HEAD -- "$MODULE_DIR"
    if [ "$SWITCHED" = 1 ]; then
        echo "Restoring the fixed EcoRating code and recompiling..." >&2
        magento setup:di:compile > /dev/null 2>&1 || echo "setup:di:compile failed: run it by hand." >&2
        magento cache:flush > /dev/null 2>&1 || true
    fi
}
trap cleanup EXIT
trap 'exit 130' INT TERM   # Ctrl+C: exit, which runs cleanup

time_requests() {
    local label="$1"
    curl -sk -o /dev/null "$URL" || true   # warm-up request, not counted
    for i in 1 2 3 4 5; do
        curl -sk -o /dev/null -D /tmp/part3-headers \
            -w "  $label run $i: HTTP %{http_code}, time to first byte %{time_starttransfer}s" "$URL"
        cache="$(grep -i '^x-magento-cache-debug' /tmp/part3-headers | tr -d '\r' | awk '{print $2}' || true)"
        echo "${cache:+, cache $cache}"
    done
}

measure() {
    local name="$1"
    echo
    echo "=== $name ==="
    echo "  recompiling (about 1 minute)..."
    magento setup:di:compile > /dev/null 2>&1
    magento cache:flush > /dev/null 2>&1

    magento cache:disable full_page block_html > /dev/null 2>&1
    time_requests "$name, caches off"

    magento cache:enable full_page block_html > /dev/null 2>&1
    magento cache:flush full_page block_html > /dev/null 2>&1
    time_requests "$name, caches on "
}

echo
echo "Part 3 timings for $URL (mode: $MODE, code at $(git rev-parse --short HEAD))"
echo "Date: $(date -u '+%Y-%m-%d %H:%M UTC')"

if [ "$MODE" != after ]; then
    git checkout "$ORIGINAL_REF" -- "$MODULE_DIR"
    measure "BEFORE (original code)"
    git checkout HEAD -- "$MODULE_DIR"
fi
if [ "$MODE" != before ]; then
    measure "AFTER (fixed code)"
    SWITCHED=0
fi

echo
echo "Saved to $OUT"
