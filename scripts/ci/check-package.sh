#!/usr/bin/env bash
#
# Checks that packages/messenger-kafka can be released under the version of its CHANGELOG.md
# (docs/kafka.md, "Releases"):
#
#   * public-api.txt is the public API of the source,
#   * composer.json of the service installs the same version,
#   * a change that breaks a service has a new major version (before 1.0.0: a new minor version).
#
# Usage: scripts/ci/check-package.sh [tag]    with a tag, it must name the same version
#
# The API is compared with the last tag `messenger-kafka/v*` before this version. `PHP` is the command
# that runs PHP (default: php).
set -euo pipefail

root_dir="${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
cd "$root_dir"
package=packages/messenger-kafka
read -r -a php <<< "${PHP:-php}"
workdir="$(mktemp -d)"
trap 'rm -rf "$workdir"' EXIT

fail() {
  echo "check-package: $*" >&2
  exit 1
}

version="$(sed -nE 's/^## ([0-9]+\.[0-9]+\.[0-9]+)( .*)?$/\1/p' "$package/CHANGELOG.md" | head -n 1)"
[[ -n "$version" ]] || fail "$package/CHANGELOG.md has no version"
[[ -z "${1:-}" ]] || [[ "$1" = "messenger-kafka/v$version" ]] || fail "the tag $1 is not messenger-kafka/v$version"
grep -qF "\"vilnacrm/messenger-kafka\": \"$version\"" composer.json ||
  fail "composer.json does not install $version, the version of the changelog"

"${php[@]}" scripts/ci/package-api.php > "$workdir/current.txt"
[[ -s "$workdir/current.txt" ]] || fail "the public API is empty"
diff -u "$package/public-api.txt" "$workdir/current.txt" ||
  fail "public-api.txt is old: run \`make package-api\` and decide about the version"

previous="$(git tag --list 'messenger-kafka/v[0-9]*' | sed 's#^messenger-kafka/v##' |
  { cat; echo "$version"; } | sort -uV | awk -v version="$version" '$0 == version { exit } { last = $0 } END { print last }')"
if [[ -z "$previous" ]]; then
  echo "check-package: passed ($version, the first release)"
  exit 0
fi

git show "messenger-kafka/v$previous:$package/public-api.txt" > "$workdir/previous.txt" ||
  fail "the release $previous has no public-api.txt"
# A line that is gone breaks its users. So does a new method of an interface that they implement, and
# a new setting without a default. A new default of a setting removes the old line.
export LC_ALL=C
broken="$(comm -23 <(sort "$workdir/previous.txt") <(sort "$workdir/current.txt"))"
added="$(comm -13 <(sort "$workdir/previous.txt") <(sort "$workdir/current.txt") |
  grep -E '^interface .* method |^configuration .* is required$' || true)"

IFS=. read -r major minor _ <<< "$version"
IFS=. read -r old_major old_minor _ <<< "$previous"
if [[ -n "$broken$added" ]] && [[ "$major" = "$old_major" ]] &&
  { [[ "$major" != 0 ]] || [[ "$minor" = "$old_minor" ]]; }; then
  printf '%s\n' "$broken" "$added" | sed '/^$/d; s/^/  /' >&2
  fail "$version breaks the users of $previous (above) and needs a new major version (before 1.0.0: minor)"
fi
echo "check-package: passed ($version after $previous)"
