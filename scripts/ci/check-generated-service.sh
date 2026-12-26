#!/usr/bin/env bash
#
# Makes a service from this template, as docs/deployment.md ("Start a service from the template") says,
# in a temporary directory, and runs its deploy checks and its chart checks there (S13.4). It needs
# what `make test-chart` needs.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
# A service has this script too. It has its own name already, and its checks run on itself.
grep -qx 'name: php-service-template' deploy/chart/Chart.yaml || {
  echo "check-generated-service: passed, this is not the template"
  exit 0
}
name=orders-service
context=orders
workdir="$(mktemp -d)"
trap 'rm -rf "${workdir:?}"' EXIT
service="$workdir/$name"
mkdir "$service"
# What is in the working tree, without a file that was deleted in it.
comm -23 <(git ls-files --cached --others --exclude-standard | sort -u) <(git ls-files --deleted | sort -u) |
  tar --files-from=- --create --file=- | tar --extract --file=- --directory="$service"

cd "$service"
grep -rlE 'php[-_]service[-_]template' deploy config/packages config/services.yaml docker-compose*.yml .env |
  xargs sed -i "s/php-service-template/$name/g; s/php_service_template/${name//-/_}/g"
sed -i "s/\btemplate\./$context./g" deploy/kafka/*.yaml config/packages/messenger.yaml
sed -i "s/topic_prefix: template$/topic_prefix: $context/" config/packages/messenger.yaml
sed -i -E "s/(CACHE_PREFIX: |  name: )template$/\1$context/; s/pg-role-template/pg-role-$context/" deploy/chart/values*.yaml
printf '%s\n' '# Written only by release-pr.yml of bootstrap-infrastructure. Do not edit.' \
  'schemaVersion: 1' "service: $name" > deploy/chart/release.yaml
! grep -rnE 'php[-_]service[-_]template|\btemplate\.events' deploy config/packages config/services.yaml || {
  echo "check-generated-service: the name of the template is left above" >&2
  exit 1
}

# These run in the service too, so they must not know the name or the topics of the template.
! grep -rnE 'php[-_]service[-_]template|\btemplate\.[a-z]+\.v[0-9]' tests/Platform packages/messenger-kafka/tests/Integration \
  tests/CLI/bats/deploy_checks.bats scripts/ci/package-consumer scripts/ci/check-image.sh infrastructure/docker || {
  echo "check-generated-service: the tests above only pass in the template" >&2
  exit 1
}

# The checks compare with a commit.
git init --quiet --initial-branch=main
git add --all
git -c core.hooksPath=/dev/null -c commit.gpgsign=false -c user.name=check -c user.email=check@example.com \
  commit --quiet --message "a new service"
make check-deploy test-chart check-generated-service
echo "check-generated-service: passed"
