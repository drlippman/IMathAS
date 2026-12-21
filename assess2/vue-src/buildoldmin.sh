#!/bin/bash

rm ../../javascript/assessment_min.js

declare -a filename
filename[0]=javascript/general
filename[1]=javascript/mathparser
filename[2]=javascript/AMhelpers
filename[3]=javascript/confirmsubmit
filename[4]=javascript/drawing
filename[5]=javascript/eqntips

for name in ${filename[@]}; do
  echo Minifying ${name}
  ./node_modules/.bin/terser ../../${name}.js --mangle --compress >> ../../javascript/assessment_min.js
done

# bump the cache version on every reference to assessment_min.js
REPO=../..
ver="$(date +%m%d%y)$(sha1sum $REPO/javascript/assessment_min.js | cut -c1-6)"
files=$(git -C "$REPO" grep -lE "assessment_min\.js\?v=[0-9]{6}")
echo "updating $(echo "$files" | grep -c .) file(s) to assessment_min.js?v=${ver}"
# perl (not sed -i) so CRLF line endings are preserved
(cd "$REPO" && echo "$files" | tr '\n' '\0' | \
  V="$ver" xargs -0 -r perl -pi -e 's/(?<![\w.])assessment_min\.js\?v=\d{6}\w*/assessment_min.js?v=$ENV{V}/g')
