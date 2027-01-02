#!/bin/bash
# Builds dist/liberonda-forms.zip with what a site needs, plus the readable sources of the built scripts.
# "build.sh --no-build" packs the files as they are.
set -euo pipefail
cd "$(dirname "$0")"

SLUG="liberonda-forms"
header="$(sed -n 's/^ \* Version:[[:space:]]*//p' liberonda-forms.php)"
constant="$(sed -n "s/^define( 'LIBERONDA_FORMS_VERSION', '\(.*\)' );/\1/p" liberonda-forms.php)"
stable="$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt)"
if [ -z "$header" ] || [ "$header" != "$constant" ] || [ "$header" != "$stable" ]; then
	echo "Versions differ: header '$header', constant '$constant', stable tag '$stable'." >&2
	exit 1
fi

[ "${1:-}" = "--no-build" ] || npm run build

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p dist "$STAGE/$SLUG/tools"

# A fixed list: a new file of work in the root never slips into the plugin.
for item in liberonda-forms.php uninstall.php readme.txt LICENSE includes templates blocks assets languages src package.json package-lock.json; do
	if [ ! -e "$item" ]; then
		echo "Missing: $item" >&2
		exit 1
	fi
	cp -R "$item" "$STAGE/$SLUG/"
done
cp tools/build.mjs tools/pdf-lib.mjs tools/pdf-fonts.mjs "$STAGE/$SLUG/tools/"

find "$STAGE/$SLUG" \( -name '.*' -o -name '*.map' -o -name '*~' \) -prune -exec rm -rf {} +
chmod -R u=rwX,go=rX "$STAGE/$SLUG"

rm -f "dist/$SLUG.zip"
( cd "$STAGE" && zip -qrX "$SLUG.zip" "$SLUG" )
mv "$STAGE/$SLUG.zip" "dist/$SLUG.zip"
echo "dist/$SLUG.zip $header ($(du -h "dist/$SLUG.zip" | cut -f1), $(unzip -Z1 "dist/$SLUG.zip" | grep -vc '/$') files)"
