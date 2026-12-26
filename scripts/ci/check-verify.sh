#!/usr/bin/env bash
#
# A service declares in deploy/verify.yaml how it is tested before a publish and after a deploy
# (docs/deployment.md, "Verification"). This check fails when the declaration is missing, names
# something that does not exist, or is not what publish.yml runs.
#
# Usage: scripts/ci/check-verify.sh [--print-target]
set -euo pipefail

cd "${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
declaration=deploy/verify.yaml
publish=.github/workflows/publish.yml

fail() {
  echo "check-verify: $*" >&2
  exit 1
}

[[ -f "$declaration" ]] || fail "$declaration is missing"

# value <section> <key>: a scalar one level below a top-level section.
value() {
  local section="$1" key="$2"
  awk -v section="$section:" -v key="$key:" '
    /^[^ #]/ { in_section = ($1 == section) }
    in_section && $1 == key { print $2; exit }' "$declaration"
}

[[ "$(awk '$1 == "schemaVersion:" { print $2 }' "$declaration")" = 1 ]] || fail "schemaVersion must be 1"

target="$(value quality target)"
[[ "$target" =~ ^[a-z][a-z0-9-]*$ ]] || fail "quality.target must name a make target, got '$target'"
grep -qE "^$target:" Makefile || fail "quality.target '$target' is not in the Makefile"
if [[ "${1:-}" = --print-target ]]; then
  echo "$target"
  exit 0
fi

for path in liveness readiness; do
  [[ "$(value smoke "$path")" == /* ]] || fail "smoke.$path must be a path"
done

suites="$(awk '/^[^ #]/ { in_section = ($1 == "suites:") } in_section && $1 == "-" { print $2 }' "$declaration")"
[[ -n "$suites" ]] || fail "suites names no make target"
while IFS= read -r suite; do
  [[ "$suite" =~ ^[a-z][a-z0-9-]*$ ]] || fail "suites must name make targets, got '$suite'"
  for name in "$suite" "$suite-prod-safe"; do
    grep -qE "^([a-z0-9-]+ )*$name( [a-z0-9-]+)*:" Makefile || fail "the suite '$name' is not in the Makefile"
  done
done <<< "$suites"

# The caller of the org workflow exists only in a service that is deployed (docs/deployment.md).
deployed=.github/workflows/deployed-verify.yml
if [[ -f "$deployed" ]]; then
  expected="$(sort <<< "$suites")"
  called="$(awk '/^ +suites:/ { on = 1 } on { print } on && /\]/ { exit }' "$deployed" |
    grep -oE '"[a-z][a-z0-9-]*"' | tr -d '"' | sort || true)"
  [[ "$called" = "$expected" ]] || fail "$deployed does not run the declared suites"
fi

# The declared target runs in the job `quality`, and nothing is published without it.
# shellcheck disable=SC2016 # the text of the workflow
grep -qF 'make "$(scripts/ci/check-verify.sh --print-target)"' "$publish" ||
  fail "$publish does not run the declared target"
grep -qE '^    needs: quality$' < <(awk '/^  publish:/ { on = 1; next } /^  [a-z]/ { on = 0 } on' "$publish") ||
  fail "the job publish of $publish does not need the job quality"
echo "check-verify: passed ($target)"
