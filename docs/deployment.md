# Deployment

A service made from this template runs on the k3s platform of
[bootstrap-infrastructure](https://github.com/VilnaCRM-Org/bootstrap-infrastructure). Argo CD delivers
it from git; nothing here talks to a cluster. The working model is the website; its rules are in
`docs/service-release.md` and `docs/platform-tenancy.md` of bootstrap-infrastructure.

## Image

`infrastructure/docker/Dockerfile` builds the production image for amd64 and arm64: FrankenPHP with
the compiled application and no Composer, compiler, test or `.env` file.

| Port | Path                            | Answer                                                       |
| ---- | ------------------------------- | ------------------------------------------------------------ |
| 8080 | `/ping`                         | Startup and liveness: the server answers itself, without PHP |
| 8080 | `/api/health`, `/healthz/ready` | Readiness: 204 when the database, the cache and Kafka answer |
| 8080 | everything else                 | The application                                              |
| 8080 | `/version.json`                 | The commit of the image, which a promotion waits for         |
| 9090 | `/metrics`                      | Prometheus metrics of the server; port 8080 has none         |

It runs as user 10001 with a read-only root; only `/tmp` is writable. Logs are JSON lines: those of
the server on stdout, those of the application on stderr. An application line has `service`, `env`,
`trace_id` and `span_id`; the line "A command failed." has only the first two. The trace id is taken from
the `traceparent` header of the request or made new, and the answer carries it in `X-Trace-Id`. Tokens,
passwords and addresses of people are removed, also from the messages of exceptions. A text is cleaned by
patterns, which cannot know every form, so log no dump of a value that holds a secret. The server logs the
path of a request as it is and none of its query, so put no address of a person into a path.

`make check-image` builds the image and checks all of this under the restrictions of the cluster.
`make scan-image` fails on a critical vulnerability, or on a private key or another secret that Trivy rates high or critical.

### Settings

| Variable                                        | Meaning                                                                                                                                                                                |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_SECRET`                                    | Secret of Symfony                                                                                                                                                                      |
| `DB_URL`, `DB_VERSION`                          | PostgreSQL address with the password, and its major version                                                                                                                            |
| `CACHE_DSN`                                     | Valkey address with the login; empty: each pod caches in `/tmp`. See [Cache](#cache)                                                                                                   |
| `CACHE_CA_FILE`                                 | The authority of Valkey; empty: those of the system                                                                                                                                    |
| `CACHE_PREFIX`                                  | Each key in Valkey begins with it and a colon. The services share one Valkey, and the user of each may use only its own prefix. Letters, digits and `_`: the platform refuses a hyphen |
| `SERVICE_NAME`, `SERVICE_ENV`                   | `service` and `env` of a log line; `SERVICE_ENV` is `test` or `prod`                                                                                                                   |
| `LOG_LEVEL`                                     | Default `notice`. `info` adds a line for each request, which the server logs already                                                                                                   |
| `MESSENGER_TRANSPORT_DSN`                       | `kafka://default`                                                                                                                                                                      |
| `KAFKA_*`, `OUTBOX_*`, `CONSUMER_*`, `WORKER_*` | [Kafka](kafka.md#settings)                                                                                                                                                             |

## Chart

`deploy/chart` is thin. The library chart `vilna-service` renders the Rollout with its canary and
analysis, the Services, the route, the monitors and the ConfigMap. This chart adds only what the
library cannot do yet:

| Template                              | Adds                                                                     | Goes away when           |
| ------------------------------------- | ------------------------------------------------------------------------ | ------------------------ |
| `_helpers.tpl`                        | Credentials from Secrets and the CAs of Kafka and Valkey on the web pods | S7.6                     |
| `workers.yaml`, `worker-metrics.yaml` | The outbox relay and the consumer, with their metrics                    | S7.5                     |
| `migrate.yaml`                        | The migration Job                                                        | S7.5                     |
| `purge.yaml`                          | The daily purge of the outbox and of processed marks                     | S7.5                     |
| `sealed.yaml`                         | The Secrets in `sealed/<env>/`                                           | The library renders them |

`scripts/ci/check-chart-thin.sh` refuses any other template or kind. `make test-chart` runs the chart
tests, renders every environment and applies the admission rules of the platform; `CHART_ADMISSION_CHECKER`
names `scripts/platform_chart_admission.py` in a checkout of bootstrap-infrastructure.
`make check-generated-service` does the same for a service that it makes from this template.

When a pull request changes the chart, `service-diff.yml` writes the difference of the rendered manifests for
test and prod into one comment. It needs no setting and no secret. It must not be a required check: it does not
run on a pull request that leaves the chart alone, and GitHub would wait for it forever. A pull request from a
fork gets the difference only in the summary of the run.

`service-rules.yml` runs on every pull request. It refuses the SDK of AWS in the dependency files. On a template
sync it also refuses a change of `values-*.yaml`, `release.yaml` or `sealed/`, and a `.templatesyncignore` without
the lines that protect them. It does not look at `values.yaml`, which only `.templatesyncignore` protects. It needs
no setting either and is not a required check.

What the chart expects in its namespace. It holds no value of any of them:

| Name                                            | Keys                                                                                | Made by                                                                                                                               |
| ----------------------------------------------- | ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| Secret `php-service-template-app`               | `app-secret`                                                                        | A maintainer, as a SealedSecret in `deploy/chart/sealed/<env>/`                                                                       |
| Secret `pg-role-template`                       | `username`, `password`                                                              | The platform: the owner seals the password of the login once more for this namespace (`databases.<login>.copy`, proposed in 905)      |
| Secret `kafka-user-php-service-template`        | One for each Kafka user of the service, named like the user: `php-service-template` | The library chart, from `kafka.sealedUsers.service` (proposed in 902). Until then a maintainer, as a SealedSecret like the first one  |
| ConfigMap `kafka-ca`                            | `ca.crt`                                                                            | The platform, for each service with the egress class `kafka` (`authorities.kafka` in `platform/tenancy/values.yaml`, proposed in 902) |
| ConfigMap `valkey-ca`, only with `cache.secret` | `ca.crt`                                                                            | The same with the class `valkey` and `authorities.valkey`                                                                             |

The database password must have only letters and digits, because Kubernetes puts it into a URL.

`release.yaml` is written only by the release App, and `service-ci.yml` refuses any other change of it. The
template has none, because nothing of it is released; a service adds the placeholder once
([Start a service](#start-a-service-from-the-template)).

### Secrets

A maintainer seals `app-secret` with `kubeseal` and the certificate of the cluster and commits the result
as `deploy/chart/sealed/<env>/<name>.yaml`, one SealedSecret in a file. The chart renders the files of its
own environment and refuses any other kind there. The admission rules of the platform list the kind
SealedSecret with [its pull request 910](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/910);
until that is merged, and `chart-testing.yml` names a commit with it, `make test-chart` fails with the first
file.

### Cache

Each pod caches in its own `/tmp` until `cache.secret` names a Secret with the address of Valkey. Add
`valkey` to `vilna-service.egress.classes` with it; the chart refuses one without the other. The address,
as 902 describes the store (`docs/valkey.md` there):

| Environment            | `CACHE_DSN`                                                                                                                 |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| test                   | `rediss://<user>:<password>@valkey-0.valkey-test.svc.cluster.local:6379`                                                    |
| prod, through Sentinel | `rediss://<user>:<password>@valkey-sentinel.valkey.svc.cluster.local:26379?sentinel=valkey&auth[]=<user>&auth[]=<password>` |

The store never evicts a key and refuses writes when it is full, so a pool without a lifetime of its own
gets one day. The user of a service may not list keys, so `cache:pool:clear` does nothing there: change
`CACHE_PREFIX` or wait. A web pod connects anew for each request and follows a failover at once; a worker
follows it when it starts again, after an hour at the latest.

`make platform-tests` runs the cache and the Kafka transport against local copies of both stores with TLS, a
private authority, logins and the rights of a service, the cache also through Sentinel.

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

1. `quality`: the make target that `deploy/verify.yaml` names. It starts the stack itself,
2. `publish`: the org workflow builds both architectures, pushes by digest, scans both with Trivy and signs. On
   a critical vulnerability it signs nothing. It accepts a reviewed exception in `.trivyignore.yaml` for at most
   90 days, but `make scan-image` in the checks of a pull request knows no exceptions and stays red,
3. `smoke`: the signature is verified and `check-image.sh` runs on the published bytes of each
   architecture.

The org workflows `release-pr.yml` and `promote.yml` do the rest; this repository has no promote
workflow.

A promotion to prod reads `/version.json` until every pod answers with the released commit. It asks a public
host, so for a service behind the gateway the platform still needs another way (To do, 9).

## Before the first deploy

The service cannot run on the platform yet. bootstrap-infrastructure prepares the backends in
[910](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/910) (`docs/backend-launch.md` there,
with the order of the steps). Nothing here overrides that file. The pull requests 902, 904, 905, 906 and
910 there, and 926 for the tests of a release, are drafts, and one pull request may replace them: what this page takes from them holds when it is
merged.

### Answered

| Question                                             | Answer                                                                                                                                                                                                 | Where                                                                                                                                                               |
| ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Which kinds may the project render?                  | A service with `ingress.from: api-gateway` may render the kinds of this chart; the project of a service behind the edge keeps its short list. One object is still refused, the CronJob: see question 2 | `scripts/platform_tenancy.py`, on `main`                                                                                                                            |
| May a service with Secrets have a route at the edge? | Not under ADR-52. A PHP backend has Secrets, so it stands behind the API gateway and has no `HTTPRoute`. Only a new decision of the owner changes that                                                 | ADR-52, accepted                                                                                                                                                    |
| Who runs its Rollout?                                | A controller of its own, `argo-rollouts-<service>`                                                                                                                                                     | Merged for the CRM in [911](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/911), prepared for four backends in 910                                   |
| How do Secrets arrive?                               | As SealedSecrets: those of the service in its chart, the password of the database through `databases.<login>.copy`                                                                                     | Proposed in 910, [905](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/905), [902](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/902) |
| Is the quota `small` enough?                         | Yes, behind the gateway: see [Quota](#quota)                                                                                                                                                           |                                                                                                                                                                     |

### Open for the owner

1. **What judges a release behind the gateway?** The library chart measures a canary only through a route at
   the edge: `analysis` needs `canary.trafficRouting`, and that needs `httpRoute`. Behind the gateway a
   canary gets its share of the pods, and nobody measures it. This chart still has the route and the
   measured canary, because a test of it refuses a canary that nobody measures. So it passes its checks,
   but it runs in neither kind of namespace: behind the edge the project refuses its kinds and Secrets, and
   for a service behind the gateway the edge does not attach the route. _Recommended:_ the library chart learns to judge the pods of the new revision by
   their own metrics (errors, latency, restarts), as notification-service and user-service each build it for
   themselves now. This chart then drops the route and keeps a measured canary.
2. **How does the purge run?** The admission policy `vilna-tenancy-load-cronjobs` refuses every CronJob of a
   service except the synthetic load in test, so the platform refuses `purge.yaml`. The offline checker
   behind `make test-chart` does not know this policy. _Recommended:_ the relay purges once a day by itself,
   and the CronJob goes away. That needs no new right on the platform and no extra pod.
3. **Where do the certificates of Kafka come from?** The owner decides it in 902, "Turn it on", step 1.
   Without it there is no `kafka-ca`, and neither a web pod nor a worker starts. _Recommended,_ as in 902: a private authority of
   cert-manager.
4. **Where does the API gateway keep its Secrets?** No request reaches a service behind the gateway before
   the gateway runs, and it waits for this decision in 910. _Recommended,_ as there: a namespace only for
   the Secrets.
5. **Does the template itself run on the platform?** It is not among the services of 910. _Recommended:_ no.
   core-service is the first to use the chart, and `SERVICE_PUBLISH_ENABLED` stays off here. CI builds and
   checks the image for both architectures without it.

### To do in bootstrap-infrastructure

1. **Catalog.** The entry `platform/tenancy/tenants/<service>.yaml`:

   ```yaml
   tenant:
     name: <service>
     team: platform
     gateway: false
     ingress:
       from: api-gateway
       ports: [8080]
     scrapePorts: [9090]
     egress: [databases, kafka] # and valkey, when cache.secret is set
     kafka: true # refused (TN001) until 902 is switched on
     size: small
     deploy:
       test: false
       prod: false
   ```

2. **Controller, Sealed Secrets and signatures.** The namespaces of the service in the first two and in
   `platformBindings` of `platform/addons/admission-policies/values.yaml`, as 910 does, and its image in `services`
   of `platform/addons/policy-controller/values.yaml`: a test there compares that list with the catalog. The
   add-ons for Sealed Secrets and for signatures are still off.
3. **Database.** The database and login that `database.name` names in the add-on `databases` (905), with the
   sealed copy of the password for the namespace of the service. The connection is encrypted, but the service
   cannot check who answers (`sslmode=require`), because the platform publishes no authority of PostgreSQL yet. The namespace must have no route, and it
   has to be in the project of the add-on and in `ADDON_FOREIGN_OBJECTS` (PT015).
4. **Kafka.** An owner of the names in `platform/addons/kafka/files/grants.yaml`, else `kafka-provision`
   refuses the whole declaration:

   ```yaml
   <service>:
     topicPrefixes: [<context>.] # the first segment of the names in deploy/kafka/topics.yaml
     users: [<service>]
     groupPrefixes: [<service>]
   ```

   The service then moves `deploy/kafka/topics.yaml` (with `retention.ms` below `config`, as text) and
   `deploy/kafka/access.yaml` below `vilna-service.kafka`, and the owner seals the password twice, for `kafka`
   and for the service. A second Application
   of Argo CD, `<service>-kafka`, creates the topics; without it a service with `kafka: true` cannot be deployed
   (902, `docs/kafka.md`, "Turn it on"). For `kafka-ca` follow 902; `docs/backend-launch.md` in 910 still names the replicator.

5. **Library chart.** This chart uses 0.8.0, the newest release. 905 makes 0.8.1 and 910 makes 0.10.0, but 902 and
   [926](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/926) both make 0.9.0 with other contents:
   one of them needs a new number, and so do the rules that both add under the same names.
6. **Valkey.** With `cache.secret`: a user of the cache in `platform/addons/valkey/values.yaml` with the keys
   `<CACHE_PREFIX>:*`, and the authority in `authorities.valkey`.
7. **Origin of a release.** `scripts/_release_origin.py` needs the first reviewed commit of the service in
   `BASELINES` and its mergers in `MERGERS`. A release commit of this template changes only `CHANGELOG.md`:
   the version is in the tag. `release-pr.yml` has a fixed list of services; 910 adds
   four, any other service needs its entry.
8. **Observability.** The namespace has to be in `watch`, `watchNamespaces`, `targets`, `workloads`,
   `metrics.clients` (which replaces the list of the base values, so keep `argo-rollouts` in it),
   `ADDON_EXTRA_NAMESPACES`, the project and `platform/rbac/observability.yaml` (docs/backend-launch.md
   there, "Switch on the metrics"). Without them no metric is read and no alert fires.
9. **Promotion.** The release App has to be installed on the repository, with its rulesets
   (docs/service-release.md there), its image and chart packages must be public, and prod needs the branch
   `deploy/prod`. `promote.yml` and `service-rollback.yml` offer only `website` and `crm`, and `SITES` in
   `scripts/_site_probe.py` has only their hosts. 910 leaves this open: the service has to be added, with a
   way to read the released commit of a service that has no public host.
10. **Tests of a release.** `deployed-verify.yml` (926) reads the released commit in the same way, and its
    runners reach only the hosts in `SITES`. Behind the gateway it needs a public path of the gateway to the
    service, or a runner in the cluster. Cloudflare also refused the runners of GitHub with 403 (926,
    `docs/test-gates.md`). After some green releases `DEPLOYED_VERIFY_REQUIRED` there names the
    service; before that a promotion does not wait for the suites.

### Quota

`small` has in test 512 Mi of requested memory, a limit of 1024 Mi and 2 Gi of ephemeral storage. A service
behind the gateway needs no synthetic load, and a new worker pod starts only after the old one ended. So
the largest sum, during a canary, just fits:

| Test                               | Request    | Limit       | Containers of 256 Mi ephemeral storage |
| ---------------------------------- | ---------- | ----------- | -------------------------------------- |
| The stable web pod                 | 128 Mi     | 256 Mi      | 1                                      |
| Two workers, each with its sidecar | 256 Mi     | 512 Mi      | 4                                      |
| The canary                         | 128 Mi     | 256 Mi      | 1                                      |
| **Sum**                            | **512 Mi** | **1024 Mi** | **6 of 8**                             |

The migration (96 Mi and 192 Mi) runs before the canary starts. While a worker pod
is replaced its old pod counts until it ended. A service that needs more memory needs a larger size first.

## Verification

`deploy/verify.yaml` declares how the service is tested: the make target before a publish, the paths
that a deployed release must answer, and the make targets that test a deployed release at `SITE_URL`.
`scripts/ci/check-verify.sh` fails without the declaration, when a target is missing, or when a workflow
does not run what is declared. Each suite has a second target with the end `-prod-safe`, which sends only
GET requests. CI runs them against the local stack:

```bash
SITE_URL=http://localhost:8081 make test-deployed-openapi test-deployed-load
```

The org workflows that use the declaration (S36.1, S37.3) come with
[926](https://github.com/VilnaCRM-Org/bootstrap-infrastructure/pull/926). Until then the canary analysis is the
only check on a deployed release. When 926 is merged:

1. In `publish.yml`, move the pin of `service-publish.yml` (twice, also in `SIGNER_REF`) to a commit that
   `platform/signing/workflow-commits.txt` there lists, else its signature is not accepted, and add
   `quality-target: quality` to its `with`. The org workflow then runs the target on the commit that it builds, and
   the own job `quality` can go, together with the two lines of `check-verify.sh` that look for it. Then the variable
   `QUALITY_TARGET_REQUIRED` of the service can be `true`.
2. Copy `docs/examples/deployed-verify.yml` from there to `.github/workflows/deployed-verify.yml` with the
   commit of the merge, `suites: '["test-deployed-openapi", "test-deployed-load"]'` and
   `reports: tests/Load/results`. It needs no `deployed-verify-setup`, because the suites need only Docker.
3. The owner sets the variable `DEPLOYED_VERIFY_ENABLED` when the service has an address (To do, 10).

The chart does not set `contentSmoke` of 926, which looks for a text on the pages of the synthetic load. The load
here asks `/healthz/ready`, which answers without a body, so a service sets it when it has a page of its own.

## Other files in `deploy/`

| File                    | For                                                          |
| ----------------------- | ------------------------------------------------------------ |
| `kafka/topics.yaml`     | The topics that this service owns ([Kafka](kafka.md#topics)) |
| `kafka/access.yaml`     | Its user in Kafka and the rights of it                       |
| `routes/<service>.json` | The routes of the service in the API gateway                 |
| `flags/<env>.yaml`      | Feature flags of GO Feature Flag                             |
| `Tiltfile`              | The local cluster                                            |

## Start a service from the template

1. Replace `php-service-template` and `php_service_template` in `deploy/`, `config/packages/`, `config/services.yaml`,
   `docker-compose*.yml` and `.env` with the name of the repository; the chart must have that name too.
2. Name the topic prefix and the topics in `deploy/kafka/*.yaml` and `config/packages/messenger.yaml`.
3. Set the database name, `CACHE_PREFIX` and the host names of the route in `deploy/chart/values*.yaml`.
4. Add `deploy/chart/release.yaml` with exactly these lines and the name of the repository. `service-ci.yml`
   admits the file once in this form, and the first release needs it:

   ```yaml
   # Written only by release-pr.yml of bootstrap-infrastructure. Do not edit.
   schemaVersion: 1
   service: <service>
   ```

5. Run `make check-deploy` and `make test-chart`. `scripts/ci/check-generated-service.sh` does these five steps in CI
   and shows them as commands.
6. The owner registers the service in the catalog of bootstrap-infrastructure, seals the Secrets, adds
   the cosign key to the environment `publish` and sets `SERVICE_PUBLISH_ENABLED`.

`.templatesyncignore` lists the files that a template sync leaves to the service.
