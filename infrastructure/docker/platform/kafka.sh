#!/bin/bash
# Starts Kafka the way the platform does (`platform/addons/kafka` of bootstrap-infrastructure 902): clients
# need TLS and a login, and may do only what deploy/kafka/access.yaml says.
set -euo pipefail

bin=/opt/kafka/bin
work=/tmp/platform-kafka
ready=/tmp/kafka-is-ready
rm -rf "$ready" "$work"
mkdir "$work"
cat /platform/tls.key /platform/tls.crt > "$work/keystore.pem"

# Only this container reaches LOCAL, so its user without a name may do everything.
cat > "$work/server.properties" << 'PROPERTIES'
node.id=1
process.roles=broker,controller
controller.quorum.voters=1@localhost:9095
controller.listener.names=CONTROLLER
inter.broker.listener.name=LOCAL
listeners=CLIENT://:9093,LOCAL://localhost:9094,CONTROLLER://localhost:9095
advertised.listeners=CLIENT://platform-kafka:9093,LOCAL://localhost:9094
listener.security.protocol.map=CLIENT:SASL_SSL,LOCAL:PLAINTEXT,CONTROLLER:PLAINTEXT
sasl.enabled.mechanisms=SCRAM-SHA-512
listener.name.client.scram-sha-512.sasl.jaas.config=org.apache.kafka.common.security.scram.ScramLoginModule required;
ssl.enabled.protocols=TLSv1.3,TLSv1.2
ssl.keystore.type=PEM
ssl.keystore.location=/tmp/platform-kafka/keystore.pem
authorizer.class.name=org.apache.kafka.metadata.authorizer.StandardAuthorizer
allow.everyone.if.no.acl.found=false
super.users=User:ANONYMOUS
auto.create.topics.enable=false
offsets.topic.replication.factor=1
offsets.topic.num.partitions=10
group.initial.rebalance.delay.ms=0
log.dirs=/tmp/platform-kafka/data
PROPERTIES

"$bin/kafka-storage.sh" format --cluster-id "$("$bin/kafka-storage.sh" random-uuid)" --config "$work/server.properties"
"$bin/kafka-server-start.sh" "$work/server.properties" &
broker=$!
trap 'kill -TERM "$broker"; wait "$broker"' TERM INT

tool() {
    local name="$1"
    shift
    "$bin/$name" --bootstrap-server localhost:9094 "$@" < /dev/null
}

until tool kafka-topics.sh --list > /dev/null 2>&1; do
    kill -0 "$broker"
    sleep 1
done

awk '$1 == "-" && $2 == "name:" { name = $3 } $1 == "partitions:" { print name, $2 }' /etc/vilnacrm/topics.yaml |
    while read -r name partitions; do
        tool kafka-topics.sh --create --topic "$name" --partitions "$partitions"
    done
# It exists, but belongs to another service.
tool kafka-topics.sh --create --topic other.events.v1 --partitions 1

access=/etc/vilnacrm/access.yaml
while read -r user; do
    echo "SCRAM-SHA-512=iterations=8192,password=$(< /platform/password)" > "$work/scram"
    tool kafka-configs.sh --alter --entity-type users --entity-name "$user" --add-config-file "$work/scram"
done < <(sed -nE 's/^  - \{name: ([a-z0-9-]+), producerByteRate.*/\1/p' "$access")

count=0
while read -r user type name pattern operations; do
    count=$((count + 1))
    arguments=(--add --allow-principal "User:$user" "--$type" "$name" --resource-pattern-type "$pattern")
    for operation in $operations; do arguments+=(--operation "$operation"); done
    tool kafka-acls.sh "${arguments[@]}"
done < <(sed -nE 's/^  - \{user: ([^,]+), type: ([^,]+), name: ([^,]+), pattern: ([^,]+), operations: \[(.*)\]\}$/\1 \2 \3 \4 \5/p' \
    "$access" | tr -d ',')
[[ "$count" = "$(grep -c '^  - {user:' "$access")" ]]

touch "$ready"
wait "$broker"
