# Changelog

A release that breaks a service has a new major version, and before 1.0.0 a new minor version.
`public-api.txt` lists what a service may rely on.

## 0.1.0

The first version:

- a Symfony Messenger transport for Kafka over `ext-rdkafka` (`kafka://default`),
- the event envelope of the VilnaCRM services, checked on the way in and out,
- a transactional outbox with a relay that several pods can run,
- idempotent consumers, retry topics and dead letters in a topic or in PostgreSQL,
- Prometheus metrics and a heartbeat for the workers.
