# Kafka

`packages/messenger-kafka` is the Kafka transport that the PHP services share. The
[README of the package](../packages/messenger-kafka/README.md) describes how to configure and use it;
this page describes how the template uses it and how to run it.

## Envelope

The record is the one that the Rust services write and read. Its contract is
`packages/messenger-kafka/resources/event-envelope.schema.json`, a copy of
`contracts/event-envelope/v1.schema.json` in
[bootstrap-infrastructure 902](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/902), which is
still a draft; the examples of the contract are tests of the package. When it changes there, copy it again.

```json
{
  "id": "01936f0e-7b1c-7c7e-8d55-3f4c5f1b2a90",
  "type": "order.created",
  "occurredAt": "2026-12-24T10:15:30Z",
  "data": { "orderId": "…" }
}
```

The id is a UUID v7, or a v5 made from the source of the event; a random one is refused, because a repeated
event must keep its id. A notification also has `userId` or `projectId`. A consumer takes more than it may
write: ids of any version, any time zone and members that it does not know.

The key is the id of the aggregate. A payload has at most 65536 bytes
and no member whose name contains `email`, `token`, `password` or `secret`: other services ask the owner
of the data. The headers `x-event-id`, `x-event-type`, `x-attempts` and `x-original-topic` carry what a
retry needs, and a dead letter also has `x-error-class` and `x-error-message`.

## Order

The events of one key are written to a topic in the order of the outbox, and a topic keeps that order. A
**retry does not**: an event that failed waits in the retry topic while later events of its key are
handled. The envelope has no version of the aggregate, as in the Rust services. So a handler that keeps
state must compare: store `occurredAt` of the last event that it applied and skip an older one, or read
the current state from the owner. `occurredAt` has whole seconds, so let equal times pass, or put a
version into `data`.

## Publish an event

1. Let the domain event implement `App\Shared\Domain\Bus\Event\PublishedEventInterface` and give it a
   UUID v7 from `EventIdFactoryInterface`.
2. Name its topic in `app.event_topics` (`config/services.yaml`).
3. Publish it on the `EventBusInterface` **inside the database transaction** of the change. Outside of one
   it is refused, because a crash could then lose the event.

## Outbox

`messenger-kafka:outbox:relay` sends the stored events. Several relays may run: each claims a batch for
30 seconds, and the events of one key are sent in order. A row that Kafka refuses, for example because it
is too large, is tried again after a pause that grows from one second to five minutes, and holds back only
later events of its key. A topic that Kafka refuses, because it does not exist or the user may not write to
it, pauses as a whole in the same way: after at most five minutes one row tries again. The events of other
topics go on, except those whose key has an earlier event that waits. A crash after the send repeats the event with the same id, so a consumer must be
idempotent.

Alert `OutboxNotPublished`: the relay does not run, or Kafka refuses it. Look at the logs of the pod
`…-relay` and at `outbox_publish_failures_total`. No event is lost meanwhile.

## Consumer

`messenger:consume integration_events` reads the topic. A handler implements `InboundEventHandlerInterface`.
Its database changes and the mark "processed" are one transaction, so a second delivery does nothing. An
effect outside the database, such as a mail, can still happen twice after a crash.

The offset is committed after the handler. Autoscaling is off: more pods than partitions do nothing.

One consumer reads the topic and its retry topic. While a record of the retry topic waits for its pause, at
most `KAFKA_RETRY_DELAY_MS`, nothing else is handled, so a failure can delay later events by that time.
Lower the delay when that is too long, or raise the number of consumers up to the number of partitions.

Alert `ConsumerNotPolling`: no consumer had an answer from Kafka for ten minutes. Look for `The consumer
could not poll` in the logs of the pod `…-consumer`: then Kafka is away or refuses the login, and the
consumer goes on by itself afterwards. Without that line the pod hangs; the liveness probe restarts it
after `maxSilenceSeconds`.

## Dead letters

A failure is tried again through `<topic>.retry` after a minute, three times in total. Then, or at once when the record
can never work, it is stored:

- in `<topic>.dlq`, when the topic is ours,
- in the table `kafka_dead_letters`, when it is the topic of another service, because only the owner may
  write there (`dead_letter: database`).

Alert `MessagesFail`: read `x-error-class`. `transient` can be sent again as soon as the cause is gone;
`permanent` needs a fix first; `invalid` is a bug of the producer. The error text is cleaned of addresses and
credentials.

## Topics

`deploy/kafka/topics.yaml` declares the topics that this service owns; the platform creates them. The
application never does: `auto_setup` is refused, and `scripts/ci/check-kafka-config.sh` keeps it out of
the configuration. Every topic has a `.retry` topic with the same number of partitions and a `.dlq` topic.

`deploy/kafka/access.yaml` declares the user of the service and its rights: it reads and writes the topics with
its prefix and uses the groups that begin with its name. It needs no right on the cluster.

## Settings

| Variable | Default | Meaning |
| --- | --- | --- |
| `KAFKA_BOOTSTRAP_SERVERS` | required | Broker addresses |
| `KAFKA_CLIENT_ID` | required | Name of the client in Kafka |
| `KAFKA_SECURITY_PROTOCOL` | `plaintext` | `sasl_ssl` in the cluster. Production refuses a protocol without TLS |
| `KAFKA_SASL_MECHANISM`, `KAFKA_SASL_USERNAME`, `KAFKA_SASL_PASSWORD` | `SCRAM-SHA-512` | Login |
| `KAFKA_CA_FILE` | system CAs | CA of the brokers |
| `KAFKA_DELIVERY_TIMEOUT_MS` | `5000` | How long one record may take |
| `KAFKA_CONSUMER_GROUP` | `php-service-template` | Consumer group, also the name in the processed marks |
| `CONSUMER_MAX_ATTEMPTS`, `KAFKA_RETRY_DELAY_MS` | `3`, `60000` | Attempts in total, and the pause between them |
| `OUTBOX_BATCH_SIZE`, `OUTBOX_POLL_INTERVAL_MS`, `OUTBOX_LEASE_MS` | `100`, `500`, `30000` | The relay. The lease must be over twice the delivery timeout, and more than a second over it |
| `WORKER_METRICS_FILE`, `WORKER_HEARTBEAT_FILE` | off | Files that the metrics sidecar and the probe read |

`KAFKA_REQUIRE_ENCRYPTION=false` exists for the load-test stack only; the chart refuses it.

## Tests

```bash
make package-static
make package-tests
make platform-tests
make check-package-install
```

The first runs Psalm and the mutation tests. The second runs the package against a real Kafka, PostgreSQL
and PgBouncer in Docker Compose. The third uses a Kafka like the one of the platform, with TLS from a private
authority, SCRAM and only the rights of `deploy/kafka/access.yaml`. The last splits the committed package as a
release does, installs it with Composer into the empty project `scripts/ci/package-consumer`, and sends events
through it, one of them twice. It publishes nothing.

## Releases

The package has its own version, in its `CHANGELOG.md`. `public-api.txt` lists what a service may rely
on. After a change of it, run `make package-api`; `make check-package` fails when a change breaks a
service and the version does not say so.

To release: set the version in the changelog and in `composer.json`, merge, tag the merge commit
`messenger-kafka/v<version>`, and start the workflow `package release` on `main` with that tag. It checks
the tagged commit and pushes the package with its history to the split repository
`VilnaCRM-Org/php-messenger-kafka`, from which the services install it. It runs on `main` and not on the
tag, so that only a merged workflow can use the key.

Nothing was released yet. The owner first:

1. creates the public repository `VilnaCRM-Org/php-messenger-kafka`,
2. adds a deploy key with write access to it,
3. creates the environment `package-release` here, for the branch `main` only (no tags) and with a required
   reviewer, with the private key as the secret `PACKAGE_SPLIT_DEPLOY_KEY`,
4. adds a tag ruleset, so that only maintainers create `messenger-kafka/v*` and nobody moves one.
