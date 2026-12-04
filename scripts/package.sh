#!/usr/bin/env bash
# Build the install ZIP from an explicit runtime allowlist of committed files (git archive
# of HEAD), so untracked or ignored local files such as .DS_Store or source maps never
# ship. Tests, CI and docs stay out. Commit changes before packaging.
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n 's/^ \* Version: *//p' ashbi-testimonials.php | tr -d '\r')
constant_version=$(sed -n "s/^define( 'ASHBTE_VERSION', '\([^']*\)' );/\1/p" ashbi-testimonials.php)
stable_version=$(sed -n 's/^Stable tag: *//p' readme.txt | tr -d '\r')
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][a-zA-Z0-9.-]+)?$ ]] || { echo 'Invalid plugin version' >&2; exit 1; }
[[ "$version" == "$constant_version" && "$version" == "$stable_version" ]] || { echo 'Plugin header, constant and stable tag must agree' >&2; exit 1; }
changelog=$(sed -n '/^== Changelog ==/,/^== /p' readme.txt)
notices=$(sed -n '/^== Upgrade Notice ==/,/^== [^U]/p' readme.txt)
grep -qxF "= $version =" <<<"$changelog" || { echo "readme.txt Changelog has no entry for $version" >&2; exit 1; }
grep -qxF "= $version =" <<<"$notices" || { echo "readme.txt Upgrade Notice has no entry for $version" >&2; exit 1; }
for metadata in blocks/*/block.json; do
  grep -q '"version": "'"$version"'"' "$metadata" || { echo "Block version mismatch: $metadata" >&2; exit 1; }
done
runtime=(ashbi-testimonials.php uninstall.php readme.txt LICENSE admin assets blocks includes languages)
if [[ -n "$(git status --porcelain --untracked-files=no -- "${runtime[@]}")" ]]; then
  echo 'Warning: uncommitted changes to plugin files are not packaged; the ZIP is built from HEAD.' >&2
fi
rm -rf release dist
mkdir -p release dist
# Dotfiles and source maps are excluded even if one is ever committed; check-package.sh verifies the result.
git archive --format=tar --prefix=ashbi-testimonials/ HEAD -- "${runtime[@]}" \
  ':(exclude,glob)**/.*' ':(exclude,glob)**/.*/**' ':(exclude,glob)**/*.map' | tar -x -C release
(cd release && zip -qrX "../dist/ashbi-testimonials-${version}.zip" ashbi-testimonials)
echo "dist/ashbi-testimonials-${version}.zip"
