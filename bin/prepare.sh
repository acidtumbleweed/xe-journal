#!/usr/bin/env bash
# Makes app/: xepress at the version pinned in xepress.ref, with xe-journal's own parts laid over it (phpxe-desktop.json,
# the icon, themes/journal, content/journal), its Composer packages installed. Run it after a pull or a change to
# xepress.ref; then `phpxe-desktop run app` to try it, or bin/release.sh to build it.
#
#   bin/prepare.sh            XEPRESS_REPO = where to clone xepress from (default GitHub; a local checkout works too)
set -euo pipefail
here=$(cd "$(dirname "$0")/.." && pwd)
ref=$(tr -d '[:space:]' < "$here/xepress.ref")
repo=${XEPRESS_REPO:-https://github.com/acidtumbleweed/xepress}
app="$here/app"

if [ ! -d "$app/.git" ]; then
    git clone -q "$repo" "$app"
fi
if ! git -C "$app" cat-file -e "$ref^{commit}" 2>/dev/null; then
    git -C "$app" fetch -q --tags "$repo"
    git -C "$app" fetch -q "$repo" "$ref" 2>/dev/null || true
fi
# app/ is made from these files: anything changed in it by hand is put back.
git -C "$app" checkout -q -f --detach "$ref"
git -C "$app" clean -q -f -d -e vendor/ -e build/

cp "$here/phpxe-desktop.json" "$here/icon.png" "$app/"
rm -rf "$app/themes/journal" "$app/content/journal"
cp -R "$here/themes/journal" "$app/themes/journal"
cp -R "$here/content/journal" "$app/content/journal"

(cd "$app" && COMPOSER_NO_INTERACTION=1 composer install --no-dev --optimize-autoloader --no-progress -q)
echo "Ready: xepress $ref + xe-journal in $app"
