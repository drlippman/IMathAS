#!/bin/bash

# builds minified tinymce plugins
declare -a plugin
plugin[0]=ableplayer
plugin[1]=asciimath
plugin[2]=asciisvg
plugin[3]=attach
plugin[4]=drawing
plugin[5]=mathquill
plugin[6]=snippet

for name in ${plugin[@]}; do
  echo Minifying ${name}
  ./node_modules/.bin/terser ../../tinymce8/plugins/${name}/plugin.js --mangle --compress --output ../../tinymce8/plugins/${name}/plugin.min.js
done

# bump the tinymce cache_suffix in general.js, then the general.js
# version in header.php
REPO=../..
ver="$(date +%m%d%y)$(cat $REPO/tinymce8/plugins/*/plugin.min.js | sha1sum | cut -c1-6)"
echo "updating cache_suffix in general.js to ?v=${ver}"
V="$ver" perl -pi -e 's/(cache_suffix:\s*\x27\?v=)[^\x27]*\x27/$1$ENV{V}\x27/' $REPO/javascript/general.js
ver="$(date +%m%d%y)$(sha1sum $REPO/javascript/general.js | cut -c1-6)"
echo "updating general.js in header.php to ?v=${ver}"
# perl (not sed -i) so CRLF line endings are preserved
V="$ver" perl -pi -e 's/(?<![\w.])general\.js\?v=\d{6}\w*/general.js?v=$ENV{V}/g' $REPO/header.php
