#!/bin/bash
# Starts the Kafka of the development stack and creates the topics that deploy/kafka/topics.yaml
# declares, and those of the tests of packages/messenger-kafka, which are the same in each service. Automatic creation is off, as on the platform: an undeclared topic must fail here too.
set -euo pipefail

declared=/etc/vilnacrm/topics.yaml
ready=/tmp/topics-are-ready
rm -f "$ready"

/etc/kafka/docker/run &
broker=$!
trap 'kill -TERM "$broker"; wait "$broker"' TERM INT

until /opt/kafka/bin/kafka-topics.sh --bootstrap-server localhost:9092 --list > /dev/null 2>&1; do
    kill -0 "$broker"
    sleep 1
done

{
    awk '$1 == "-" && $2 == "name:" { name = $3 } $1 == "partitions:" { print name, $2 }' "$declared"
    printf 'messenger-kafka.events.v1%s 3\n' '' .retry .dlq
} |
    while read -r name partitions; do
        /opt/kafka/bin/kafka-topics.sh --bootstrap-server localhost:9092 --create --if-not-exists \
            --topic "$name" --partitions "$partitions" --replication-factor 1 < /dev/null
    done

touch "$ready"
wait "$broker"
