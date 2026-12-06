---
stepsCompleted: [context, current-state-audit, org-contract, options, findings]
workflowType: 'research'
project_name: 'VilnaCRM PHP Service Template - Kubernetes deploy contract'
epic: 'E13 (VilnaCRM-Org/php-service-template#205)'
date: '2026-12-06'
revision: '1 - planning baseline'
---

# Research - Deploy contract in the PHP template (E13)

## 1. Purpose and sources

The product owner approved the Kubernetes-native migration strategy v1.0 on 2026-12-06. This
document records what `php-service-template` looks like today, what the organisation contract
asks of it, and which options exist. It is repository-scoped: only the part of the migration that
this repository owns (epic E13, the template slice of E24 and the template side of E7 and E6).

Org-wide sources (read before writing, all in `specs/issue-307-k8s-native-platform/` in
VilnaCRM-Org/bootstrap-infrastructure#311): `migration-strategy.md` (§3.7 secrets, §3.8
observability, §3.9 Kafka and Valkey, §4.2 service layout, §4.4 promotion, §5.4 and §5.7 PHP
services), `prd.md` (FR-32, FR-50, FR-64, NFR-14, NFR-28 and neighbours), `architecture.md`
(ADRs, risks R8 and R11), `epics.md` (E13, stories S13.1 to S13.6, S24.4, S7.13).

Repository sources read: `Dockerfile`, `docker-compose*.yml`, `infrastructure/docker/**`,
`Makefile`, `composer.json`, `.env`, `config/**`, `src/**`, `tests/**`, `features/**`,
`.github/workflows/**`, `deptrac.yaml`, `psalm.xml`, `phpinsights.php`, `infection.json5`,
`scripts/validate-configuration.sh`, `workspace.dsl`, `AGENTS.md`, `.claude/skills/**`.

## 2. Current state of the template (verified in code)

| Area                         | Fact                                                                                                                                                                                                                                                                                                                                                                                                                           | Evidence                                                                                             |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| Base image                   | `dunglas/frankenphp:1-php8.3.17-alpine`, pinned by tag only, not by digest                                                                                                                                                                                                                                                                                                                                                     | `Dockerfile` line 4                                                                                  |
| Tooling in the runtime image | `git`, `curl`, `gettext`, `acl`, the `composer` binary and `COMPOSER_ALLOW_SUPERUSER` are in `frankenphp_base`, which the prod stage inherits                                                                                                                                                                                                                                                                                  | `Dockerfile` lines 11 to 24, `COPY --from=composer` after line 43                                    |
| PHP extensions               | `apcu intl opcache openssl pdo_pgsql redis xsl zip`; no `rdkafka`                                                                                                                                                                                                                                                                                                                                                              | `Dockerfile` lines 28 to 36                                                                          |
| User                         | final prod stage ends with `USER www-data` (a name, not a numeric uid)                                                                                                                                                                                                                                                                                                                                                         | `Dockerfile` line 120                                                                                |
| Healthcheck                  | `HEALTHCHECK ... curl -fsS http://localhost:8081/ping`                                                                                                                                                                                                                                                                                                                                                                         | `Dockerfile`, `docker-compose*.yml`                                                                  |
| Baked environment            | `composer dump-env prod` runs at build time from the tracked `.env`; `.env` is tracked in git (`git ls-files .env`) and `.dockerignore` excludes `.env.test`, `.env.local` and `.env.*.local` but not `.env`. The image therefore carries `.env` and `.env.local.php`                                                                                                                                                          | `Dockerfile` line 60, `.dockerignore`, `git ls-files`                                                |
| Entrypoint at runtime        | runs `composer install` when `vendor/` is stale, waits for the database with `bin/console dbal:run-sql`, runs `doctrine:migrations:migrate` when `migrations/*.php` exist, runs `setfacl` as root. All of this writes to the root filesystem and races between replicas                                                                                                                                                        | `infrastructure/docker/php/docker-entrypoint.sh`                                                     |
| HTTP listeners               | `{$SERVER_NAME}` site (TLS, Mercure with a bolt DB in `/data`, `/ping`) and a plain `:8081` site whose `php_server` runs with `APP_ENV {$APP_RUNTIME_HTTP_ENV:test}`, so the default for the plain listener is `test`                                                                                                                                                                                                          | `infrastructure/docker/caddy/Caddyfile`                                                              |
| Probes                       | `/ping` is answered by Caddy (no PHP); `GET /api/health` runs `HealthCheckController`, which dispatches a `HealthCheckEvent` to the DB, cache and broker subscribers and returns 204 or 500                                                                                                                                                                                                                                    | `config/api_platform/resources.yaml`, `src/Internal/HealthCheck/**`, `features/health_check.feature` |
| Broker health check          | `BrokerCheckSubscriber` calls `SqsClient::createQueue('health-check-queue')`, so a readiness probe has a write side effect on the broker                                                                                                                                                                                                                                                                                       | `src/Internal/HealthCheck/Application/EventSub/BrokerCheckSubscriber.php`                            |
| Messenger                    | `config/packages/messenger.yaml` declares a single transport named `dsn` with `MESSENGER_TRANSPORT_DSN` and an empty `routing`; the test environment uses in-memory transports. `MESSENGER_TRANSPORT_DSN` in `.env` is `sqs://localstack:4566/...`                                                                                                                                                                             | `config/packages/messenger.yaml`, `.env`                                                             |
| Event bus                    | `InMemorySymfonyEventBus` publishes `DomainEvent` objects synchronously in process (`MessageBusFactory` builds a bus with only `HandleMessageMiddleware`). There is no outbox, no idempotency and no async transport in use                                                                                                                                                                                                    | `src/Shared/Infrastructure/Bus/**`                                                                   |
| Event ids                    | `DomainEvent::__construct(string $eventId, ?string $occurredOn)`: the id is supplied by the caller; `UuidFactory::create(string)` only wraps a given string. No UUID v7 generation exists. `symfony/uid` 7.3 is already a dependency                                                                                                                                                                                           | `src/Shared/Domain/Bus/Event/DomainEvent.php`, `composer.json`                                       |
| AWS coupling                 | `aws/aws-sdk-php` in `composer.json`; `Aws\Sqs\SqsClient` service in `config/services.yaml`; `AWS_SQS_*` and `LOCALSTACK_PORT` in `.env`; a `localstack` service in `docker-compose.override.yml` and `docker-compose.load_test.override.yml`; `infrastructure/docker/php/init-aws.sh` (empty script); Behat `HealthCheckContext` and two BrokerCheck tests import `SqsClient`; `workspace.dsl` models the broker as "AWS SQS" | `grep -rn -i "sqs\|localstack"`                                                                      |
| EMF                          | The template contains no EMF code and no `observability-instrumentation` skill in `.claude/skills/`. EMF lives in user-service and core-service                                                                                                                                                                                                                                                                                | repository grep, 0 hits                                                                              |
| Metrics and logs             | No `/metrics` endpoint, no metrics library, no `monolog` package (0 hits in `composer.lock`), no trace id handling. Caddy `log` writes the default access log                                                                                                                                                                                                                                                                  | `composer.lock`, `Caddyfile`                                                                         |
| Database                     | Doctrine ORM + DBAL on `pdo_pgsql`; `DB_VERSION=16`; compose uses `postgres:${DB_VERSION}-alpine`; one migration `Version20240121122200.php`; `DB_URL` from the environment                                                                                                                                                                                                                                                    | `config/packages/doctrine.yaml`, `.env`, `migrations/`                                               |
| Cache                        | `cache.app` default (filesystem); Redis adapter commented out; `redis` extension installed                                                                                                                                                                                                                                                                                                                                     | `config/packages/cache.yaml`                                                                         |
| Deploy layout                | None: no `deploy/`, no chart, no Tiltfile, no `release.yaml`, no `.templatesyncignore`. No publish workflow (`grep ghcr` in workflows: 0 hits). 20 tool-per-file workflows (tests, psalm, deptrac, infection, openapi-diff, graphql-diff, schemathesis, load-tests, autorelease, template sync with PAT and with App)                                                                                                          | `.github/workflows/`                                                                                 |
| Quality gates                | `phpinsights.php`, `psalm.xml`, `deptrac.yaml`, `infection.json5` are in the locked list of `scripts/validate-configuration.sh`; a bats test proves a modified locked file fails `make validate-configuration`. `psalm.xml` scans `src` and `tests`; deptrac scans `./src` with `--report-uncovered --fail-on-uncovered`; infection scans `src`                                                                                | `scripts/validate-configuration.sh`, `Makefile` line 114                                             |
| Agent steering               | `AGENTS.md`, `CLAUDE.md`, `.claude/skills/**` exist. No `.claude/php-sdlc.yml` profile exists, so `validate-profile.sh` of the php-backend-sdlc plugin exits 1 here (verified 2026-12-06)                                                                                                                                                                                                                                      | `.claude/`, run of `validate-profile.sh`                                                             |
| Release                      | `autorelease.yml` runs conventional-changelog on push to `main` and bumps `composer.json` `version` (currently 1.11.0)                                                                                                                                                                                                                                                                                                         | `.github/workflows/autorelease.yml`                                                                  |
| Commit convention            | captainhook `commit-msg` regex `^(feat\|fix\|refactor\|build\|chore\|ci\|docs\|style\|perf\|test)\(\#\d+\): .*`                                                                                                                                                                                                                                                                                                                | `captainhook.json`                                                                                   |

## 3. What the organisation contract asks of this repository

| Org item             | Requirement for this repository                                                                                                                                                                               |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| FR-64, E13           | Same layout as §4.2, plus the shared Messenger Kafka transport (`ext-rdkafka`), a slim image and probes, consumed by user-service and core-service; a generated service passes `service-ci.yml` unmodified    |
| FR-32                | One envelope, UUID v7 event ids, key = aggregate id, `<topic>.retry` and `<topic>.dlq`, additive changes only, transactional outbox for topics with stateful or authoritative consumers (`user.events.v1`)    |
| FR-31                | Topics are created by the `kafka-provision` Job; the app must never auto-create (`auto_setup: false`); the Job refuses names without the owning service prefix                                                |
| FR-50, NFR-26        | Prometheus `/metrics` (or OTLP) and JSON logs on stdout with the trace id; W3C trace context propagated                                                                                                       |
| FR-35, FR-39, NFR-25 | Multi-arch (amd64 and arm64) images with `ext-rdkafka` loaded on both, built by the reusable `service-publish.yml`                                                                                            |
| FR-40                | Base images by digest; Trivy blocks critical findings; no ECR                                                                                                                                                 |
| FR-41, FR-43         | Library chart `vilna-service`; probes (`/ping` startup and liveness, `/api/health` readiness by default); `preStop` and grace; PreSync migration Job (expand only); worker Deployments (one consumer per pod) |
| FR-45                | `deploy/chart/release.yaml` is written only by the org GitHub App; the template ships a placeholder                                                                                                           |
| NFR-14               | Non-root, read-only root filesystem, Pod Security `restricted`, resource requests                                                                                                                             |
| NFR-28               | Thin chart (`{{ include "vilna-service.all" . }}` plus extras), identical layout across deployable repositories, template-sync keeps service values                                                           |
| FR-55                | Local whole-product k3d: a `deploy/Tiltfile` fragment (`docker_build` + `helm(values-local)` + port forwards)                                                                                                 |
| FR-34                | PHP services use the standalone `valkey` with their own ACL user and key prefix (`us:`, `cs:`) with no code change                                                                                            |
| FR-65, §3.2          | PHP services run behind the Pooler in transaction mode on PostgreSQL 19: no session state, no advisory locks                                                                                                  |
| Strategy §3.7        | JWT/OAuth key pairs and secrets mounted, never generated per pod, never baked into the image; `composer dump-env` is not run with real values                                                                 |

## 4. Options considered

### 4.1 Kafka client for Messenger

| Option                                                                                                                                    | Verdict                                                                                                                                                                                 |
| ----------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A. Community Messenger bridge (for example `koco/messenger-kafka`)                                                                        | Rejected as the base: third-party release cadence, needs review against the `auto_setup: false`, SCRAM/TLS, retry/DLQ and key-by-aggregate rules. Kept as a reference for test fixtures |
| B. A thin in-house transport on `ext-rdkafka` (`TransportFactoryInterface`, `TransportInterface`, `SenderInterface`, `ReceiverInterface`) | **Chosen.** The org contract names `ext-rdkafka` and a shared transport owned by this repository; the surface is small (sender, receiver, config, ack/reject)                           |
| C. Pure-PHP client                                                                                                                        | Rejected: the org contract fixes `ext-rdkafka`; pure PHP clients have weaker maintenance and no librdkafka feature set (SASL SCRAM, idempotent producer)                                |

### 4.2 Where the transport lives

| Option                                                                                                                                                                                                                                                                                             | Verdict                                                                                                                                                                                                                                                                         |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A. `src/Shared/Infrastructure/...` inside the template                                                                                                                                                                                                                                             | Rejected for the core: `deptrac.yaml` runs with `--fail-on-uncovered` and its Infrastructure collector lists fixed class-type directories, and the file is locked. Every new directory would need a maintainer-approved edit. A copy-paste into two services also defeats S13.6 |
| B. A package inside the template repository (`packages/messenger-kafka/`, own `composer.json`, namespace `VilnaCRM\MessengerKafka\`, own tests and gates), required by the template through a Composer `path` repository, split to a versioned public repository for user-service and core-service | **Chosen.** Outside the scanned `src` tree, so the locked configs stay untouched; it is extractable and versionable (S13.6) from day one. Requires a new public split repository (human-only org action)                                                                        |
| C. A separate repository from the start                                                                                                                                                                                                                                                            | Rejected for now: the contract says the transport is owned by this repository; a monorepo path package keeps the template tests and the transport in one PR until a first release is cut                                                                                        |

### 4.3 Metrics

| Option                                                                                               | Verdict                                                                                                                                                                                                                                                                                                |
| ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| A. `promphp/prometheus_client_php` with the APCu adapter, `/metrics` on a separate internal listener | **Chosen.** `apcu` is already installed; FrankenPHP serves requests from one process, so APCu is shared across threads; pull model matches ServiceMonitor. Worker pods (relay, consumer) do not share APCu with the HTTP pod, so each worker pod exposes its own `:9090/metrics` (architecture ADR-T7) |
| B. OTLP metrics to VictoriaMetrics                                                                   | Deferred: needs the OpenTelemetry extension or an exporter and a collector path; allowed by the strategy but not needed to meet FR-50                                                                                                                                                                  |
| C. Keep EMF                                                                                          | Rejected by the strategy (no AWS, no EMF)                                                                                                                                                                                                                                                              |

### 4.4 Logging

`symfony/monolog-bundle` with `JsonFormatter` to `php://stdout`, a processor that adds
`trace_id` and `span_id` from the W3C `traceparent` header (generated when absent), and a
scrubbing processor for configured keys (user-service #471 asks for PII scrubbing). Only the 32-hex trace-id field of
`traceparent` (`version-traceid-parentid-flags`) is used as `trace_id`. Caddy access logs switch
to `format json`; PHP also sets a response header `X-Trace-Id` with the bare trace id (so generated
ids are logged too) and the access log records it as `trace_id`, which avoids splitting
`traceparent` in Caddy. `/ping`, `/healthz` and the `:8080` `/metrics` 404 are answered by Caddy without PHP, so they are
skipped in the access log with `log_skip` (confirm against the pinned Caddy version) and every
logged line has a `trace_id`.

## 5. Findings that change the plan

1. **`/healthz` versus `/ping`.** S13.1 and strategy §5.4 say `/healthz`; strategy §4.2 says the
   library chart defaults to `/ping` for startup and liveness. The template already serves
   `/ping` from Caddy. Serve both from the same Caddy handler so either chart default works.
2. **`USER www-data` is a name.** Pod Security `restricted` and a `runAsNonRoot` check need a
   numeric uid in the image or a `runAsUser` in the pod spec. The image gets a numeric `USER`.
3. **`.env` is tracked and shipped.** The "a `.env` file in the image fails the image check"
   criterion of S13.1 fails today by construction. Both `.env` and `.env.local.php` must be
   absent from the prod image; configuration comes only from the environment.
4. **The entrypoint migrates and installs at start.** That contradicts a read-only root
   filesystem and the PreSync migration Job. The prod stage uses a different, minimal entrypoint.
5. **The default `APP_ENV` of the plain listener is `test`.** A prod container that forgets
   `APP_RUNTIME_HTTP_ENV` would serve the test kernel. The prod Caddyfile hard-codes `prod`.
6. **Readiness has a write side effect on the broker** (`createQueue`). It becomes a read-only
   metadata request with a short timeout.
7. **Direct Kafka produce from classic FrankenPHP requests is expensive** (a producer per
   request: connect, metadata, flush). For topics with stateful consumers the HTTP request only
   writes the outbox row; a long-running relay worker owns the producer. For topics without
   stateful consumers the package offers a persistent-producer sender with a short flush, and
   the cost is measured in the load test.
8. **EMF is not in this repository**, so S13.5 is "add Prometheus and JSON logs, and add a grep
   gate that keeps SQS, EMF and the AWS SDK out", not "remove EMF".
9. **Locked configuration.** The template glue (outbox event bus decorator, Kafka health check)
   lives in `src/` and may need `deptrac.yaml` regexes. `deptrac.yaml`, `psalm.xml`,
   `phpinsights.php` and `infection.json5` are locked and AGENTS.md forbids weakening them:
   those edits are escalated to a maintainer with the approval label, never made by an agent.
10. **Template-sync blast radius.** `tempate-sync-pat.yml` and `template-sync-app.yml` open
    monthly PRs in services generated from this template. user-service and core-service have
    diverged; the new Dockerfile, Caddyfile and config will conflict. The consumers move to the
    package and a documented merge path (epics E14 and E15), and `.templatesyncignore` protects
    `values-*.yaml`, `release.yaml` and `sealed/`.
11. **PostgreSQL version.** `.env` pins `DB_VERSION=16`; the strategy runs PostgreSQL 19 behind a
    transaction-mode Pooler. The compose and CI database moves to 19 once the image tag is
    verified (P0 spike E25); nothing in the template may rely on session state or advisory locks.
12. **AWS load-test harness.** `make aws-load-tests` and `tests/Load/aws-*.sh`, `user-data.sh`,
    `*-policy.json` describe an EC2 harness for k6. It is not a runtime dependency. It is left
    unchanged by E13 and listed as an open question for the orchestrator (E10, E24, E30).

## 6. Open questions (answered by assumption, see `prd.md` assumptions)

- Name and ownership of the split repository for the package (assumed `VilnaCRM-Org/php-messenger-kafka`).
- The exact envelope field names (S5.2 in bootstrap has not landed; the package carries a
  provisional schema and a CI check against the bootstrap copy once it exists).
- Whether `ghcr.io/vilnacrm-org/php-service-template` is published at all (assumed yes, as the
  smoke target for S24.4, never promoted or discovered: no topic, no chart path in the cluster).
