#!/bin/bash
#
# Full rebuild: updates npm packages, rebuilds all minified JS, the macro
# search index, the Vue apps and the CodeMirror 6 bundle, then bumps the
# cache-busting version strings.
#
# Usage: ./buildall.sh   (from anywhere)

set -e

cd "$(dirname "$0")"
VUESRC=$(pwd)
ROOT=$(cd ../.. && pwd)

echo "=== npm update (vue-src)"
npm update

echo "=== buildmin.sh"
./buildmin.sh

echo "=== buildoldmin.sh"
./buildoldmin.sh

echo "=== buildtinyplugins.sh"
./buildtinyplugins.sh

echo "=== buildmacroindex.php"
php buildmacroindex.php

echo "=== npm run build"
npm run build

echo "=== npm run build:basic"
npm run build:basic

echo "=== cm6: npm update && npm run build"
cd "$ROOT/javascript/cm6"
npm update
npm run build

# Bump version strings.
#  - init.php $lastvueupdate is YYYYMMDD
#  - ?v=MMDDYY with an optional trailing letter (e.g. ?v=121426b) is reset to
#    ?v=MMDDYY in all tracked files.  The negative lookahead keeps this from
#    touching the 8-character hashes the Vue build puts in assess2/*.php
#    (e.g. ?v=D2RdWe8F), even if one happened to start with 6 digits.
cd "$ROOT"
NEWLONG=$(date +%Y%m%d)
NEWSHORT=$(date +%m%d%y)

echo "=== updating \$lastvueupdate to $NEWLONG"
perl -0pi -e "s/(\\\$lastvueupdate\\s*=\\s*')\\d{8}(')/\${1}$NEWLONG\${2}/" init.php
grep -n 'lastvueupdate =' init.php

echo "=== updating ?v= strings to $NEWSHORT"
git grep -lIz -E '\?v=[0-9]{6}[A-Za-z]?([^A-Za-z0-9_]|$)' |
  xargs -0 -r perl -0pi -e "s/\\?v=\\d{6}[A-Za-z]?(?![A-Za-z0-9_])/?v=$NEWSHORT/g"

echo "Files changed by version bump:"
git grep -lIz -E "\\?v=$NEWSHORT([^A-Za-z0-9_]|\$)" | tr '\0' '\n' | wc -l

echo "=== done"
