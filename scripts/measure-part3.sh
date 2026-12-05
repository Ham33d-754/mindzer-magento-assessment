#!/usr/bin/env bash
# Part 3: measures a category page with the ORIGINAL EcoRating code ("before") and the FIXED code ("after").
#
# Run in Ubuntu from the project root (~/Sites/magento):   bash scripts/measure-part3.sh [category-url]
# Results are printed and saved to part3-timings.txt.
#
# For each version it:
#   1. puts that EcoRating version in place (the original comes from the commit before the fix, 0bebcaf~1),
#   2. recompiles dependency injection (the two versions have different constructors, and the store uses
#      compiled DI after setup:di:compile, so switching without recompiling breaks the page),
#   3. times 5 requests with full_page + block_html caches DISABLED (the cost of rendering the page),
#   4. times 5 requests with the caches ENABLED and shows the X-Magento-Cache-Debug header (HIT / MISS).
# At the end the fixed code is restored and recompiled. Nothing is committed.

set -euo pipefail

URL="${1:-https://magento.test/women/tops-women.html}"
MODULE_DIR="src/app/code/Mindzer/EcoRating"
ORIGINAL_REF="0bebcaf~1"
OUT="part3-timings.txt"

magento() { docker compose exec -T phpfpm bin/magento "$@"; }

if [ -n "$(git status --porcelain -- "$MODULE_DIR")" ]; then
    echo "Uncommitted changes in $MODULE_DIR. Commit or discard them first." >&2
    exit 1
fi

restore_fixed() {
    git checkout HEAD -- "$MODULE_DIR"
}
trap restore_fixed EXIT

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
    echo "=== $name ($(git rev-parse --short HEAD):$MODULE_DIR) ==="
    magento setup:di:compile > /dev/null
    magento cache:flush > /dev/null

    magento cache:disable full_page block_html > /dev/null
    time_requests "$name, caches off"

    magento cache:enable full_page block_html > /dev/null
    magento cache:flush full_page block_html > /dev/null
    time_requests "$name, caches on "
}

{
    echo "Part 3 timings for $URL"
    echo "Date: $(date -u '+%Y-%m-%d %H:%M UTC')"

    git checkout "$ORIGINAL_REF" -- "$MODULE_DIR"
    measure "BEFORE (original code)"

    restore_fixed
    measure "AFTER (fixed code)"

    echo
    echo "Check: git status for $MODULE_DIR (must be empty):"
    git status --short -- "$MODULE_DIR"
} 2>&1 | tee "$OUT"

echo
echo "Saved to $OUT"
