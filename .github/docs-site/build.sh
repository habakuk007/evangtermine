#!/usr/bin/env bash
# Builds the documentation site with both versions: the released one at the root, the next one in next/.
#
# Usage: bash .github/docs-site/build.sh <checkout of the released version> <checkout of the next version> <output folder>
# Version bar and styles come from the folder of this script for both, so a fix does not wait for a release.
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

# While the released version is not on WordPress.org yet, the version bar says so. Empty both when it is there.
wporg_version="3.8.0"            # the version WordPress.org offers
wporg_date="Mitte Januar 2027"   # when the released version follows

version_of() {
	sed -n 's/^ \* Version: *\([0-9.]*\).*/\1/p' "$1/evangtermine.php" | head -n 1
}

current="$(version_of "$released")"
coming="$(version_of "$next")"
[ -n "$current" ] && [ -n "$coming" ] || { echo "No version in evangtermine.php"; exit 1; }
if [ -n "$wporg_version$wporg_date" ]; then
	[ -n "$wporg_version" ] && [ -n "$wporg_date" ] || { echo "Set wporg_version and wporg_date, or empty both"; exit 1; }
	[ "$wporg_version" != "$current" ] || { echo "WordPress.org offers $current: empty wporg_version and wporg_date"; exit 1; }
fi
# After a release both have the same number until develop gets a new one.
[ "$current" != "$coming" ] || coming=""

# build <checkout> <channel> <folder below the root> <its version> <the other version>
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
  version: '$4'
  other: '$5'
  wporg_version: '$wporg_version'
  wporg_date: '$wporg_date'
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

# The theme ignores a missing override without a warning: version bar and noindex would be gone unnoticed.
check() {
	grep -q 'class="et-version' "$1" || { echo "No version bar in $1"; exit 1; }
	grep -q 'assets/versions.js' "$1" || { echo "No versions.js in $1"; exit 1; }
	if grep -q 'name="robots" content="noindex"' "$1"; then found=yes; else found=no; fi
	[ "$found" = "$2" ] || { echo "noindex in $1: $found, expected: $2"; exit 1; }
}

build "$released" released "" "$current" "$coming"
build "$next" next "next/" "$coming" "$current"
check "$out/index.html" no
check "$out/next/index.html" yes

echo "Site with $current and next/ (${coming:-same version}) written to $out"
