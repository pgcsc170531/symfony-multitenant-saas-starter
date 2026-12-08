#!/usr/bin/env bash
#
# Compile the CI3 application's Tailwind stylesheet.
#
#   bash tools/build-css.sh
#
# Replaces the browser JIT (`assets/js/tailwind.js`, 451 KB executed on every
# page load) with a static file every screen links. Run it after changing a view,
# then bump CACHE in sw.js so offline devices pick the new file up.
#
# The output IS committed — a customer install must never need Node.
set -euo pipefail

cd "$(dirname "$0")/.."

TAILWIND_BIN="${TAILWIND_BIN:-/home/ibrahim/projects/paysync/node_modules/.bin/tailwindcss}"

if [ ! -x "$TAILWIND_BIN" ]; then
    echo "Tailwind CLI not found at $TAILWIND_BIN" >&2
    echo "Install it (npm i -D tailwindcss@3) or set TAILWIND_BIN." >&2
    exit 1
fi

"$TAILWIND_BIN" -c tailwind.config.js -i assets/css/tailwind.src.css \
    -o assets/css/tailwind.build.css --minify

printf 'assets/css/tailwind.build.css  %s bytes\n' "$(wc -c < assets/css/tailwind.build.css)"
