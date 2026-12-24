#!/usr/bin/env bash
#
# Lints, unit-tests and renders deploy/chart, then checks each render against the admission rules of
# bootstrap-infrastructure (docs/deployment.md, "Chart"). Nothing is written to the repository.
#
# The library chart comes from GHCR at the version in Chart.yaml and must have the digest in
# deploy/chart/vilna-service.digest, so a green run always means the published library was used.
#
# Environment:
#   CHART_ADMISSION_CHECKER   path of platform_chart_admission.py from bootstrap-infrastructure;
#                             required in CI, otherwise its absence is reported and the check is skipped
#   CHART_OUTPUT_DIR          keep the renders here
#   HELM                      helm binary (default: helm), with the helm-unittest plugin installed
set -euo pipefail

helm="${HELM:-helm}"
root_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
source_chart="$root_dir/deploy/chart"
registry="oci://ghcr.io/vilnacrm-org/charts"
workdir="$(mktemp -d)"
trap 'rm -rf "$workdir"' EXIT

fail() {
  echo "test-chart: $*" >&2
  exit 1
}

service="$(awk '$1 == "name:" { print $2; exit }' "$source_chart/Chart.yaml")"
version="$(awk '$1 == "-" && $2 == "name:" { found = ($3 == "vilna-service") }
  found && $1 == "version:" { print $2; exit }' "$source_chart/Chart.yaml")"
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "Chart.yaml must pin an exact vilna-service version, got '$version'"

chart="$workdir/$service"
cp -R "$source_chart" "$chart"
# Tilt leaves the library there; this check fetches its own.
rm -rf "$chart/charts"

digest="$(cat "$source_chart/vilna-service.digest")"
[[ "$digest" =~ ^sha256:[0-9a-f]{64}$ ]] || fail "vilna-service $version has no recorded digest ('$digest')"
"$helm" pull "$registry/vilna-service" --version "$version" --destination "$workdir" > "$workdir/pull.log" 2>&1 ||
  { cat "$workdir/pull.log" >&2; fail "cannot pull vilna-service $version from $registry"; }
grep -qx "Digest: $digest" "$workdir/pull.log" ||
  { cat "$workdir/pull.log" >&2; fail "the registry serves another digest than the recorded $digest"; }
# Checks Chart.lock against Chart.yaml; the package must be the one with the recorded digest.
"$helm" dependency build "$chart"
cmp "$workdir/vilna-service-$version.tgz" "$chart/charts/vilna-service-$version.tgz" ||
  fail "helm dependency build fetched another package than the recorded digest"

if [[ -z "${CHART_ADMISSION_CHECKER:-}" ]]; then
  [[ "${CI:-}" != true ]] || fail "CHART_ADMISSION_CHECKER is required in CI"
  echo "SKIPPED: the admission check, CHART_ADMISSION_CHECKER is not set"
fi

output="${CHART_OUTPUT_DIR:-$workdir/render}"
mkdir -p "$output"
# Stands in for the digest that a release provides.
image=(--set "vilna-service.image.digest=sha256:$(printf 'ab%.0s' $(seq 32))")

# helm-unittest reads the tests from the chart; the packaged chart leaves them out.
"$helm" unittest "$chart"

# What the AppProject of a service behind the edge admits (EDGE_WHITELIST in
# scripts/platform_tenancy.py of bootstrap-infrastructure). A chart that renders anything else can only
# stand behind the API gateway (docs/deployment.md, "Before the first deploy").
edge_kinds=' AnalysisTemplate ConfigMap HTTPRoute HorizontalPodAutoscaler PodDisruptionBudget Rollout Service ServiceAccount '

for environment in local test prod; do
  namespace="$service"
  [[ "$environment" != test ]] || namespace="$service-test"
  values=(-f "$chart/values-$environment.yaml" "${image[@]}")
  "$helm" lint --strict "$chart" --namespace "$namespace" "${values[@]}"
  "$helm" template "$service" "$chart" --namespace "$namespace" "${values[@]}" > "$output/$environment.yaml"
  if [[ -n "${CHART_ADMISSION_CHECKER:-}" ]]; then
    python3 "$CHART_ADMISSION_CHECKER" check "$output/$environment.yaml" --namespace "$namespace"
    echo "ok  $environment passes the admission rules"
  fi
  others="$(sed -nE 's/^kind: "?([A-Za-z]+)"?$/\1/p' "$output/$environment.yaml" | sort -u |
    while read -r kind; do [[ "$edge_kinds" == *" $kind "* ]] || printf ' %s' "$kind"; done)"
  [[ -z "$others" ]] || echo "NOTE: the project of a service behind the edge does not admit from $environment:$others"
done

# A sealed Secret goes only into the render of its own environment.
mkdir -p "$chart/sealed/test"
printf 'apiVersion: bitnami.com/v1alpha1\nkind: SealedSecret\nmetadata:\n  name: example\n' \
  > "$chart/sealed/test/example.yaml"
render() {
  local environment="$1"
  "$helm" template "$service" "$chart" -f "$chart/values-$environment.yaml" "${image[@]}"
}
grep -q '^kind: SealedSecret$' <<< "$(render test)" || fail "sealed/test is not in the render of test"
! grep -q '^kind: SealedSecret$' <<< "$(render prod)" || fail "sealed/test is in the render of prod"
printf 'apiVersion: v1\nkind: Secret\nmetadata:\n  name: example\n' > "$chart/sealed/test/example.yaml"
! render test > /dev/null 2>&1 || fail "a plain Secret in sealed/test is rendered"
echo "ok  sealed Secrets"

echo "test-chart: passed"
