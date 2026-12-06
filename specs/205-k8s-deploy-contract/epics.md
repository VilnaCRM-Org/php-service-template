---
stepsCompleted: [epic, stories, tasks, dependencies]
workflowType: 'epics-stories'
project_name: 'VilnaCRM PHP Service Template - Kubernetes deploy contract'
epic: 'E13 (VilnaCRM-Org/php-service-template#205)'
date: '2026-12-06'
revision: '1 - planning baseline'
inputDocuments:
  [specs/205-k8s-deploy-contract/prd.md, specs/205-k8s-deploy-contract/architecture.md]
---

# Epic E13 - Deploy contract in the PHP template and shared Kafka Messenger transport

**Goal.** A service generated from `php-service-template` has the platform layout, a slim hardened
multi-arch image, honest probes, one shared Messenger Kafka package with outbox and idempotent
consumers, Prometheus metrics and JSON logs, and passes `service-ci.yml` unmodified. user-service
(E14) and core-service (E15) consume the package.

- Owning repository: `php-service-template`. Contributing: `bootstrap-infrastructure`.
- Org phase P3; Depends on E5, E6, E7, E12 (S13.1 and S13.5 have no external dependency and can start earlier).
- Org FR/NFR: FR-32, FR-64, NFR-28 (refined: FR-31, FR-34, FR-35, FR-39, FR-40, FR-41, FR-43, FR-45, FR-50, FR-55, FR-65, NFR-8, NFR-14, NFR-25, NFR-26).
- Org stories inherited: S13.1 to S13.6 (21 planned days), S24.4 (1 day, template slice of E24), and the template side of S7.13 (E7, carried as T13.4.6) and S5.2 and S27.4 (inputs).
- Size: 22 engineer-days over 7 stories, 36 agent tasks and 4 human or maintainer tasks (H1 to H4).
- Delivery rule: one pull request per story, merged one at a time (project rule), title `type(#205): subject`.

## Dependency graph

```mermaid
flowchart LR
  S131[S13.1 image+probes] --> S134[S13.4 layout+workflows]
  S131 --> S135[S13.5 metrics+logs]
  S132[S13.2 Kafka transport] --> S133[S13.3 outbox+idempotency]
  S133 --> S136[S13.6 package+version]
  S134 --> S244[S24.4 multi-arch]
  S131 --> S244
  S135 --> S133
  X1[S5.2 envelope, S27.4 ACL tests] -.-> S132
  X2[S7.13, S12.5, S7.11, S6.1, S24.2] -.-> S134
  X2 -.-> S244
```

Independent (can run in parallel by separate sessions, each in its own PR after the previous one
is merged and green): S13.1, S13.2. Dependent: S13.3 on S13.2 and S13.5 (trace context in the
envelope); S13.4 on S13.1; S13.5 on S13.1; S13.6 on S13.3; S24.4 on S13.1 and S13.4.
Recommended order: S13.1, S13.5, S13.2, S13.3, S13.4, S24.4, S13.6.

## Org story mapping

| Org story    | Where it lands here             | Notes                                                                                         |
| ------------ | ------------------------------- | --------------------------------------------------------------------------------------------- |
| S13.1        | S13.1 (T13.1.1 to T13.1.6)      | `/healthz` and `/ping` both served (A1)                                                       |
| S13.2        | S13.2 (T13.2.1 to T13.2.6)      | depends on S5.2 (envelope), S27.4 (prefix and ACL tests)                                      |
| S13.3        | S13.3 (T13.3.1 to T13.3.6)      | AC wording refined by A8                                                                      |
| S13.4        | S13.4 (T13.4.1 to T13.4.6)      | depends on S13.1, S12.5 (sibling pattern), S7.11                                              |
| S13.5        | S13.5 (T13.5.1 to T13.5.5)      | EMF absent in the template, so a grep gate is added                                           |
| S13.6        | S13.6 (T13.6.1 to T13.6.4)      | needs the split repository (human-only task H1)                                               |
| S24.4        | S24.4 (T24.4.1 to T24.4.3)      | needs S24.2 (matrix in `service-publish.yml`)                                                 |
| S7.13        | T13.4.6                         | the template supplies `.templatesyncignore`; the sandbox test is bootstrap-owned              |
| S6.1 to S6.3 | consumed by T13.4.3 and T24.4.1 | workflows are called, never copied                                                            |
| S0.3         | H3                              | re-triage of the template backlog needs GitHub access that this planning session did not have |

## Human-only and maintainer tasks (outside agent authority)

| ID  | Task                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | Needed by                          |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------- |
| H1  | Create the public repository `VilnaCRM-Org/php-messenger-kafka` and a deploy key or App permission for the split workflow                                                                                                                                                                                                                                                                                                                                                                                                                              | S13.6 (open at the start of S13.2) |
| H2  | Maintainer edits under the approval label: `deptrac.yaml` collectors for any new `src/` directory and layers (with ruleset entries) for the new vendor namespaces that covered `src/` classes will depend on (`RdKafka\`, `VilnaCRM\MessengerKafka\`, `Monolog\`, `Prometheus\`), because `--report-uncovered --fail-on-uncovered` fails on a dependency of a covered class to a class in no layer; `AGENTS.md` verification list and skill inventory; `.claude/**` (run `/sdlc-setup` to create `.claude/php-sdlc.yml`). Opened at the start of S13.1 | S13.2, S13.3, S13.4, S13.5, all    |
| H3  | Re-triage of the open issues and pull requests of this repository for the S0.3 clean-up (this session had no GitHub read access)                                                                                                                                                                                                                                                                                                                                                                                                                       | before E0 close                    |
| H4  | Enable the branch ruleset and required workflow `service-ci.yml` on the template                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | S13.4                              |

## Story S13.1 - Slim production image and probes (3 days, independent)

As a service developer, I want a non-root, read-only, slim FrankenPHP image with no composer or git and `/healthz` and `/api/health` probes, so that PHP services share one hardened base.
Org: S13.1. Traces: FR-64, NFR-14. Requirements: PT-FR-1 to PT-FR-5, PT-FR-19, PT-FR-20, PT-NFR-1, PT-NFR-2, PT-NFR-4.

| Task    | Work (files)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           | Verification                                              |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------- |
| T13.1.1 | Record the baseline: `docker build --target frankenphp_prod`, image size, layer list, `docker run --rm <img> sh -c 'ls -a /srv/app; id'` showing `.env`, `.env.local.php`, `composer`, `git`, `www-data`. Save to the PR description                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | commands and outputs in the PR                            |
| T13.1.2 | Spike: add `rdkafka` to `install-php-extensions` in `Dockerfile` base and prove it builds and loads on linux/amd64 and linux/arm64 (`docker buildx build --platform linux/amd64,linux/arm64`, `php -m \| grep rdkafka`). Decide Alpine versus Debian by evidence (R-T1)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | build log, `php -m` output on both architectures          |
| T13.1.3 | Prove boot without `.env`: build the prod stage with `.env` excluded (`.dockerignore`), `APP_ENV=prod`, `APP_RUNTIME_OPTIONS={"disable_dotenv":true}`; request `GET /api/health` with env supplied by `docker run -e`. Remove `composer dump-env prod` (R-T3)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          | `scripts/image-check.sh` section "boot"                   |
| T13.1.4 | Restructure `Dockerfile`: stages `base` (extensions, no git/curl/composer), `vendor` (composer, `composer install --no-dev --classmap-authoritative`, `cache:warmup --env=prod`), `frankenphp_dev` (as today), `frankenphp_prod` (copy `/srv/app` from `vendor`, `COPY infrastructure/docker/caddy/Caddyfile.prod /etc/caddy/Caddyfile`, `USER 10001:10001`, `ENTRYPOINT ["frankenphp","run","--config","/etc/caddy/Caddyfile"]`, `HEALTHCHECK` with busybox `wget`). Pin every `FROM` by `@sha256` digest. Writable dirs `/data /config /srv/app/var` owned by uid 10001                                                                                                                                                                              | `make image-check`                                        |
| T13.1.5 | Add `infrastructure/docker/caddy/Caddyfile.prod` (ADR-T4: `:8080`, `/ping`, `/healthz`, `/api/health` via `php_server` with `APP_ENV prod`, graceful `grace_period`) and move the current entrypoint logic to `docker-entrypoint-dev.sh` used only by `frankenphp_dev`. Replace `BrokerCheckSubscriber` SQS call by a Kafka metadata check behind an interface (`BrokerHealthProbeInterface`) so S13.1 compiles before S13.2: the interim implementation reports "not configured" as healthy only when `KAFKA_BROKERS` is empty and as unhealthy otherwise (the real probe lands in T13.2.5). Update `HealthCheckContext` and the two BrokerCheck tests accordingly. Make the cache pool `CACHE_DSN`-driven in `config/packages/cache.yaml` (PT-FR-20) | `make unit-tests`, `make integration-tests`, `make behat` |
| T13.1.6 | Add `scripts/image-check.sh` and `make image-check`: builds `frankenphp_prod`; asserts uid not 0 and numeric; no `composer`, `git`, `curl`; no `.env*`, no `.env.local.php`, no `tests/`; `php -m` has `rdkafka`, `opcache`, `pdo_pgsql`; `docker run --read-only --tmpfs /tmp -v` for the three writable paths answers `/ping` and `/healthz` 200; SIGTERM exits within grace; runs Trivy (`aquasec/trivy` pinned by digest) with `--severity CRITICAL --exit-code 1`. Add bats tests `tests/CLI/bats/make_image_check_tests.bats` (including the negative cases: a planted `.env` fails the check). Update `docker-compose*.yml` healthcheck and ports (`8080`) and `.github/dependabot.yml` (docker ecosystem for digests)                          | `make image-check`, `make bats`                           |

Acceptance (org, kept verbatim in meaning):

- Given the image, when scanned and run, then it runs as non-root with a read-only root and Trivy shows no critical finding (T13.1.6).
- Given a `.env` file in the image, when the image check runs, then it fails (T13.1.6 negative bats test).
- Added: Given `/ping`, `/healthz` and `/api/health`, when the database or Kafka is down, then liveness stays 200 and readiness fails (Behat scenarios exist for DB, cache and the broker; the broker scenario, today mocking `SqsClient`, is rewritten against `BrokerHealthProbeInterface`).

Verification: image tests, Trivy, `make behat` health scenarios, `make validate-configuration` (locked files untouched).

## Story S13.2 - Shared Messenger Kafka transport (5 days, independent)

As a service developer, I want a Messenger transport on `ext-rdkafka` with `auto_setup: false`, retry and DLQ topics and keys by aggregate id, so that user-service and core-service share one transport.
Org: S13.2. Depends on S5.2 and S27.4. Traces: FR-32, FR-64. Requirements: PT-FR-6, PT-FR-7, PT-FR-18, PT-NFR-2, PT-NFR-3, PT-NFR-8.

| Task    | Work (files)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | Verification                                                             |
| ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ |
| T13.2.1 | Scaffold `packages/messenger-kafka/` (`composer.json` requiring `php >=8.2`, `ext-rdkafka`, `symfony/messenger:^7.2`; `src/`, `tests/`, `phpunit.xml.dist`, `psalm.xml`, php-cs-fixer config, README); root `composer.json` `repositories` path entry, `ext-rdkafka` in `require`; Makefile `package-tests` and `package-static` running in the `php` container; the `Dockerfile` vendor stage copies `packages/` before `composer install` (today only `composer.* symfony.*` are copied first) and the path repository sets `"symlink": false` so the prod image holds a real copy. Request H1 | `make package-static`, `composer validate` in both, `make image-check`   |
| T13.2.2 | Implement `KafkaTransportFactory`, `KafkaTransport`, `KafkaSender` (key from `KeyStamp`, headers from `EnvelopeMetadataStamp`, idempotent producer, `acks=all`, delivery-report wait with `flush_timeout_ms`), `KafkaReceiver` (manual commit after ack, `allow.auto.create.topics=false`, partition-aware `get()`), `KafkaConfig` (env-driven SASL SCRAM and TLS, CA file)                                                                                                                                                                                                                      | unit tests with a fake `RdKafka` adapter interface; `make package-tests` |
| T13.2.3 | Retry and DLQ: on `reject`, republish to `<topic>.retry` with `x-retry-count` and `x-not-before`; after `max_retries` publish to `<topic>.dlq` then commit; `KAFKA_TOPIC_PREFIX` validation for all three names                                                                                                                                                                                                                                                                                                                                                                                  | unit tests; broker integration test                                      |
| T13.2.4 | `auto_setup` guard: factory throws on `auto_setup=true` in `prod`; `scripts/check-kafka-config.sh` fails when any `config/**` or `deploy/**` non-dev, non-test block sets `auto_setup: true` or `auto.create.topics.enable`; `make kafka-config-check`; bats tests including the failing fixture                                                                                                                                                                                                                                                                                                 | `make kafka-config-check`, `make bats`                                   |
| T13.2.5 | Rewrite `config/packages/messenger.yaml` (named transports `domain_events`, `failed`; `routing` example; test env in-memory kept), `.env` `MESSENGER_TRANSPORT_DSN=kafka://...`, `.env.test` unchanged for in-memory; remove `Aws\Sqs\SqsClient` from `config/services.yaml`; replace the interim health probe with the real metadata probe (`KafkaBrokerHealthProbe`, 2 s timeout, read-only)                                                                                                                                                                                                   | `make unit-tests`, `make integration-tests`, `make behat`                |
| T13.2.6 | Compose: replace `localstack` by `kafka` (KRaft) + `kafka-init` in `docker-compose.override.yml` and `docker-compose.load_test.override.yml`; delete `infrastructure/docker/php/init-aws.sh`; broker integration tests (`packages/messenger-kafka/tests/Integration`) with unique topics, bounded polling; run the suite three times consecutively                                                                                                                                                                                                                                               | `make package-tests` x3 recorded in the PR                               |

Acceptance:

- Given a message, when dispatched, then it lands on the topic with the right key (T13.2.2 integration test reads the record and asserts key and headers).
- Given `auto_setup` enabled in a prod config, when CI runs, then it fails (T13.2.4).
- Added: Given a handler that always throws, when `max_retries` is reached, then the record is on `<topic>.dlq` and the offset is committed (T13.2.3).

Verification: PHPUnit with a Kafka container.

## Story S13.3 - Outbox, UUID v7 ids and idempotent consumers (5 days, depends on S13.2 and S13.5)

As a service developer, I want a transactional outbox, UUID v7 event ids and an idempotency middleware, so that at-least-once delivery does not duplicate side effects (R8).
Org: S13.3. Traces: FR-32, FR-64. Requirements: PT-FR-8 to PT-FR-10, PT-NFR-3, PT-NFR-6.

| Task    | Work (files)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           | Verification                                                                                                                                                        |
| ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| T13.3.1 | `UuidV7EventIdFactory` (`Symfony\Component\Uid\Uuid::v7()`) behind `EventIdFactoryInterface` in `src/Shared/Domain/Factory`; `DomainEvent` keeps its constructor; add a named constructor path used by the aggregate to obtain ids from the factory; update `UuidFactoryInterface` tests; envelope builder in the package (`EventEnvelope`, JSON schema `packages/messenger-kafka/resources/event-envelope.schema.json`, provisional per A3)                                                                           | unit tests; schema validation test; `make unit-tests`                                                                                                               |
| T13.3.2 | Outbox persistence: Doctrine entity/mapping (`outbox_event`: `id uuid PK`, `aggregate_id`, `topic`, `message_key`, `payload jsonb`, `headers jsonb`, `occurred_on`, `published_at null`, `attempts`), index `(published_at, id)`, migration `migrations/Version<date>Outbox.php` (expand-only), repository; `scripts/check-expand-only-migrations.sh` and `make migration-lint` (fails on `DROP`, `RENAME`, column type change or `SET NOT NULL` in a migration `up()`), with a bats negative fixture (PT-FR-5)        | `make setup-test-db`, `make integration-tests` (schema validate), `make migration-lint`, `make bats`                                                                |
| T13.3.3 | The reusable outbox writer and relay engine live in the package (`VilnaCRM\MessengerKafka\Outbox\`, Doctrine DBAL only) so user-service and core-service receive them with the transport (strategy §3.9 outbox rule); the template keeps only glue. `OutboxEventBus` implementing `EventBusInterface` (wraps `InMemorySymfonyEventBus`): in the caller's open transaction insert rows with `ON CONFLICT (id) DO NOTHING`, then publish in-process subscribers as today; routing table maps event name to topic and key | unit and integration tests                                                                                                                                          |
| T13.3.4 | Relay (engine in the package, command registered by the template): `bin/console app:outbox:relay --batch=100 --poll-ms=500` (one consumer per pod): transaction with `FOR UPDATE SKIP LOCKED`, produce through the package sender, `UPDATE published_at`, commit; handles SIGTERM after the current batch; gauge `outbox_pending` (PT-FR-12); `app:outbox:purge --older-than=7d`                                                                                                                                       | integration test with a killed relay (process kill between produce and commit: row re-sent once on restart, topic shows at most two records with the same event id) |
| T13.3.5 | `IdempotencyMiddleware` (in the package, `VilnaCRM\MessengerKafka\Idempotency\`) and the template's `ProcessedMessage` mapping/migration (`processed_message(consumer, event_id, processed_at)`, PK `(consumer, event_id)`), registered after `doctrine_transaction`; `app:idempotency:purge`                                                                                                                                                                                                                          | integration test: same event twice yields one handler effect; handler exception rolls the marker back                                                               |
| T13.3.6 | PgBouncer proof: compose profile `pooler` with `edoburu/pgbouncer` or `pgbouncer/pgbouncer` pinned by digest in transaction mode; run the relay and middleware integration tests through it (R-T7); mutation test on the new classes (`make infection`); request H2 for `deptrac.yaml` coverage of the new `src/` classes                                                                                                                                                                                              | `make integration-tests` through the pooler, `make infection`, `make deptrac`                                                                                       |

Acceptance:

- Given the same event delivered twice, when consumed, then the handler's effect happens once (T13.3.5).
- Given a crash between write and publish, when the relay restarts, then no event is lost and the outbox holds exactly one row for the event id; the topic may hold a duplicate that consumers deduplicate (T13.3.4, A8).

Verification: PHPUnit integration; Infection MSI at the repository threshold.

## Story S13.4 - Reference deploy layout and workflows (3 days, depends on S13.1)

As a release manager, I want the section 4.2 layout and workflows for the PHP template, so that generated PHP services pass `service-ci.yml` unmodified.
Org: S13.4. Depends on S12.5 (Rust twin as the pattern), S7.11 (chart OCI publish). Traces: FR-64, NFR-28. Requirements: PT-FR-15, PT-FR-16, PT-FR-18, PT-FR-19, PT-FR-21, PT-FR-22.

| Task    | Work (files)                                                                                                                                                                                                                                                                                                                                                                                                            | Verification                                                                                |
| ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| T13.4.1 | `deploy/chart/Chart.yaml` (dependency `vilna-service`, OCI, version pinned, `Chart.lock` with digest), `templates/all.yaml` (single include), `values.yaml` (ports 8080 and 9090, probes `/ping` and `/api/health`, resources, `workers: relay, consumer`, `kafka.topics` example with the service prefix, env names), `values.schema.json` (typed, required keys, grace period rule)                                   | `make chart-lint` (`helm lint`), `helm dependency build`                                    |
| T13.4.2 | `values-local.yaml` (1 replica, dev-secret, `*.localhost`), `values-test.yaml`, `values-prod.yaml` (2 replicas, HPA bounds), `release.yaml` placeholder (image digest, chart version, source-sha as zero values), empty `sealed/{test,prod}/.gitkeep`, `deploy/routes/service.json`, `deploy/flags/{test,prod}.yaml` (all flags disabled)                                                                               | `make chart-render` (test and prod) + kubeconform; `deploy/chart/tests/` helm-unittest      |
| T13.4.3 | `.github/workflows/ci.yml`, `publish.yml` (`paths-ignore: deploy/chart/release.yaml`), `promote.yml` calling the bootstrap reusable workflows by SHA; permissions minimal; no secrets copied. Keep the 20 existing workflows                                                                                                                                                                                            | CI run on a generated repository; `actionlint` if present                                   |
| T13.4.4 | `scripts/check-thin-chart.sh` and `scripts/check-release-yaml.sh` (fails if `release.yaml` changed by a non-App commit in the PR range), Makefile targets `chart-lint`, `chart-render`, `chart-test`, `chart-thin-check`; bats tests including a thick-template fixture that must fail                                                                                                                                  | `make chart-thin-check`, `make bats`                                                        |
| T13.4.5 | `deploy/Tiltfile` fragment (`docker_build` of `frankenphp_prod`, `helm` with `values-local.yaml`, port forwards 8080 and 9090), `local/services.yaml` entry text documented in README for the bootstrap repo; `docker-compose` kept for non-Tilt use                                                                                                                                                                    | `tilt ci` where available, else recorded as not run                                         |
| T13.4.6 | `.templatesyncignore` listing `deploy/chart/values-*.yaml`, `deploy/chart/release.yaml`, `deploy/chart/sealed/`, `deploy/routes/`, `deploy/flags/` (not `Chart.lock`, which must follow the synced `Chart.yaml`); README section "Deploying a service from this template"; `workspace.dsl` update (Kafka and Valkey replace "AWS SQS" and "Redis" components, `deploy` view) and request H2 for `AGENTS.md`, request H4 | `make validate-configuration`, structurizr export check per `structurizr-architecture-sync` |

Acceptance:

- Given a generated service, when `service-ci.yml` runs, then it passes (T13.4.3, verified on a generated sandbox repository).
- Given a thick template, when the check runs, then it fails (T13.4.4).

Verification: template CI; helm-unittest; kubeconform.

## Story S13.5 - Prometheus metrics and JSON logs (3 days, depends on S13.1)

As a service developer, I want Prometheus metrics (or OTLP) and JSON logs with the trace id instead of EMF, so that PHP services feed the standard rules.
Org: S13.5. Traces: FR-64, FR-50. Requirements: PT-FR-12 to PT-FR-14, PT-NFR-5, PT-NFR-9, PT-NFR-11.

| Task    | Work (files)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | Verification                                                                    |
| ------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| T13.5.1 | Add `symfony/monolog-bundle`; `config/packages/monolog.yaml` (JSON formatter to `php://stdout`, level info in prod, channel `request`); `TraceContext` request-scoped holder, `TraceContextSubscriber` (parse `traceparent`, generate when absent, add response header `traceparent`), `TraceIdProcessor`, `ScrubbingProcessor` (keys from `LOG_SCRUB_KEYS`); Caddy `log { format json }` with the header field                                                                                                             | unit tests for each class; Behat step asserts a JSON log line with a `trace_id` |
| T13.5.2 | Add `promphp/prometheus_client_php`; `config/packages/metrics.yaml` with the APCu adapter; `HttpMetricsSubscriber` on `kernel.terminate` observing `http_server_request_duration_seconds` (buckets documented) and `http_server_requests_total` with labels `method`, `route`, `status` (class); `MetricsController` rendering the registry at `/metrics`                                                                                                                                                                   | unit tests; scrape test asserting the histogram names exist                     |
| T13.5.3 | `Caddyfile.prod` `:9090` site routing only `/metrics` to PHP; `values.yaml` ServiceMonitor port; make sure `/metrics` is absent on `:8080` (negative test in `make image-check`)                                                                                                                                                                                                                                                                                                                                            | `make image-check`                                                              |
| T13.5.4 | `scripts/no-aws-check.sh` and `make no-aws-check`: greps `src config composer.json docker-compose*.yml .env* infrastructure Dockerfile workspace.dsl` for `sqs`, `localstack`, `aws/aws-sdk-php`, `EMF`, `AWS_`, `ecr` (case-insensitive, with an explicit allow-list file for `tests/Load/aws-*` and the policy JSON); bats positive and negative tests; remove `aws/aws-sdk-php` from `composer.json`/`composer.lock`, `AWS_*` and `LOCALSTACK_PORT` from `.env`, update `workspace.dsl` message broker to "Apache Kafka" | `make no-aws-check`, `make composer-validate`, `make check-security`            |
| T13.5.5 | Performance and regression: record `make smoke-load-tests` before and after (A5: no more than 5 percent p95 regression); update `load-testing` evidence; `make openapi-diff` and `make generate-graphql-spec` show no diff                                                                                                                                                                                                                                                                                                  | before and after k6 summaries in the PR                                         |

Acceptance:

- Given a request, when logged, then the line is JSON with a trace id (T13.5.1).
- Given EMF or SQS classes in the template, when the grep gate runs, then CI fails (T13.5.4; the template has none today, so the gate is preventive).

Verification: PHPUnit; grep gate; k6 smoke.

## Story S13.6 - Package and version the shared transport (2 days, depends on S13.3)

As a service developer, I want the transport published as a versioned package consumed by both PHP services, so that both services update together.
Org: S13.6. Traces: FR-64. Requirements: PT-FR-11, PT-NFR-6, PT-NFR-7.

| Task    | Work (files)                                                                                                                                                                                                                                                                                                                                                                                         | Verification                                                              |
| ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------- |
| T13.6.1 | `.github/workflows/package-release.yml`: on tag `messenger-kafka/v*`, run package gates, split `packages/messenger-kafka` (`git subtree split`) and push to `VilnaCRM-Org/php-messenger-kafka` with the matching tag (needs H1)                                                                                                                                                                      | dry-run on a fork or the sandbox repository                               |
| T13.6.2 | `scripts/package-release-check.sh` (`make package-release-check`): compares the public API (classes, interfaces, public methods and constructor signatures; `roave/backward-compatibility-check` pinned) with the previous tag and fails on a break without a major bump; checks `CHANGELOG.md` entry and envelope schema additive-only against the previous tag fixture                             | negative fixture in bats: a removed public method with a minor bump fails |
| T13.6.3 | Consumer install test: a CI job (`package-consumer-test.yml`) that clones user-service and core-service at their default branch, requires `vilnacrm/messenger-kafka` at the candidate version through a `path` or `vcs` repository, runs `composer install` and their unit suite (or a documented smoke subset) and reports results; initially advisory, required once E14 and E15 adopt the package | job log for both services                                                 |
| T13.6.4 | Docs: `packages/messenger-kafka/README.md` (DSN, env, retry and DLQ, outbox and idempotency usage, upgrade guide), `CHANGELOG.md`, README link; first release `messenger-kafka/v1.0.0`; open consumer issues in E14 and E15 referencing the version (orchestrator action)                                                                                                                            | README review; tag listed                                                 |

Acceptance:

- Given a version bump, when both services update, then their suites pass (T13.6.3).
- Given a breaking change without a major bump, when the release check runs, then it fails (T13.6.2).

Verification: Composer install test in both services.

## Story S24.4 - PHP template multi-arch (1 day, depends on S13.1 and S13.4)

As a service developer, I want php-service-template building multi-arch FrankenPHP images with `ext-rdkafka`, so that generated PHP services are multi-arch by default.
Org: S24.4 (E24, owned by bootstrap-infrastructure#327). Depends on S24.2, S13.4. Traces: FR-64, FR-39, NFR-25. Requirements: PT-FR-3, PT-FR-17, PT-NFR-10.

| Task    | Work (files)                                                                                                                                                                                       | Verification                  |
| ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------- |
| T24.4.1 | In `publish.yml`, pass the build inputs the reusable `service-publish.yml` needs: Dockerfile target `frankenphp_prod`, platforms `linux/amd64,linux/arm64`, smoke command `scripts/image-smoke.sh` | publish run on the template   |
| T24.4.2 | `scripts/image-smoke.sh`: runs the image per architecture, asserts `php -m` contains `rdkafka`, `/ping` returns 200 and the process is uid 10001; shared with `make image-check`                   | smoke output per architecture |
| T24.4.3 | Failure path: a deliberately broken `rdkafka` build on arm64 (test branch) blocks the release and nothing is pushed or signed; record the run link                                                 | run link in the PR            |

Acceptance:

- Given the template, when its publish workflow runs, then amd64 and arm64 images are produced with `ext-rdkafka` loaded (T24.4.2).
- Given `ext-rdkafka` failing to build on arm64, when CI runs, then the build fails and blocks the release (T24.4.3).

Verification: template CI run.

## Totals

| Item                      | Count                          |
| ------------------------- | ------------------------------ |
| Stories                   | 7 (S13.1 to S13.6, S24.4)      |
| Agent tasks               | 36 (6 + 6 + 6 + 6 + 5 + 4 + 3) |
| Human or maintainer tasks | 4 (H1 to H4)                   |
| Engineer-days             | 22 (3 + 5 + 5 + 3 + 3 + 2 + 1) |

## Proposed epic issue checklist (VilnaCRM-Org/php-service-template#205)

- [ ] S13.1 Slim production image and probes
- [ ] S13.2 Shared Messenger Kafka transport
- [ ] S13.3 Outbox, UUID v7 ids and idempotent consumers
- [ ] S13.4 Reference deploy layout and workflows
- [ ] S13.5 Prometheus metrics and JSON logs
- [ ] S13.6 Package and version the shared transport
- [ ] S24.4 PHP template multi-arch
