#!/usr/bin/env bash
#
# deploy/chart/release.yaml is written by the release App. A service adds it once, as the placeholder
# that the platform knows (scripts/release_record.py of bootstrap-infrastructure); with any other text its
# first release would be refused. Without the file nothing is released, which is right for the template.
set -euo pipefail

cd "${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
file=deploy/chart/release.yaml
if [[ ! -e "$file" ]]; then
  echo "check-release: passed, nothing is released"
  exit 0
fi

name="$(sed -n 's/^name: //p' deploy/chart/Chart.yaml)"
placeholder="# Written only by release-pr.yml of bootstrap-infrastructure. Do not edit.
schemaVersion: 1
service: $name
"
digest='sha256:[0-9a-f]{64}'
version='[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z][0-9A-Za-z.-]{0,63})?'
release="^source-sha: \"[0-9a-f]{40}\"
image:
  digest: $digest
chart:
  version: \"$version\"
  digest: $digest
\$"
# The x keeps the last line break, which $(…) would drop.
text="$(cat "$file" && echo x)"
text="${text%x}"
rest="${text#"$placeholder"}"
if [[ "$text" != "$placeholder"* ]] || [[ -n "$rest" && ! "$rest" =~ $release ]]; then
  echo "check-release: $file is neither the placeholder of $name nor a release" >&2
  exit 1
fi
echo "check-release: passed"
