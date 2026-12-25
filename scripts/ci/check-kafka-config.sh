#!/usr/bin/env bash
#
# Kafka in the repository's configuration (docs/kafka.md):
#
#   * no transport creates its own topics: `auto_setup` stays away,
#   * a topic that a transport reads is declared in deploy/kafka/topics.yaml, when it is one of ours,
#   * each declared topic has its `.retry` topic, with the same partitions, and its `.dlq` topic.
set -euo pipefail

cd "${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
topics=deploy/kafka/topics.yaml
failed=0

fail() {
  echo "check-kafka-config: $*" >&2
  failed=1
}

# In the YAML files, in PHP configuration and in the query of a DSN.
# A file that a service does not have is no reason to fail, so the output counts and not the status.
found="$(grep -rnsiE "auto_setup['\"]?[[:space:]]*(:|=>|=)[[:space:]]*['\"]?(true|1|yes|on|%env)" \
  config .env .env.test deploy docker-compose*.yml || true)"
if [[ -n "$found" ]]; then
  echo "$found" >&2
  fail "auto_setup is on above; the platform creates the topics"
fi

# name partitions
declared="$(awk '$1 == "-" && $2 == "name:" { name = $3 } $1 == "partitions:" { print name, $2 }' "$topics")"
partitions() {
  local topic="$1"
  awk -v name="$topic" '$1 == name { print $2 }' <<< "$declared"
}

prefix="$(sed -nE 's/^[[:space:]]+topic_prefix:[[:space:]]*([a-z0-9-]+).*/\1/p' config/packages/messenger.yaml | sort -u)"
[[ -n "$prefix" ]] || fail "no transport sets topic_prefix"
while IFS= read -r topic; do
  [[ "$topic" != "$prefix".* ]] || [[ -n "$(partitions "$topic")" ]] ||
    fail "$topic of config/packages/messenger.yaml is not in $topics"
done < <(sed -nE "s/^[[:space:]]+topic:[[:space:]]*['\"]?([a-z0-9.-]+).*/\1/p" config/packages/messenger.yaml)

while read -r name count; do
  [[ "$name" =~ ^$prefix\.[a-z0-9-]+\.v[1-9][0-9]*(\.retry|\.dlq)?$ ]] ||
    fail "$name is not named $prefix.<stream>.v<major>"
  [[ "$name" != *.retry && "$name" != *.dlq ]] || continue
  [[ "$(partitions "$name.retry")" = "$count" ]] || fail "$name.retry must exist with $count partitions"
  [[ -n "$(partitions "$name.dlq")" ]] || fail "$name.dlq must exist"
done <<< "$declared"

[[ "$failed" = 0 ]] || exit 1
echo "check-kafka-config: passed"
