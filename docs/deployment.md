# Deployment

A service made from this template runs on the k3s platform of
[bootstrap-infrastructure](https://github.com/VilnaCRM-Org/bootstrap-infrastructure). Argo CD delivers
it from git; nothing here talks to a cluster. The working model is the website; its rules are in
`docs/service-release.md` and `docs/platform-tenancy.md` of bootstrap-infrastructure.

## Image

`infrastructure/docker/Dockerfile` builds the production image for amd64 and arm64: FrankenPHP with
the compiled application and no Composer, compiler, test or `.env` file.

| Port | Path | Answer |
| --- | --- | --- |
| 8080 | `/ping` | Startup and liveness: the server answers itself, without PHP |
| 8080 | `/api/health`, `/healthz/ready` | Readiness: 204 when the database, the cache and Kafka answer |
| 8080 | everything else | The application |
| 8080 | `/version.json` | The commit of the image, which a promotion waits for |
| 9090 | `/metrics` | Prometheus metrics of the server; port 8080 has none |

It runs as user 10001 with a read-only root; only `/tmp` is writable. Logs are JSON lines: those of
the server on stdout, those of the application on stderr. An application line has `service`, `env`,
`trace_id` and `span_id`; the line "A command failed." has only the first two. The trace id is taken from
the `traceparent` header of the request or made new, and the answer carries it in `X-Trace-Id`. Tokens,
passwords and addresses of people are removed, also from the messages of exceptions. A text is cleaned by
patterns, which cannot know every form, so log no dump of a value that holds a secret.

`make check-image` builds the image and checks all of this under the restrictions of the cluster.
`make scan-image` fails on a critical vulnerability or a secret in it.

### Settings

| Variable | Meaning |
| --- | --- |
| `APP_SECRET` | Secret of Symfony |
| `DB_URL`, `DB_VERSION` | PostgreSQL address with the password, and its major version |
| `CACHE_DSN` | Valkey address with the password; empty: each pod caches in `/tmp` |
| `CACHE_PREFIX` | Each key in Valkey begins with it and a colon. The services share one Valkey, and the user of each may use only its own prefix |
| `SERVICE_NAME`, `SERVICE_ENV` | `service` and `env` of a log line; `SERVICE_ENV` is `test` or `prod` |
| `LOG_LEVEL` | Default `notice`. `info` adds a line for each request, which the server logs already |
| `MESSENGER_TRANSPORT_DSN` | `kafka://default` |
| `KAFKA_*`, `OUTBOX_*`, `CONSUMER_*`, `WORKER_*` | [Kafka](kafka.md#settings) |

## Chart

`deploy/chart` is thin. The library chart `vilna-service` renders the Rollout with its canary and
analysis, the Services, the route, the monitors and the ConfigMap. This chart adds only what the
library cannot do yet:

| Template | Adds | Goes away when |
| --- | --- | --- |
| `_helpers.tpl` | Credentials from Secrets and the CA of Kafka on the web pods | S7.6 |
| `workers.yaml`, `worker-metrics.yaml` | The outbox relay and the consumer, with their metrics | S7.5 |
| `migrate.yaml` | The migration Job | S7.5 |
| `purge.yaml` | The daily purge of the outbox and of processed marks | S7.5 |
| `sealed.yaml` | The Secrets in `sealed/<env>/` | The library renders them |

`scripts/ci/check-chart-thin.sh` refuses any other template or kind. `make test-chart` runs the chart
tests, renders every environment and applies the admission rules of the platform; `CHART_ADMISSION_CHECKER`
names `scripts/platform_chart_admission.py` in a checkout of bootstrap-infrastructure.

What the chart expects in its namespace. It holds no value of any of them:

| Name | Keys | Made by |
| --- | --- | --- |
| Secret `php-service-template-app` | `app-secret` | A maintainer, as a SealedSecret in `deploy/chart/sealed/<env>/` |
| Secret `php-service-template-db` | `username`, `password` | The platform, from the namespace `databases`. Nothing does it yet, see 5 below |
| Secret `kafka-user-php-service-template` | `password` | The Kafka add-on |
| ConfigMap `kafka-ca` | `ca.crt` | The platform. Nothing does it yet, see 5 below |

The database password must have only letters and digits, because Kubernetes puts it into a URL.

`release.yaml` is written only by the release App. Its zeros mean that nothing is released.

### Secrets

A maintainer seals `app-secret` with `kubeseal` and the certificate of the cluster and commits the result
as `deploy/chart/sealed/<env>/<name>.yaml`, one SealedSecret in a file. The chart renders the files of its
own environment and refuses any other kind there. The admission rules of the platform do not list the kind
SealedSecret yet, so `make test-chart` fails with the first file until they do.

### Cache

Each pod caches in its own `/tmp` until `cache.secret` names a Secret with the address of Valkey. Add
`valkey` to `vilna-service.egress.classes` with it; the chart refuses one without the other.

## Migrations

The Job runs before the new pods, on the primary and not through the pooler. The pods of the previous
release still run then, so a migration may only **add**:

1. Expand: add a table, or a column that is nullable or has a default. Release.
2. Change the code. Release.
3. Contract: remove the old part in a migration of its own, in a change that leaves `src/` alone, with
   the comment `// Contract phase: <the release that stopped using it>`.

`scripts/ci/check-migrations.sh` enforces it. A failed migration stops the sync and the previous
release keeps running. There is no automatic down migration: a rollback moves the image, and because
the schema only grew, the older code still works.

## Publish

`publish.yml` runs on `main` when the repository variable `SERVICE_PUBLISH_ENABLED` is `true`:

1. `quality`: the make target that `deploy/verify.yaml` names,
2. `publish`: the org workflow builds both architectures, signs and pushes by digest,
3. `smoke`: the signature is verified and `check-image.sh` runs on the published bytes of each
   architecture.

The org workflows `release-pr.yml` and `promote.yml` do the rest; this repository has no promote
workflow.

A promotion to prod reads `/version.json` until every pod answers with the released commit.

## Before the first deploy

The service cannot run on the platform yet. The platform is built for one service, the website, so
bootstrap-infrastructure has to decide (D) and change first:

1. **Kinds (D).** The project of a service with `ingress.from: edge` admits no Deployment, Job, CronJob,
   ServiceMonitor or PrometheusRule, and this chart renders all of them. `make test-chart` prints the
   list. A service with `ingress.from: api-gateway` may render them, but then the synthetic load does not
   reach it. The owner decides which of the two changes.
2. **Secrets behind the edge (D).** Traefik can read every Secret of a namespace that it routes to, and the
   owner accepted that only for services without Secrets (ADR-52). This service has some. The admission policy
   `vilna-route-secrets` refuses each Secret there that has no entry in `routeSecrets.exemptions` of
   `platform/addons/admission-policies`, and `routeSecrets.namespaces` must name the namespace.
3. **Argo Rollouts (D).** The controller watches the namespace of the website alone, and this version watches
   one namespace or all. Until there is a second controller, or one that may read the whole cluster, no web
   pod starts. Its RBAC, its project and `ADDON_EXTRA_NAMESPACES` name the namespace too.
4. **Edge.** The Gateway needs a listener for the hosts of the service, and `gateway.listeners`,
   `loadNamespaces` and the namespaces of the Traefik provider must name its namespace. A public host also
   needs an entry in `PUBLIC_LABELS` of `pulumi/clusters/_zero_trust.py`.
5. **Delivery of Secrets (D).** This depends on 2. SealedSecret has to be an allowed kind of the admission
   rules and of the project, and the namespace has to be in `additionalNamespaces` of the Sealed Secrets
   controller, where ADR-52 allows no namespace with routes today. The replicator copies only to `edge` and
   no Secret, so the login of the database and `kafka-ca` do not arrive; without the first the migration
   waits and the sync stops. To let it copy Secrets is a decision of its own, as it could then read all of
   them.
6. **Catalog.** The entry `platform/tenancy/tenants/<service>.yaml` needs:

   ```yaml
   tenant:
     name: php-service-template
     team: core
     gateway: false
     ingress:
       from: edge
       ports: [8080]
     scrapePorts: [9090]
     egress: [databases, kafka] # and valkey, when cache.secret is set
     kafka: true # refused until S5.3 and S6.5 are done
     size: small # too small for a canary, see 7
     deploy:
       test: true
       prod: false
     syntheticLoad:
       test: true
       prod: true
   ```

7. **Quota.** `small` is the only size, and in test it is too small for a canary: the chart needs 576 Mi of
   requested memory and a limit of 1152 Mi, and the quota has 512 Mi and 1024 Mi. Without room for the canary
   and the load the analysis has no data, and no release gets to prod. A rollout of both workers
   adds 256 Mi and 512 Mi for a moment, and the migration or the purge 96 Mi and 192 Mi. 1 Gi and 2 Gi are
   enough. Each container also counts 256 Mi of ephemeral storage, and the 2 Gi in test admit 8: a canary
   with its load has 7, a rollout of both workers 4 more, a Job 1. So this limit must be 3 Gi.

   | Memory in test | Request | Limit |
   | --- | --- | --- |
   | The stable web pod | 128 Mi | 256 Mi |
   | Two workers, each with its sidecar | 256 Mi | 512 Mi |
   | The canary | 128 Mi | 256 Mi |
   | The synthetic load | 64 Mi | 128 Mi |

8. **Origin of a release.** `scripts/_release_origin.py` needs the first reviewed commit of the service in
   `BASELINES`. It also lets `vilnacrm-app` change only `CHANGELOG.md` and `package.json`, but
   `autorelease.yml` writes the version into `composer.json`. That line must be accepted too, else each
   release after the first changelog is refused.
9. **Observability.** The namespace has to be in `watch`, `watchNamespaces`, `targets`,
   `ADDON_EXTRA_NAMESPACES`, the project and `platform/rbac/observability.yaml`, and the service in `services`
   (docs/observability.md there, "Enable"). Without them no metric is read and no alert fires.
10. **Database and Kafka.** Neither add-on exists yet. The service needs the PostgreSQL cluster with its
    pooler (S25.1, S25.3), the database that `database.name` names and a login role for it (S25.2), and Kafka
    with the user of the service and the topics of `deploy/kafka/topics.yaml` (S5.3). Without the database
    the migration fails and the sync stops.
11. **Promotion.** The release App has to be installed on this repository, with its rulesets
    (docs/service-release.md there). `promote.yml` has the name of the website in it.
    `scripts/_site_probe.py` needs the public hosts of the service in `SITES`, its image and
    chart packages must be public, and prod needs the branch `deploy/prod`.

## Verification

`deploy/verify.yaml` declares how the service is tested: the make target before a publish, the paths
that a deployed release must answer, and the suites that can run against a deployed host.
`scripts/ci/check-verify.sh` fails without the declaration, or when `publish.yml` does not run it.

The org workflow `deployed-verify.yml` (S37.3), which will read the declaration after a deploy, does not
exist yet. Until then the canary analysis is the only check on a deployed release.

## Other files in `deploy/`

| File | For |
| --- | --- |
| `kafka/topics.yaml` | The topics that this service owns ([Kafka](kafka.md#topics)) |
| `routes/<service>.json` | The routes of the service in the API gateway |
| `flags/<env>.yaml` | Feature flags of GO Feature Flag |
| `Tiltfile` | The local cluster |

## Start a service from the template

1. Replace `php-service-template` and `php_service_template` in `deploy/`, `config/packages/` and
   `docker-compose*.yml` and `.env` with the name of the repository; the chart must have that name too.
2. Name the topic prefix and the topics in `deploy/kafka/topics.yaml` and `config/packages/messenger.yaml`.
3. Set the database name and the host names of the route in `deploy/chart/values*.yaml`.
4. Run `make check-deploy` and `make test-chart`.
5. The owner registers the service in the catalog of bootstrap-infrastructure, seals the Secrets, adds
   the cosign key to the environment `publish` and sets `SERVICE_PUBLISH_ENABLED`.

`.templatesyncignore` lists the files that a template sync leaves to the service.
