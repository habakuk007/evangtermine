#!/usr/bin/env bash
# Builds the documentation site with both versions: the released one at the root, the next one in next/.
#
# Usage: bash .github/docs-site/build.sh <checkout of the released version> <checkout of the next version> <output folder>
# Picker, banner and styles come from the folder of this script for both, so a fix does not wait for a release.
# Needs: pip install -r docs/requirements.txt. Works on copies, the checkouts stay as they are.
set -euo pipefail

released="$(cd "$1" && pwd)"
next="$(cd "$2" && pwd)"
mkdir -p "$3"
out="$(cd "$3" && pwd)"
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
url="$(sed -n 's/^site_url: *//p' "$next/mkdocs.yml" | tr -d '\r')"
[ -n "$url" ] || { echo "site_url is missing in mkdocs.yml"; exit 1; }
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

version_of() {
	sed -n 's/^ \* Version: *\([0-9.]*\).*/\1/p' "$1/evangtermine.php" | head -n 1
}

# build <checkout> <channel> <folder below the root>
build() {
	local dir="$work/$2"
	mkdir -p "$dir"
	cp -R "$1/docs" "$1/mkdocs.yml" "$dir/"
	cp "$here/versions.js" "$here/versions.css" "$dir/docs/assets/"
	cp -R "$here/overrides" "$dir/overrides"
	cat > "$dir/site.yml" <<YAML
INHERIT: mkdocs.yml
site_url: $url$3
theme:
  custom_dir: overrides
extra:
  channel: $2
  released: $url
extra_css:
  - assets/versions.css
extra_javascript:
  - assets/matomo.js
  - assets/versions.js
YAML
	( cd "$dir" && mkdocs build --strict -f site.yml -d "$dir/site" )
	mkdir -p "$out/$3"
	cp -R "$dir/site/." "$out/$3"
}

# The theme ignores a missing override without a warning: banner, noindex and picker would be gone unnoticed.
check() {
	grep -q 'assets/versions.js' "$1" || { echo "No version picker in $1"; exit 1; }
	if grep -q 'name="robots" content="noindex"' "$1"; then found=yes; else found=no; fi
	[ "$found" = "$2" ] || { echo "noindex in $1: $found, expected: $2"; exit 1; }
}

build "$released" released ""
build "$next" next "next/"
check "$out/index.html" no
check "$out/next/index.html" yes

version="$(version_of "$released")"
[ -n "$version" ] || { echo "No version in evangtermine.php"; exit 1; }
cat > "$out/versions.json" <<JSON
[
	{ "path": "", "title": "$version", "name": "$version (veröffentlichte Version)" },
	{ "path": "next/", "title": "Nächste", "name": "Nächste Version (in Arbeit)" }
]
JSON
echo "Site with $version and next/ written to $out"
