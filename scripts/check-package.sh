#!/usr/bin/env bash
# Fail when the install ZIP contains anything that must not ship: dotfiles or dot-folders
# (.DS_Store, .git, .github, .wordpress-org), tests, docs, tasks, scripts or source maps.
# Usage: bash scripts/check-package.sh dist/ashbi-testimonials-X.Y.Z.zip
set -euo pipefail

zip_file=${1:?Usage: check-package.sh path/to/plugin.zip}
entries=$(unzip -Z1 "$zip_file")
[[ -n "$entries" ]] || { echo "Package is empty: $zip_file" >&2; exit 1; }

bad=$(printf '%s\n' "$entries" | grep -E \
  -e '(^|/)\.' \
  -e '^ashbi-testimonials/(tests|docs|tasks|scripts|node_modules)(/|$)' \
  -e '\.map$' \
  -e '^(ashbi-testimonials/)?__MACOSX(/|$)' \
  || true)
outside=$(printf '%s\n' "$entries" | grep -v -E '^ashbi-testimonials/' || true)

if [[ -n "$bad$outside" ]]; then
  echo "Package $zip_file contains files that must not ship:" >&2
  printf '%s\n' "$bad" "$outside" | sed '/^$/d' | sort -u | sed 's/^/  /' >&2
  exit 1
fi
for required in ashbi-testimonials.php assets/ashbi-ui/front.css assets/ashbi-ui/looks.php assets/js/quick-start.js assets/js/vendor/qrcode.js admin/views/quick-start.php includes/class-ashbte-quick-start.php; do
  grep -qx "ashbi-testimonials/$required" <<<"$entries" || { echo "Package is missing ashbi-testimonials/$required" >&2; exit 1; }
done
echo "OK: $(wc -l <<<"$entries" | tr -d ' ') entries in $zip_file, no dotfiles, tests, docs, tasks, scripts or source maps"
