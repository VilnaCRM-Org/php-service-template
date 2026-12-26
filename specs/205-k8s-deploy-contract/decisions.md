# Decisions of the implementation

The bundle was written before the website went live, before AWS was removed and before user-service
moved to Rust. Where the code differs from it, this list says what is right and which source won.

| Bundle | Built | Why |
| --- | --- | --- |
| ADR-T2: `KAFKA_BROKERS` | `KAFKA_BOOTSTRAP_SERVERS` | The Rust services read this name |
| ADR-T2: headers `x-retry-count`, `x-not-before` | `x-attempts`; the delay counts from the time of the record in the retry topic | The headers of the Rust services |
| ADR-T3 and epics: `aggregate_version` in the envelope, the latest version wins | No version. Handlers that keep state compare `occurredAt` or a version in `data` ([Order](../../docs/kafka.md#order)) | The envelope must equal the Rust one, which has none (S5.2) |
| ADR-T3: the relay holds a transaction while it publishes; `next_attempt_at` | Rows are claimed under a lease. `claimed_until` holds the pause of a refused row | The model of user-service; no lock while the broker is slow |
| Epics: `traceparent` in the envelope or a header | Neither | The Rust services write none; a new header has to be agreed on for both |
| ADR-T4: HTTP metrics of the application with route labels, a counter of produced events | The metrics of FrankenPHP and Caddy, and those of the workers | The canary measures at the edge. The metric names of the workers are those of the Rust services |
| ADR-T5: `/config` and `/data` volumes | Only `/tmp` is writable | One volume is enough, and it is what the library chart mounts |
| ADR-T7: `promphp/prometheus_client_php` with APCu | None in the web pods; a worker writes a file that a sidecar serves | A worker has no HTTP server, and APCu is not shared between processes |
| ADR-T7: `symfony/monolog-bundle`, level `info` | `monolog/monolog` alone, level `notice` | One handler needs no bundle. `info` repeats each request, which Caddy logs already |
| PT-NFR-9: no line without `trace_id` | The line "A command failed." has only `service` and `env` | It must also work when the application does not start. The logger writes the same error with its trace, when there is one |
| ADR-T8: `ci.yml`, `promote.yml` in the service | `publish.yml`, `service-ci.yml`, `chart-testing.yml`, `deploy-checks.yml`; the org promotes | The website and `docs/service-release.md` |
| FR-11: a CI job that installs the package into a consumer | `make check-package-install`: a repository in `var/` stands in for the split one | Nothing is released yet |
| S13.7: `deployed-verify` runs after a deploy | The declaration, its check and the suites, which CI runs against the local stack | The org workflow is in the draft 926 (S37.3), and a workflow can only be pinned to a merged commit |
| ADR-T9: Valkey in Compose | Only for `make platform-tests`, with TLS, logins and Sentinel | A local cache in files is enough; Valkey is optional (`cache.secret`) |
| PT-FR-20: Valkey standalone | Also through Sentinel, with a private authority | The platform runs it so in prod (902) |
| FR-45: the template ships a placeholder `release.yaml` | None; the service adds it with its own name | `service-ci.yml` refuses every later change of the file by a person, so a renamed one could never be merged |
| Assumption A6: E13 leaves the load tests on AWS alone | They are removed | The platform has no AWS, and `check-no-aws.sh` would refuse them |
| T13.7.2: values for a smoke Job | None | `contentSmoke` (926) needs a page with a text, and the template has none |
| PT-FR-15: kubeconform in CI | The admission rules of the platform, in `make test-chart` | The website; they check more than the shape |
| T24.4.3: a CI run with a broken arm64 `rdkafka` | Tried on amd64, by hand: `check-image.sh` fails with "PHP lacks rdkafka" | The arm64 job runs the same script. A pull request only to turn CI red is still to do |
| PT-FR-17: a failed smoke test pushes nothing | The smoke test runs on the pushed digest | The website. A digest that failed is never released |
| The root `Dockerfile` becomes the production image | `infrastructure/docker/Dockerfile` | Pull request 163 edits the root file, which nothing builds any more. The owner closes 163 and deletes the file |
| PostgreSQL 19 | 19 in the chart, 16 in Compose and CI | Assumption A9; E25 moves both. The migration ran on 19 once, by hand |
| Upgrades of libraries belong to Dependabot | Symfony 7.4, API Platform 4.3 and new development tools come with this change ([Upgrades](#upgrades)) | `make check-security` and `composer update` refuse the old versions, and Symfony 7.3 gets no fixes any more |
| user-service is the first consumer of the package | core-service | user-service is written in Rust |
| Budget of 5 % for `/api/health` against `main` | A new [baseline](#baseline-of-apihealth) | The check asks Kafka now; on `main` it asked SQS. What the budget is for, metrics and logs, costs nothing measurable |

## Upgrades

The first four rows and Infection close known vulnerabilities. Infection 0.31 needs PHP-Parser 5, and that needs Psalm 6:

| Package | From | To | Why |
| --- | --- | --- | --- |
| `symfony/*` | 7.2 and 7.3 | 7.4 | Fixes for the known vulnerabilities exist only in 7.4 |
| `phpmailer/phpmailer` | 6.10 | 7.5 | The same. `src/` does not use it |
| `api-platform/core` | 4.1 | `~4.3.23` | The same. 4.4 writes OpenAPI 3.2, which Spectral 6.15 and openapi-diff 2.1 cannot read |
| `twig/twig` and `webonyx/graphql-php` | 3.21 and 15.21 | 3.32 and 15.54 or newer | `make scan-image` refuses a critical vulnerability; the old GraphQL library has two high ones that a request can use |
| `infection/infection` | 0.27 | 0.31 | The old one needs a version of `colinodell/json5` with a known vulnerability. It needs PHP-Parser 5. It makes two mutants less of the untested fixture of the bats tests (one instead of three for `instanceof`), and it covers untested code only with `--with-uncovered`, which `make infection` sets |
| `vimeo/psalm` | 5.26 | 6.5 | The old one does not work with PHP-Parser 5. The new one also reports unused code: what only a service or a framework calls is marked `@psalm-api` |

The worker of Messenger 7.4 acknowledges a message that failed with a recoverable exception, where 7.3.1 rejected
it. The Kafka transport would have lost such an event, so `KafkaReceiver::ack()` now sends it to the retry topic.

## Baseline of `/api/health`

Measured on 23 December 2026 in the production image on a shared host with 4 CPUs, with the rates and
limits of `tests/Load`. `main` (c3d500f) ran in the same image, but with an SQS stub that answers at once;
the new code asked a real Kafka broker (55f0c63).

| Scenario | Limit of p99 | p99 on `main` | p99 now |
| --- | --- | --- | --- |
| Average, 25 requests a second | 200 ms | 23 ms | 33 to 40 ms |
| Stress, 150 requests a second | 1000 ms | 1210 ms at 114 requests a second | 1380 ms at 108 requests a second |
| One after the other, median and p95 | | 16.0 and 18.6 ms | 15.4 and 29.8 ms |

This host is too slow for the stress scenario, on `main` as well. The Kafka check sets the limit: without
it the p99 under stress is 67 ms. CI runs the smoke scenario only.

## Open for the maintainer of `deptrac.yaml`

The file is locked, and its layers do not name the new namespaces. They need these collectors:

| Layer | Class names |
| --- | --- |
| Infrastructure | `Shared\Infrastructure\(Cache\|Factory\|Observability\|Outbox)` |
| Domain | `Shared\Domain\(Factory\|ValueObject)` |
| Logging | `Monolog\` |
| MessengerKafka, a new layer that Infrastructure may use | `VilnaCRM\MessengerKafka\` |
