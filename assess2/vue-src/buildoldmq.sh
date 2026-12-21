#!/bin/bash

rm ../../javascript/MQbundle_min.js

declare -a filename
filename[0]=javascript/mathquill
filename[1]=javascript/mathquilled
filename[2]=mathquill/AMtoMQ

for name in ${filename[@]}; do
  echo Minifying ${name}
  ./node_modules/.bin/uglifyjs --mangle --compress hoist_vars=true \
    ../../${name}.js >> ../../javascript/MQbundle_min.js
done

# bump the cache version on every reference to MQbundle_min.js
REPO=../..
ver="$(date +%m%d%y)$(sha1sum $REPO/javascript/MQbundle_min.js | cut -c1-6)"
files=$(git -C "$REPO" grep -lE "MQbundle_min\.js\?v=[0-9]{6}")
echo "updating $(echo "$files" | grep -c .) file(s) to MQbundle_min.js?v=${ver}"
# perl (not sed -i) so CRLF line endings are preserved
(cd "$REPO" && echo "$files" | tr '\n' '\0' | \
  V="$ver" xargs -0 -r perl -pi -e 's/(?<![\w.])MQbundle_min\.js\?v=\d{6}\w*/MQbundle_min.js?v=$ENV{V}/g')
