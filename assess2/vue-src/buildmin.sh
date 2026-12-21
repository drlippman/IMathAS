#!/bin/bash

# repo root, relative to this script's directory
REPO=../..

declare -a filename
filename[0]=javascript/drawing
filename[1]=javascript/AMhelpers2
filename[2]=javascript/eqntips
filename[3]=mathquill/AMtoMQ
filename[4]=mathquill/mqeditor
filename[5]=mathquill/mqedlayout
filename[6]=javascript/mathparser
filename[7]=javascript/ASCIIMathML
filename[8]=javascript/ASCIIsvg
filename[9]=javascript/ASCIIMathTeXImg
filename[10]=javascript/rubric

# print the sha1 of a file, or nothing if it doesn't exist
filehash() {
  if [ -f "$1" ]; then
    sha1sum "$1" | cut -d' ' -f1
  fi
}

# If a minified file changed, update every tracked reference to
# basename?v=MMDDYY... across the repo to basename?v=MMDDYY<shorthash>
# usage: bumpversion path/relative/to/repo/foo_min.js oldhash
bumpversion() {
  local file=$1
  local oldhash=$2
  local newhash=$(filehash "$REPO/$file")
  if [ "$oldhash" == "$newhash" ]; then
    return
  fi
  local base=$(basename "$file")
  local ver="$(date +%m%d%y)${newhash:0:6}"
  local files=$(git -C "$REPO" grep -lE "${base//./\\.}\?v=[0-9]{6}")
  if [ -z "$files" ]; then
    echo "  ${base} changed; no versioned references found"
    return
  fi
  echo "  ${base} changed; updating $(echo "$files" | wc -l) file(s) to v=${ver}"
  # perl (not sed -i) so CRLF line endings are preserved
  (cd "$REPO" && echo "$files" | tr '\n' '\0' | \
    B="$base" V="$ver" xargs -0 perl -pi -e 's/(?<![\w.])\Q$ENV{B}\E\?v=\d{6}\w*/$ENV{B}?v=$ENV{V}/g')
}

for name in ${filename[@]}; do
  echo Minifying ${name}
  oldhash=$(filehash "$REPO/${name}_min.js")
  ./node_modules/.bin/terser ../../${name}.js --mangle --compress --output ../../${name}_min.js
  bumpversion "${name}_min.js" "$oldhash"
done

oldhash=$(filehash "$REPO/javascript/assess2_min.js")
rm ../../javascript/assess2_min.js
for i in {0..5}; do
  echo "adding ${filename[$i]} to assess2_min.js";
  cat ../../${filename[$i]}_min.js >> ../../javascript/assess2_min.js
done
# assess2_min.js is versioned by $lastvueupdate in init.php
newhash=$(filehash "$REPO/javascript/assess2_min.js")
if [ "$oldhash" != "$newhash" ]; then
  ver="$(date +%Y%m%d)${newhash:0:6}"
  echo "  assess2_min.js changed; updating \$lastvueupdate in init.php to ${ver}"
  V="$ver" perl -pi -e 's/^(\$lastvueupdate\s*=\s*)\x27[^\x27]*\x27/$1\x27$ENV{V}\x27/' "$REPO/init.php"
fi
