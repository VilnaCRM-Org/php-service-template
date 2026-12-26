#!/bin/sh
# The part of scripts/ci/check-package-install.sh that runs in the container of PHP.
set -eu

app="$(mktemp -d)"
trap 'rm -rf "${app:?}"' EXIT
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
  sql "SELECT COUNT(*) AS n FROM effects WHERE event_key = '$RUN' AND event_type = '$1'" | tr -dc 0-9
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
