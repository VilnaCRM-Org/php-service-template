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

in_php() {
  "${compose[@]}" exec -T "$@"
}

cleanup() {
  in_php database sh -c 'dropdb --force --if-exists --username "$POSTGRES_USER" package_install' > /dev/null 2>&1 || true
  rm -rf "${shared:?}"
}
trap cleanup EXIT

git clone --quiet --no-checkout . "$shared/template"
git -C "$shared/template" checkout --quiet --detach "$(git rev-parse HEAD)"
git -C "$shared/template" tag --force "messenger-kafka/v$version" > /dev/null
git init --quiet --bare --initial-branch=main "$shared/messenger-kafka.git"
PROJECT_ROOT="$PWD/$shared/template" scripts/ci/split-package.sh "messenger-kafka/v$version" \
  "$PWD/$shared/messenger-kafka.git"

in_php database sh -c 'dropdb --force --if-exists --username "$POSTGRES_USER" package_install &&
  createdb --username "$POSTGRES_USER" package_install'

# Its messages go into the container's log; the counts below decide.
in_php -e RUN="$run" -e VERSION="$version" -e SHARED="$shared" php sh -euc '
  app="$(mktemp -d)"
  trap "rm -rf ${app:?}" EXIT
  cp -R scripts/ci/package-consumer/. "$app"
  # The repository belongs to the user of the host.
  export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0="*"
  cd "$app"
  composer config repositories.messenger-kafka vcs "/srv/app/$SHARED/messenger-kafka.git"
  composer require --no-interaction --no-progress --prefer-source "vilnacrm/messenger-kafka:$VERSION"
  [ ! -L vendor/vilnacrm/messenger-kafka ]
  composer show vilnacrm/messenger-kafka | grep -F "$VERSION"

  export CONSUMER_GROUP="consumer-$RUN" CONSUMER_DB_URL="${DB_URL%/*}/package_install?${DB_URL##*[?]}"
  sql() { bin/console dbal:run-sql "$1"; }
  tables="$(sed "s/--.*//" vendor/vilnacrm/messenger-kafka/resources/tables.sql | tr "\n" " ")"
  echo "$tables" | tr ";" "\n" | while read -r statement; do
    [ -z "$statement" ] || sql "$statement" < /dev/null
  done
  sql "CREATE TABLE effects (event_key TEXT NOT NULL, event_type TEXT NOT NULL)"
  bin/console debug:messenger > /dev/null
  count() {
    sql "SELECT COUNT(*) AS n FROM effects WHERE event_key = '"'"'$RUN'"'"' AND event_type = '"'"'$1'"'"'" | tr -dc 0-9
  }

  bin/console consumer:publish "$RUN" consumer.first
  bin/console messenger-kafka:outbox:relay --once
  # As if the relay had crashed after Kafka took the event: it sends the event again.
  sql "UPDATE outbox_messages SET published_at = NULL"
  bin/console messenger-kafka:outbox:relay --once
  bin/console consumer:publish "$RUN" consumer.last
  bin/console messenger-kafka:outbox:relay --once

  for _ in 1 2 3 4 5 6; do
    bin/console messenger:consume events --time-limit=10
    [ "$(count consumer.last)" = 0 ] || break
  done
  echo "effects: first $(count consumer.first), last $(count consumer.last)"
  [ "$(count consumer.first)" = 1 ]
  [ "$(count consumer.last)" = 1 ]
' || fail "the package does not work in a project of its own (above)"
echo "check-package-install: passed ($version)"
