#!/bin/sh
# Compares the RDFC-1.0 canonical forms of phil/open-badges with those of rdf-canonize, on the W3C suite, on the
# datasets of issued credentials and on random datasets (Cases.php). Needs PHP, with the monorepo's vendor/ installed,
# and Node.js with npm: run `npm install --ignore-scripts` in this directory once (doc/conformance.md, "Comparison with
# rdf-canonize"). Exits 1 when a canonical form differs.
#
# Usage: sh compare.sh [directory, a new temporary one] [count of random datasets, 500] [seed, 1]
set -eu

here=$(cd "$(dirname "$0")" && pwd)
if [ ! -d "$here/node_modules/rdf-canonize" ]; then
    echo "rdf-canonize is not installed: run 'npm install --ignore-scripts' in $here first." >&2
    exit 2
fi

work=${1:-}

if [ -z "$work" ]; then
    work=$(mktemp -d "${TMPDIR:-/tmp}/rdf-canonize.XXXXXX")
    trap 'rm -rf "$work"' EXIT
    trap 'exit 129' HUP
    trap 'exit 130' INT
    trap 'exit 143' TERM
fi

php "$here/Cases.php" "$work" "${2:-500}" "${3:-1}"
node "$here/canonize.mjs" "$work"

same=0 different=0 refused=0
for input in "$work"/*.nq; do
    case $input in *.php.nq|*.js.nq) continue ;; esac
    name=${input%.nq}

    if [ -f "$name.php.nq" ] && [ -f "$name.js.nq" ]; then
        if cmp -s "$name.php.nq" "$name.js.nq"; then
            same=$((same + 1))
        else
            different=$((different + 1))
            echo "DIFFERENT $(basename "$name"):"
            diff "$name.php.nq" "$name.js.nq" || true
        fi
    else
        # A work limit reached by one side or both: the two limits are not the same, so a refusal is listed, not failed.
        refused=$((refused + 1))
        echo "REFUSED $(basename "$name"): php $(cat "$name.php.refused" 2>/dev/null || echo canonicalized), js $(cat "$name.js.refused" 2>/dev/null || echo canonicalized)"
    fi
done

echo "$same identical, $different different, $refused refused by one side or both, in $work"
[ "$different" -eq 0 ]
