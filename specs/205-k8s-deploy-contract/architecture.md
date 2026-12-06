---
stepsCompleted: [context, current, target, adrs, risks, file-map]
workflowType: 'architecture'
project_name: 'VilnaCRM PHP Service Template - Kubernetes deploy contract'
epic: 'E13 (VilnaCRM-Org/php-service-template#205)'
date: '2026-12-06'
revision: '1 - planning baseline'
inputDocuments:
  [
    specs/205-k8s-deploy-contract/research.md,
    specs/205-k8s-deploy-contract/product-brief.md,
    specs/205-k8s-deploy-contract/prd.md,
  ]
---

# Architecture - PHP template deploy contract (E13)

Org decisions this document inherits (not re-decided here): chart from the library `vilna-service`,
Argo CD Rollout with canary, `deploy/prod` promotion, PostgreSQL 19 on CloudNativePG behind a
transaction-mode PgBouncer Pooler, Kafka (KRaft, SCRAM over TLS, provisioned by the
`kafka-provision` Job), standalone Valkey with a per-service ACL user and prefix, VictoriaMetrics
scraping `/metrics`, cosign signing and multi-arch publishing in the reusable workflows.

## 1. Current versus target

```mermaid
flowchart LR
  subgraph Today
    A1[Fat image: composer, git, curl, .env baked] --> A2[Entrypoint: composer install, DB wait, migrate]
    A2 --> A3[Caddy TLS :443 + Mercure + plain :8081]
    A3 --> A4[HealthCheck -> SQS createQueue]
    A5[InMemory event bus] -.no async.-> A6[(LocalStack SQS)]
  end
  subgraph Target
    B1[Slim image: numeric uid, read-only, rdkafka, no .env] --> B2[Entrypoint: exec frankenphp only]
    B2 --> B3[Caddy plain :8080 + :9090 metrics]
    B3 --> B4[readiness -> DB, cache, Kafka metadata]
    B5[Aggregate events] --> B6[(outbox table, same tx)]
    B6 --> B7[Relay worker] --> B8[(Kafka topics + .retry + .dlq)]
    B8 --> B9[Consumer worker: idempotency middleware]
  end
```

| Concern | Today (code)                                                                                                       | Target                                                                                                                                                                                  |
| ------- | ------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Image   | `Dockerfile` stages `frankenphp_base` (git, curl, composer), `frankenphp_dev`, `frankenphp_prod` (`USER www-data`) | Stages `base` (extensions only), `vendor` (composer, throw-away), `dev`, `prod` (copy of vendor + app, numeric uid, no composer, git, curl, `.env` (zero-byte fallback excepted, R-T3)) |
| Bases   | tag `dunglas/frankenphp:1-php8.3.17-alpine`                                                                        | same line pinned `@sha256`, per-arch verified; the same for composer and installer images                                                                                               |
| Startup | `docker-entrypoint.sh`: composer install, DB wait, migrations, setfacl                                             | prod: no entrypoint logic (`exec frankenphp run`); dev keeps the current script as `docker-entrypoint-dev.sh`                                                                           |
| HTTP    | `{$SERVER_NAME}` TLS + Mercure; `:8081` plain with `APP_ENV` default `test`                                        | prod Caddyfile: `:8080` plain, `APP_ENV=prod` fixed, `/ping` and `/healthz` static, `:9090` metrics; the current Caddyfile stays for compose dev                                        |
| Probes  | compose `HEALTHCHECK` curl `:8081/ping`                                                                            | chart: startup and liveness `/ping`, readiness `/api/health` on `http` port; compose uses busybox `wget`                                                                                |
| Async   | `messenger.yaml` single `dsn` transport, SQS DSN in `.env`, in-memory bus                                          | package transport `kafka://`; `OutboxEventBus` decorating the event bus; relay and consumer commands as chart workers                                                                   |
| Metrics | none                                                                                                               | promphp + APCu; `MetricsSubscriber` for HTTP histogram; transport counters                                                                                                              |
| Logs    | Caddy default                                                                                                      | Monolog JSON to stdout with trace id; Caddy JSON access log with the response trace id                                                                                                  |
| Deploy  | none                                                                                                               | `deploy/` tree of ADR-T8 and PT-FR-15, `.templatesyncignore`, three thin workflows                                                                                                      |
| Local   | compose with LocalStack                                                                                            | compose with Kafka (KRaft) and a topic-init service; `deploy/Tiltfile`                                                                                                                  |

## 2. Target runtime view

```text
 client / gateway ──HTTP :8080──> Caddy ──> FrankenPHP (classic mode) ──> Symfony kernel
                                    │  /ping /healthz (static 200)         │ Doctrine (DB_URL -> Pooler)
                                    │  /api/health (PHP: DB, cache, Kafka) │ Cache (CACHE_DSN -> Valkey)
 vmagent ───────HTTP :9090 /metrics─┘                                      │ OutboxEventBus -> outbox row (same tx)
                                                                           ▼
   worker Deployment "relay"     (bin/console app:outbox:relay)  ── SKIP LOCKED batch ──> Kafka <topic>
   worker Deployment "consumer"  (bin/console messenger:consume kafka_events) <── Kafka <topic>, <topic>.retry
                                                                           └─ failure after retries ──> <topic>.dlq
   vmagent ───────HTTP :9090 /metrics──> each worker pod (own registry, own listener)
```

### 2.1 Outbox and relay sequence

```mermaid
sequenceDiagram
  participant H as Command handler
  participant DB as PostgreSQL (via Pooler)
  participant R as Relay worker
  participant K as Kafka
  H->>DB: BEGIN; write aggregate; INSERT outbox(event_id uuidv7, aggregate_version, key, topic, payload) ON CONFLICT DO NOTHING; COMMIT
  loop every poll interval
    R->>DB: BEGIN; SELECT ... WHERE published_at IS NULL AND next_attempt_at <= now() ORDER BY next_attempt_at, id LIMIT n FOR UPDATE SKIP LOCKED
    R->>K: produce(topic, key=aggregate id, headers=envelope) idempotent, acks=all
    K-->>R: delivery report
    alt delivery report err is 0
      R->>DB: UPDATE published_at; COMMIT
    else delivery failed
      R->>DB: UPDATE attempts = attempts + 1, next_attempt_at = clock_timestamp() + backoff(attempts); COMMIT (published_at stays NULL; the row is skipped until next_attempt_at, so it cannot starve rows for healthy topics; `now()` is fixed at transaction start, so the failure update uses wall-clock `clock_timestamp()`, and the selection sorts by `next_attempt_at, id` so rows that just failed sort after rows waiting since earlier and no row set can monopolise a batch even when a slow batch outlasts the backoff; the batch duration is bounded by the per-message delivery-report wait `flush_timeout_ms` of ADR-T2; the relay gives no per-key order, consumers rely on latest-wins, ADR-T2)
    end
  end
  Note over R,K: crash after produce and before COMMIT: row stays unpublished, re-sent on restart (duplicate on topic, deduplicated by consumer)
```

### 2.2 Consumer idempotency

`IdempotencyMiddleware` wraps `HandleMessageMiddleware` inside Messenger's `doctrine_transaction`
middleware: `INSERT INTO processed_message(consumer, event_id) ON CONFLICT DO NOTHING`; zero rows
inserted means skip the handler and acknowledge. Handler effect and marker commit atomically, so a
crash before commit re-delivers and re-runs, and a crash after commit re-delivers and skips.

## 3. Architecture decision records

### ADR-T1 One package, in the monorepo, split for consumers

Decision: `packages/messenger-kafka/` (namespace `VilnaCRM\MessengerKafka\`) with its own
`composer.json`, `phpunit.xml.dist`, `psalm.xml`, `phpcs`/`php-cs-fixer` config and Makefile
targets (`package-tests`, `package-static`, `package-release-check`). The template requires it
through a `path` repository. A release workflow splits the subtree with the tag
`messenger-kafka/vX.Y.Z` (the monorepo tag stays namespaced and is the release trigger) into the
public repository `VilnaCRM-Org/php-messenger-kafka`, where the same release step pushes the
Composer-parseable tag `vX.Y.Z`; consumers require `vilnacrm/messenger-kafka:^X`. Why: the root quality configuration is locked and scans
`src`; the package must not require a locked-file edit and must be extractable (S13.6).
Consequence: a human-only org action creates the split repository (assumption A2); the package
gates are new files at the same thresholds as the template's (PT-NFR-7). Alternative rejected:
code in `src/Shared/Infrastructure` (needs `deptrac.yaml` changes and cannot be versioned).

### ADR-T2 Plain `ext-rdkafka` transport, `auto_setup` impossible in prod

The factory accepts `kafka://` DSNs. Options: `topic` (required), `group_id`, `retry_topic`,
`dlq_topic`, `key_from` (header or message property), `max_retries`, `retry_delay_ms`,
`flush_timeout_ms`. `auto_setup` is accepted only as `false`; with `true` the factory throws when
`APP_ENV` is `prod` and `allow.auto.create.topics=false` is always set on the consumer. Topic
names are validated against the owning prefix (`KAFKA_TOPIC_PREFIX`), mirroring the provision Job
and S27.4. Credentials come from `KAFKA_BROKERS`, `KAFKA_SASL_USERNAME`, `KAFKA_SASL_PASSWORD`,
`KAFKA_SECURITY_PROTOCOL` (`SASL_SSL`), `KAFKA_CA_FILE` (mounted from the public CA ConfigMap).
Retry: on handler failure the receiver republishes to `<topic>.retry` with `x-retry-count` and
`x-not-before` headers (Kafka has no per-message delay; the retry consumer sleeps until
`not-before`), then to `<topic>.dlq` after `max_retries`, then commits the original offset.

Ordering contract (testable): Kafka orders records per key only on the main topic; the retry path
(and a relay re-send after a failed delivery report) can let a later event of the same aggregate
overtake an earlier one. The package therefore gives no
per-aggregate ordering guarantee across retries. Consumers with state must be idempotent and
tolerate reordering. The supported mechanism is `ordering: latest-wins` on the consumer. Every
latest-wins event carries `aggregate_version`, an integer incremented in the same database
transaction that changes the aggregate and writes the outbox row (a `version` column on the
aggregate row bumped with `UPDATE ... SET version = version + 1 ... RETURNING version`, or the
existing optimistic-lock version where the aggregate has one). It is strictly increasing per
aggregate because writes to one aggregate are serialised by that row lock. The middleware keeps
`(consumer, aggregate_id, last_aggregate_version)` and makes the compare-and-apply atomic per
`(consumer, aggregate_id)` with a conditional upsert as the first statement of the handler's
transaction: `INSERT INTO consumer_watermark(consumer, aggregate_id, last_aggregate_version) VALUES (...) ON CONFLICT (consumer, aggregate_id) DO UPDATE SET last_aggregate_version = excluded.last_aggregate_version WHERE consumer_watermark.last_aggregate_version < excluded.last_aggregate_version RETURNING last_aggregate_version`.
The upsert takes the row lock, so a concurrent delivery for the same key waits until the first
transaction ends and then re-evaluates the `WHERE` against the committed value (PostgreSQL
`READ COMMITTED`). A returned row means the event is newer and the handler runs; no returned row
means an equal or lower version, a duplicate or stale retry, and the event is acknowledged without
calling the handler. A handler failure rolls the watermark back with the transaction. The event id (UUID v7,
minted by `EventIdFactoryInterface`, T13.3.1) is the idempotency key for dedup only and is never an
ordering key: UUID v7 values generated by different PHP processes in the same millisecond can sort
opposite to the real event order (the generator is monotonic within one process only), so a
watermark on the id could skip a newer event or apply an older retry. The column is nullable only for topics without `latest-wins`: `OutboxEventBus` refuses to write an event
whose routing entry is marked latest-wins and has no `aggregate_version`, and the middleware treats a
missing version on a latest-wins consumer as a poison message (retry path, then dlq), never as
applicable. `latest-wins` is meant for
handlers whose events carry the full state they apply. Tests (T13.3.5): event 2 consumed before the
retried event 1 gives one handler effect (event 2) and event 1 is skipped as stale; two events of
one aggregate whose UUIDs sort opposite to their `aggregate_version` order, delivered in UUID
order, leave the higher version's state; a stale retry with a lower version is skipped; concurrent case: the version 6 delivery (main topic) and the version 5 delivery (retry topic) run in two simultaneous transactions against the same key, in both commit orders, and the final state is version 6 with the watermark at 6 and no version 5 effect after it.

### ADR-T3 Outbox for stateful and authoritative topics, direct send only for listed topics

Events on topics with stateful or authoritative consumers (`user.events.v1` in the consuming
service) go through the outbox; this is the set PT-NFR-3 covers. Direct send through the `kafka://`
sender is allowed only for topics named in the `best_effort_topics` list of the package
configuration (empty in the template, each entry documented in `docs`); such topics may lose an
event if the process dies between commit and send and are explicitly excluded from PT-NFR-3.
`make kafka-config-check` fails when a routing entry uses direct send for a topic that is not in
the list. The template ships both senders and one routing example. HTTP requests never hold a
Kafka producer for outbox topics (research finding 7).

### ADR-T4 Prod Caddyfile and ports

New file `infrastructure/docker/caddy/Caddyfile.prod`: global `auto_https off`, `admin off`,
`servers { metrics }` not used (app metrics only), `grace_period {$CADDY_GRACE_PERIOD:20s}`;
site `:8080` with `/ping` and `/healthz` (`respond "pong" 200`), a matcher on `/metrics` and
`/metrics/*` that answers 404 before `php_server` runs, JSON `log` with `format filter` (the exact multi-line block is under the S13.5 table in `epics.md`, T13.5.1: `wrap json`, `fields`, one `replace` per sensitive query parameter in `request>uri query`, matched case-sensitively, and `request>headers>Referer delete`) (T13.5.1) so the URI never carries PII into stdout (PHP sets the response header `X-Trace-Id` with the bare
32-hex trace id, taken from the trace-id field of an incoming `traceparent` or generated, and the access log records it as `trace_id` through
`log_append`; Caddy does not parse `traceparent` itself; the request header stays in the logged request fields), `log_skip` on every Caddy-only
response: the `/ping` and `/healthz` matchers (kubelet probes are not traced requests) and the `:8080` `/metrics` 404 matcher (it never reaches PHP, so it has no `X-Trace-Id`; confirm `log_skip` against the Caddy version of the FrankenPHP image pinned in T13.1.4, when T13.1.5 writes the Caddyfile),
`php_server` with `env APP_ENV prod`; site `:9090` serving `/metrics` through PHP and nothing else (it has no `log` directive, so it writes no access-log line and every other path there is a Caddy-only response that is never logged). Mercure is not in
the prod Caddyfile (core-service removes Mercure in #355; user-service does not use it); the
current `Caddyfile` remains for compose dev. `/metrics` is denied on `:8080` and served only on its own port, so the
same PHP application cannot expose it through `:8080`; the gateway additionally has no route to
`:9090`, and the NetworkPolicy allows vmagent to `:9090` only.

### ADR-T5 Read-only filesystem layout

Writable paths are mounted volumes: `/tmp` and `/srv/app/var` (Symfony cache and logs; cache is
pre-warmed at build time with `cache:warmup --env=prod`, so runtime writes are small),
`/data` and `/config` (Caddy; `autosave off`). `opcache.validate_timestamps=0` and
`opcache.preload` stay (`app.prod.ini`). The chart sets `readOnlyRootFilesystem: true` and the
three emptyDir mounts. `USER 10001:10001` (numeric) replaces `www-data`.

### ADR-T6 No `.env` and no `dump-env` in the image

The prod stage runs with `APP_ENV=prod` and `APP_RUNTIME_OPTIONS={"disable_dotenv":true}` in the
image environment, copies the application without `.env`, `.env.test` and `.env.local.php`
(add `.env` to `.dockerignore` for the prod build; the dev stage mounts the working tree and keeps
`.env`), and does not run `composer dump-env`. `make image-check` fails when any `.env*` file or
`.env.local.php` exists in the image, with one allowance: when the R-T3 fallback is active
(`IMAGE_CHECK_ALLOW_EMPTY_ENV=1`) a zero-byte `/srv/app/.env` passes; a non-empty `.env` or any
other `.env*` file still fails. Risk R-T3: Symfony Runtime must boot without `.env`; proved
in T13.1.3 before the rest of the story builds on it.

### ADR-T7 Observability stack

`promphp/prometheus_client_php` (APCu adapter) for metrics; `symfony/monolog-bundle` for logs.
A `kernel.request` subscriber reads `traceparent`, validates it as `00-<32 hex>-<16 hex>-<2 hex>` with a trace-id that is not all zeros (otherwise generates a new one), stores only the 32-hex trace-id field in a request-scoped
`TraceContext`; the Monolog processor and the outgoing Kafka headers read it. Route label is the
matched route name, never the raw path (PT-NFR-9). Chart metadata (ServiceMonitor port `metrics`
= 9090, path `/metrics`) is in `values.yaml` and mirrored by the library chart default.
Worker metrics: the relay and consumer pods do not share APCu with the HTTP pod, so each worker
pod runs its own metrics listener on `:9090` (`WorkerMetricsServer` in the package, enabled by
`METRICS_LISTEN`). The worker starts the listener as a separate process, `php bin/console app:metrics:serve`, with
`proc_open` (no inherited database or Kafka handles, no fork-safety rules, safe on ZTS PHP where
`pcntl_fork` is not), and the listener serves the fixed-name snapshot file under `/tmp` that the
worker rewrites atomically (temporary file and rename) on every
`WorkerRunningEvent`, every relay iteration and before and after each handler call and retry sleep,
so a scrape is answered while the worker is blocked in a long handler or an `x-not-before` sleep;
the snapshot carries `worker_metrics_snapshot_timestamp_seconds` so staleness is visible, and the
parent sends SIGTERM and reaps the child (`proc_close`) on its own shutdown, the child polls the parent pid and exits when it is gone, and the parent checks on each iteration that the child is alive, respawning it or exiting non-zero after 3 consecutive failures. The worker Deployments mount an `emptyDir` on `/tmp` (T13.4.1). The chart declares the `metrics` port on the worker Deployments and a pod
monitor selects them; the NetworkPolicy admits vmagent to `:9090` on the worker pods as well (no
other ingress); the HTTP pod's `/metrics` never reports worker series.

### ADR-T8 Layout and workflows

`deploy/chart/Chart.yaml` depends on `vilna-service` (OCI, pinned version and digest in
`Chart.lock`); `templates/` holds one file, `all.yaml` = `{{ include "vilna-service.all" . }}`,
plus extras only for the worker Deployments (`relay`, `consumer`) declared as values. The thin
check (`scripts/check-thin-chart.sh`) fails when a template other than `all.yaml` and a declared
allow-list contains a `kind:` document. Existing tool-per-file workflows stay; `ci.yml`,
`publish.yml`, `promote.yml` are added and the existing ones are not merged into them (merging is a
separate decision, see risks).

### ADR-T9 Local development without AWS

`docker-compose.override.yml`, `docker-compose.load_test.override.yml` and the `RUN_LOAD_TEST`
launcher in the `Makefile` (which starts `php database localstack` today) replace `localstack`
with `kafka` (`apache/kafka` KRaft single node, pinned by digest) and `kafka-init` (creates the
template topics with the same names as `deploy/chart/values.yaml` `kafka.topics`); a `valkey`
service is added for `CACHE_DSN`. `MESSENGER_TRANSPORT_DSN` becomes
`kafka://...` in `.env`. The Behat context and the two BrokerCheck tests are rewritten for the
Kafka metadata check.

## 4. File-level change map (by story)

| Story | Create                                                                                                                                                                                                                                                                                                                      | Modify                                                                                                                                                                                                              | Remove                                                  |
| ----- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| S13.1 | `infrastructure/docker/caddy/Caddyfile.prod`, `infrastructure/docker/php/docker-entrypoint-dev.sh`, `scripts/image-check.sh`, `tests/CLI/bats/make_image_check_tests.bats`                                                                                                                                                  | `Dockerfile`, `.dockerignore`, `docker-compose*.yml` (healthcheck, ports), `infrastructure/docker/php/conf.d/app.prod.ini`, `Makefile` (`image-check`), `.github/dependabot.yml`                                    | `docker-entrypoint.sh` logic for prod                   |
| S13.2 | `packages/messenger-kafka/**`, `config/packages/messenger.yaml` (rewritten), `scripts/check-kafka-config.sh`, compose `kafka` services                                                                                                                                                                                      | `composer.json` (path repo, `ext-rdkafka`), `.env`, `Makefile` (`package-tests`, `kafka-config-check`, `RUN_LOAD_TEST` services `php database kafka kafka-init`), `BrokerCheckSubscriber`, its tests, Behat context | `Aws\Sqs\SqsClient` service, `AWS_SQS_*`, `init-aws.sh` |
| S13.3 | `packages/messenger-kafka/src/{Outbox,Idempotency}/**` (writer, relay engine, `IdempotencyMiddleware`), `src/Shared/Infrastructure/Bus/Event/OutboxEventBus.php` (+ Doctrine mapping, migration `Version2026...Outbox.php`), `OutboxRelayCommand` (glue), `UuidV7EventIdFactory`, `scripts/check-expand-only-migrations.sh` | `config/services.yaml`, `DomainEvent` factory call sites, `deptrac` request (maintainer)                                                                                                                            | none                                                    |
| S13.4 | `deploy/**`, `.templatesyncignore`, `.github/workflows/{ci,publish,promote}.yml`, `scripts/check-thin-chart.sh`, `scripts/check-release-yaml.sh`                                                                                                                                                                            | `README.md`, `Makefile` (`chart-lint`, `chart-render`, `chart-test`)                                                                                                                                                | none                                                    |
| S13.5 | `src/Shared/Application/Observability/**` (subscriber, processor), `config/packages/monolog.yaml`, `config/packages/metrics.yaml`, `scripts/no-aws-check.sh`                                                                                                                                                                | `composer.json`, `Caddyfile.prod`, `.env`                                                                                                                                                                           | `aws/aws-sdk-php`, `AWS_*`, `LOCALSTACK_PORT`           |
| S13.6 | `.github/workflows/package-release.yml`, `packages/messenger-kafka/CHANGELOG.md`, `scripts/package-release-check.sh`, `docs/` entry                                                                                                                                                                                         | `packages/messenger-kafka/composer.json`                                                                                                                                                                            | none                                                    |
| S24.4 | none                                                                                                                                                                                                                                                                                                                        | `.github/workflows/publish.yml` (matrix inputs), `scripts/image-smoke.sh`                                                                                                                                           | none                                                    |

Exact class placement inside `src/` follows `code-organization` (directory X holds only class
type X) and must be matched to existing `deptrac.yaml` collectors; any class that deptrac
reports as uncovered becomes a maintainer task (R-T2), never an edit by the agent.

## 5. Quality-gate impact

| Gate                            | Impact                                                                                                                        | Handling                                                                                              |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| deptrac (`--fail-on-uncovered`) | new `src/` classes may be uncovered                                                                                           | place under existing collector patterns; otherwise maintainer task                                    |
| psalm, infection                | psalm covers `src` and `tests`, infection `src`; package outside                                                              | package has its own configs at equal thresholds                                                       |
| php-cs-fixer (locked)           | `.php-cs-fixer.dist.php` uses `in(__DIR__)`, so it also formats `packages/`                                                   | package code follows the root style; never install a `vendor/` inside `packages/` in the working tree |
| phpinsights                     | root run uses the Symfony preset with `exclude: [vendor, CLI/bats/php]`; whether it reaches `packages/` is checked in T13.2.1 | if it does, the package meets the root thresholds as well                                             |
| `validate-configuration.sh`     | `REQUIRED_DIRS` unchanged; locked files unchanged                                                                             | run in every story                                                                                    |
| openapi/graphql snapshots       | no API change                                                                                                                 | `make openapi-diff` must show no diff                                                                 |
| bats                            | new targets need bats coverage                                                                                                | `make-target-maintenance` rule: add tests for each new target                                         |
| load tests                      | `/metrics` and logging overhead                                                                                               | `make smoke-load-tests` before and after                                                              |

## 6. Risks

| ID    | Risk                                                                                                           | Likelihood    | Impact | Mitigation                                                                                                                                                                                                                                                                                                                                                                                                                                                   | Story               |
| ----- | -------------------------------------------------------------------------------------------------------------- | ------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------- |
| R-T1  | `ext-rdkafka` does not build on arm64 Alpine or builds only slowly under emulation                             | M             | H      | Verify first in S13.1 spike (T13.1.2); use native arm64 runners through the reusable workflow; fall back to a Debian-based FrankenPHP image if Alpine fails                                                                                                                                                                                                                                                                                                  | S13.1, S24.4        |
| R-T2  | New classes uncovered by locked `deptrac.yaml`                                                                 | H             | M      | Keep new code in the package; for glue (and vendor-namespace layers), maintainer task H2 with approval label, opened at the start of S13.1                                                                                                                                                                                                                                                                                                                   | S13.2, S13.3, S13.5 |
| R-T3  | Symfony Runtime fails without `.env`                                                                           | M             | M      | Prove in T13.1.3; fallback is a minimal empty `.env` created in the image with no values                                                                                                                                                                                                                                                                                                                                                                     | S13.1               |
| R-T4  | Read-only rootfs breaks Caddy or Symfony cache writes                                                          | M             | M      | `docker run --read-only` test with tmpfs mounts in `make image-check`                                                                                                                                                                                                                                                                                                                                                                                        | S13.1               |
| R-T5  | Duplicate delivery after relay crash                                                                           | H (by design) | L      | Idempotent consumers, idempotent producer (R8 of the org)                                                                                                                                                                                                                                                                                                                                                                                                    | S13.3               |
| R-T6  | Outbox growth and table bloat                                                                                  | M             | M      | Retention command and `outbox_pending` gauge, partial index on `(next_attempt_at, id) WHERE published_at IS NULL`, retry scheduling by `next_attempt_at`                                                                                                                                                                                                                                                                                                     | S13.3               |
| R-T7  | PgBouncer transaction mode breaks `SKIP LOCKED` relay                                                          | L             | H      | Everything inside one transaction, no advisory locks, no `LISTEN`; integration test against a PgBouncer container                                                                                                                                                                                                                                                                                                                                            | S13.3               |
| R-T8  | Template-sync overwrites consumers' diverged Dockerfile and config                                             | H             | M      | `.templatesyncignore`; consumers adopt via E14 and E15 stories, not via sync PRs                                                                                                                                                                                                                                                                                                                                                                             | S13.4               |
| R-T9  | The split repository does not exist when S13.6 starts                                                          | M             | M      | Human-only org task opened at the start of S13.2; consumers can use a Composer `path` repository pointing at `packages/messenger-kafka` in a clone of the template at the release tag meanwhile, with `options.versions` mapping `vilnacrm/messenger-kafka` to the candidate version (Composer cannot infer it from the prefixed tag) (documented fallback; a `vcs` repository on the template tag would expose the root `composer.json`, not the package's) | S13.6               |
| R-T10 | Envelope schema from S5.2 differs from the provisional one                                                     | M             | M      | Schema version field, additive-only rule, CI comparison once available                                                                                                                                                                                                                                                                                                                                                                                       | S13.3               |
| R-T11 | Kafka-dependent tests are flaky in CI                                                                          | M             | M      | Unique topics, bounded polling, container healthcheck, three-run stability check                                                                                                                                                                                                                                                                                                                                                                             | S13.2               |
| R-T12 | The php-backend-sdlc profile `.claude/php-sdlc.yml` is absent, so implementer agents cannot run stage commands | H             | M      | Maintainer task: run `/sdlc-setup` (writes `.claude/**` and the governance block); until then implementers follow `AGENTS.md` and the make targets directly                                                                                                                                                                                                                                                                                                  | all                 |
| R-T13 | Divergence between the PHP (`/ping`) and org story (`/healthz`) probe paths                                    | L             | L      | Both served (A1); chart default documented                                                                                                                                                                                                                                                                                                                                                                                                                   | S13.1               |

## 7. Verification architecture

Every story names its commands in `epics.md`. The general rule from `AGENTS.md`: use `make`
targets, run the relevant part of `composer-validate`, `check-requirements`, `check-security`,
`phpcsfixer`, `psalm`, `psalm-security`, `phpinsights`, `deptrac`, `setup-test-db`, `unit-tests`,
`integration-tests`, `behat`, `infection`, `generate-openapi-spec`, `generate-graphql-spec`,
`validate-configuration`, plus the new targets this epic adds (`image-check`, `package-tests`,
`package-static`, `package-release-check`, `kafka-config-check`, `no-aws-check`, `chart-lint`,
`chart-render`, `chart-test`).
