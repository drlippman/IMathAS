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

echo "=== done"
