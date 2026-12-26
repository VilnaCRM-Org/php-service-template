#!/usr/bin/env bash
#
# The chart of a service stays thin: the library chart `vilna-service` renders what every service has
# in common, and this chart may add only what the library cannot do yet (docs/deployment.md, "Chart").
set -euo pipefail

cd "${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
chart=deploy/chart
failed=0

fail() {
  echo "check-chart-thin: $*" >&2
  failed=1
}

# What each template may render. A new entry needs a reason in docs/deployment.md.
declare -A allowed=(
  [_helpers.tpl]=''
  [all.yaml]=''
  [migrate.yaml]='Job'
  [purge.yaml]='CronJob'
  [sealed.yaml]=''
  [worker-metrics.yaml]='Service ServiceMonitor'
  [workers.yaml]='Deployment'
)

while IFS= read -r file; do
  name="${file#"$chart/templates/"}"
  if [[ -z "${allowed[$name]+set}" ]]; then
    fail "$file is not a template of a thin chart; what it renders belongs to vilna-service"
    continue
  fi
  while IFS= read -r kind; do
    [[ " ${allowed[$name]} " == *" $kind "* ]] || fail "$file renders a $kind, which vilna-service renders"
  done < <(sed -nE 's/^kind:[[:space:]]*["'\'']?([A-Za-z]+).*/\1/p' "$file")
done < <(find "$chart/templates" -type f | sort)

grep -qF 'include "vilna-service.all"' "$chart/templates/_helpers.tpl" ||
  fail "the chart does not render vilna-service.all"
[[ "$(grep -cE '^[[:space:]]*- name:' "$chart/Chart.yaml")" = 1 ]] ||
  fail "Chart.yaml may have one dependency only, vilna-service"

[[ "$failed" = 0 ]] || exit 1
echo "check-chart-thin: passed"
