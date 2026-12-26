#!/usr/bin/env bash
#
# Proves that a service can install and use packages/messenger-kafka (S13.6; docs/kafka.md, "Releases").
# Nothing is published: the commit is split into a repository in var/, as a release would do it, and
# Composer installs the package from there into the throwaway project scripts/ci/package-consumer. That
# project then sends events through the outbox and Kafka of the running stack and handles them.
#
# Only what is committed is checked.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
read -r -a compose <<< "${DOCKER_COMPOSE:-docker compose}"
# Below the repository, because the container sees only that.
mkdir -p var
shared="$(mktemp -d var/package-install.XXXXXX)"
run="$(date +%s)$RANDOM"
version="$(sed -nE 's/^## ([0-9]+\.[0-9]+\.[0-9]+)( .*)?$/\1/p' packages/messenger-kafka/CHANGELOG.md | head -n 1)"

fail() {
  echo "check-package-install: $*" >&2
  exit 1
}

in_service() {
  "${compose[@]}" exec -T "$@"
}

drop_database() {
  in_service database sh -eu << 'SH'
dropdb --force --if-exists --username "$POSTGRES_USER" package_install
SH
}

cleanup() {
  drop_database > /dev/null 2>&1 || true
  rm -rf "${shared:?}"
}
trap cleanup EXIT

git clone --quiet --no-checkout . "$shared/template"
git -C "$shared/template" checkout --quiet --detach "$(git rev-parse HEAD)"
git -C "$shared/template" tag --force "messenger-kafka/v$version" > /dev/null
git init --quiet --bare --initial-branch=main "$shared/messenger-kafka.git"
PROJECT_ROOT="$PWD/$shared/template" scripts/ci/split-package.sh "messenger-kafka/v$version" \
  "$PWD/$shared/messenger-kafka.git"

drop_database
in_service database sh -eu << 'SH'
createdb --username "$POSTGRES_USER" package_install
SH

# Its messages go into the container's log; the counts below decide.
in_service -e RUN="$run" -e VERSION="$version" -e SHARED="$shared" php sh scripts/ci/package-consumer/bin/check.sh ||
  fail "the package does not work in a project of its own (above)"
echo "check-package-install: passed ($version)"
