# messenger-kafka

Kafka for Symfony Messenger, the way the VilnaCRM services use it: one event envelope for PHP and Rust,
a transactional outbox, idempotent consumers, retry topics, dead letters and metrics. It needs PHP 8.2,
`ext-rdkafka` 6 and PostgreSQL.

The source is `packages/messenger-kafka` of
[php-service-template](https://github.com/VilnaCRM-Org/php-service-template); open issues and pull
requests there.

## Install

```bash
composer require vilnacrm/messenger-kafka
```

The package is not on Packagist. Name its repository in `composer.json` first:

```json
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/VilnaCRM-Org/php-messenger-kafka" }
  ]
}
```

1. Register `VilnaCRM\MessengerKafka\VilnaCrmMessengerKafkaBundle`.
2. Copy `resources/tables.sql` into a migration.
3. Configure the client:

```yaml
vilnacrm_messenger_kafka:
  client:
    bootstrap_servers: '%env(KAFKA_BOOTSTRAP_SERVERS)%'
    client_id: '%env(KAFKA_CLIENT_ID)%'
    security_protocol: sasl_ssl # without TLS only with require_encryption: false
    sasl_username: '%env(KAFKA_SASL_USERNAME)%'
    sasl_password: '%env(KAFKA_SASL_PASSWORD)%'
    ca_file: '%env(KAFKA_CA_FILE)%'
  metrics:
    prefix: core_service
    snapshot_file: '%env(WORKER_METRICS_FILE)%'
    heartbeat_file: '%env(WORKER_HEARTBEAT_FILE)%'

framework:
  messenger:
    buses:
      messenger.bus.default:
        middleware:
          - VilnaCRM\MessengerKafka\Idempotency\IdempotencyMiddleware
    transports:
      user_events:
        dsn: kafka://default
        options:
          topic: user.events.v1
          consumer_group: core-service
          topic_prefix: core
          retry_topic: core.user-events.v1.retry
          dead_letter: database
        retry_strategy:
          max_retries: 0 # the transport retries itself
```

## Publish

```php
$connection->transactional(function () use ($outbox, $orderId): void {
    // … the change itself …
    $outbox->store(new OutboundEvent(
        'core.events.v1',
        $orderId,
        new EventEnvelope($eventId, 'order.created', new DateTimeImmutable(), ['orderId' => $orderId])
    ));
});
```

`$outbox` is `OutboxWriter`. `messenger-kafka:outbox:relay` sends the events; it runs until SIGTERM, or for one round
with `--once`. Several can run at a time.

The id must be a UUID v7 or v5.

To lose an event is allowed only for a topic in `best_effort_topics`; those may be sent through the
transport itself.

## Consume

```php
final class CreateCustomer implements InboundEventHandlerInterface
{
    public static function eventTypes(): array
    {
        return ['user.registered'];
    }

    public function handle(InboundEvent $event): void
    {
        // $event->envelope->data
    }
}
```

`messenger:consume user_events` runs the handlers. The handler and its mark in `processed_messages` are one
transaction on the default connection, so an event takes effect once. An event that no handler takes is
marked and skipped.

**Order.** A topic keeps the order of a key, but a failed event waits in the retry topic while later ones are
handled. A handler that keeps state must compare `occurredAt`, or a version in `data`, and skip an older
event.

`messenger-kafka:purge --days=7` deletes old marks and published outbox rows. A mark must live longer
than the longest redelivery.

## Transport options

| Option | Default | Meaning |
| --- | --- | --- |
| `topic` | required | The topic to read |
| `consumer_group` | required to read | The group |
| `topic_prefix` | none | The first segment of the topics that this service owns |
| `retry_topic` | `<topic>.retry` | Must belong to this service, and only this service may write to it |
| `dead_letter` | `topic` | `topic`: `<topic>.dlq`; `database`: the table `kafka_dead_letters` |
| `max_attempts` | 3 | In total |
| `retry_delay_ms` | 60000 | At most 240000. The consumer handles nothing else meanwhile |
| `poll_timeout_ms` | 500 | How long one poll waits |
| `best_effort_topics` | none | Topics that may be written without the outbox |

`auto_setup` is refused: the platform creates topics. Batch handlers of Messenger are not supported.

## Public API

`public-api.txt` lists it: the classes that you see above, the exceptions, `BrokerProbeInterface` for a
health check, the settings, the commands, the metrics, the tables and the envelope. Everything else can
change in any version.
