---
stepsCompleted: [init, stage-log, skill-triage, validation-log, warnings, next-step]
workflowType: 'run-summary'
project_name: 'VilnaCRM PHP Service Template - Kubernetes deploy contract'
epic: 'E13 (VilnaCRM-Org/php-service-template#205)'
author: 'Repository worker subagent (orchestrated by session_01D9nsiYp2n5xYFmrity1EXs)'
date: '2026-12-06'
revision: '1 - planning baseline'
---

# Run Summary - PHP template deploy contract (E13)

## Bundle directory

- planning root: `specs/`
- bundle directory: `specs/205-k8s-deploy-contract`
- branch: `claude/vilnacrm-sdlc-orchestrator-xcu1qj` (created from `main` at 3c17721)
- scope: planning only; no production code, protected configuration, `AGENTS.md`, `CLAUDE.md` or `.claude/**` changed

## Stages run

The php-backend-sdlc `/sdlc-plan` command could not run as written: its first action,
`validate-profile.sh`, exits 1 because `.claude/php-sdlc.yml` does not exist in this repository
(verified, output `profile not found ... run /sdlc-setup`). Creating that profile means editing
`.claude/**`, which is steering configuration and out of scope. The chain was therefore run by
hand, following `commands/sdlc-plan.md` and the `bmad-autonomous-planning` skill of the plugin and
the file names of the existing bundles in user-service (`research`, `product-brief`, `prd`,
`architecture`, `epics`, `implementation-readiness`, `run-summary`). Open questions were resolved
by recorded assumptions (`prd.md` A1 to A9), never by waiting.

| Phase             | Artifact                                                            | Owner                                      | Validation rounds                                             |
| ----------------- | ------------------------------------------------------------------- | ------------------------------------------ | ------------------------------------------------------------- |
| Research          | `research.md`                                                       | repository worker                          | 1 (code claims re-checked, Dockerfile line numbers corrected) |
| Brief             | `product-brief.md`                                                  | repository worker                          | 1                                                             |
| PRD               | `prd.md` (22 FR, 11 NFR, 9 assumptions)                             | repository worker                          | 1                                                             |
| Architecture      | `architecture.md` (9 ADRs, 13 risks)                                | repository worker                          | 1                                                             |
| Epics and stories | `epics.md` (7 stories, 37 agent tasks, 4 human or maintainer tasks) | repository worker                          | 2 (PT-FR-21 added to S13.4 after the coverage script)         |
| Readiness         | `implementation-readiness.md`                                       | author self-check, independent review done | 2                                                             |

Independent readiness review: **not performed by this worker.** The worker's toolset had no
subagent or Task tool (verified with a tool search), so the independent reviewer the brief asks for could
not be spawned. The review instructions are recorded in `implementation-readiness.md`
("Independent review"). Update: the orchestrator dispatched it; the independent readiness agent
recorded it in revision 2 of that file (READY WITH CONDITIONS, 0 blocking, 3 major and 6 minor
findings fixed, 3 accepted, 2 open).

## Skill triage

Verdict rule: EXECUTE means the skill's planning-relevant part was applied and evidence exists;
NOT APPLICABLE carries the reason, usually "implementation-phase skill; executed by the named story".

### Repository skills (`.claude/skills/`, 10)

| Skill                         | Verdict             | Evidence or reason                                                                                                                                          |
| ----------------------------- | ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| api-platform-crud             | NOT APPLICABLE      | no REST resource added or changed; the only route touched is `/api/health`, unchanged in behaviour                                                          |
| ci-workflow                   | EXECUTE (partial)   | ran the runnable subset: `scripts/validate-configuration.sh` OK, `prettier --check` on the bundle; the Docker-based stack (`make ci`) not run, see Commands |
| complexity-management         | NOT APPLICABLE      | no PHP changed; planned classes are small and checked by `phpinsights` in S13.2, S13.3, S13.5                                                               |
| deptrac-fixer                 | EXECUTE (read-only) | read `deptrac.yaml` and `make deptrac` flags (`--fail-on-uncovered`); finding R-T2 and task H2 recorded; nothing edited                                     |
| documentation-sync            | EXECUTE (planned)   | README, `workspace.dsl` and skill inventory impacts listed in `architecture.md` section 4 and T13.4.6; no doc outside `specs/` edited in this PR            |
| load-testing                  | EXECUTE (planned)   | T13.5.5 requires before and after `make smoke-load-tests`; A5 sets the budget; existing k6 layout read (`tests/Load`)                                       |
| openapi-development           | NOT APPLICABLE      | no API contract change; `make openapi-diff` must stay empty (T13.5.5)                                                                                       |
| quality-standards             | EXECUTE             | thresholds and locked files read (`scripts/validate-configuration.sh` locked list); PT-NFR-7 forbids lowering them                                          |
| structurizr-architecture-sync | EXECUTE (planned)   | `workspace.dsl` models "AWS SQS" and "Redis"; update scheduled in T13.4.6 and T13.5.4; no edit now (planning only)                                          |
| testing-workflow              | EXECUTE (planned)   | test levels per story in `epics.md`; existing suites located (`tests/Unit`, `tests/Integration`, `tests/Behat`, `tests/CLI/bats`)                           |

### Plugin skills (`php-backend-sdlc/skills`, 22)

| Skill                         | Verdict                          | Evidence or reason                                                                                                                                                                                    |
| ----------------------------- | -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| api-platform-crud             | NOT APPLICABLE                   | same as the repository skill                                                                                                                                                                          |
| bmad-autonomous-planning      | EXECUTE                          | this bundle is its output                                                                                                                                                                             |
| bmad-fr-nfr-review-gate       | NOT APPLICABLE now               | post-implementation gate; scheduled after S13.6 with `BMAD_REVIEW_SPEC_PATH=specs/205-k8s-deploy-contract`                                                                                            |
| cache-management              | NOT APPLICABLE                   | only a `CACHE_DSN` switch (PT-FR-20); no query caching or invalidation design                                                                                                                         |
| ci-workflow                   | EXECUTE (partial)                | as above                                                                                                                                                                                              |
| clean-architecture-llm        | NOT APPLICABLE                   | no LLM-backed capability                                                                                                                                                                              |
| code-organization             | EXECUTE (planned)                | class placement rule applied to the file map (`architecture.md` section 4); verified when code lands                                                                                                  |
| code-review                   | NOT APPLICABLE                   | no PR comments exist yet (no PR opened by this worker)                                                                                                                                                |
| complexity-management         | NOT APPLICABLE                   | as above                                                                                                                                                                                              |
| database-migrations           | EXECUTE (planned)                | outbox and `processed_message` tables designed expand-only (T13.3.2, T13.3.5); existing migration `Version20240121122200.php` read; plugin skill is Doctrine ORM based, which matches this repository |
| deptrac-fixer                 | EXECUTE (read-only)              | as above                                                                                                                                                                                              |
| documentation-creation        | NOT APPLICABLE                   | the template already has README, CONTRIBUTING and SECURITY; this is an update, covered by documentation-sync                                                                                          |
| documentation-sync            | EXECUTE (planned)                | as above                                                                                                                                                                                              |
| implementing-ddd-architecture | EXECUTE (planned)                | outbox bus decorates the existing `EventBusInterface`; domain stays framework-free (ID factory interface in Domain, Uuid v7 in Infrastructure)                                                        |
| load-testing                  | EXECUTE (planned)                | as above                                                                                                                                                                                              |
| observability-instrumentation | EXECUTE (planned, with conflict) | the plugin skill defaults to AWS EMF; the org contract (FR-50) replaces EMF with Prometheus, so S13.5 does not use the EMF path; the conflict is reported to the orchestrator                         |
| openapi-development           | NOT APPLICABLE                   | as above                                                                                                                                                                                              |
| quality-standards             | EXECUTE                          | as above                                                                                                                                                                                              |
| query-performance-analysis    | NOT APPLICABLE                   | the plugin variant is MySQL or MongoDB oriented; the only new query is the `SKIP LOCKED` batch select, covered by an index in T13.3.2 and tested in T13.3.4                                           |
| security-audit                | NOT APPLICABLE                   | adversarial post-implementation loop; the planning-time security evidence is Trivy in T13.1.6 and the findings in `research.md` section 5                                                             |
| structurizr-architecture-sync | EXECUTE (planned)                | as above                                                                                                                                                                                              |
| testing-workflow              | EXECUTE (planned)                | as above                                                                                                                                                                                              |

## Commands run and results

| Command                                                                                                                                                                               | Result                                                                                                                                                                                                                                                       |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `git status`, `git log`, `git checkout -b claude/vilnacrm-sdlc-orchestrator-xcu1qj`                                                                                                   | clean tree on `main`; branch created                                                                                                                                                                                                                         |
| `CLAUDE_PLUGIN_ROOT=... validate-profile.sh`                                                                                                                                          | exit 1: profile not found (expected, see Stages run)                                                                                                                                                                                                         |
| `grep`/`sed` audit of `Dockerfile`, `Caddyfile`, entrypoint, compose, `config/**`, `src/Internal/HealthCheck/**`, `src/Shared/**`, workflows, `deptrac.yaml`, `psalm.xml`, `Makefile` | evidence tables in `research.md`                                                                                                                                                                                                                             |
| coverage script (range-expanding) over `prd.md` and `epics.md`                                                                                                                        | 0 uncovered PT-FR (22) and PT-NFR (11) after adding PT-FR-21 to S13.4                                                                                                                                                                                        |
| `prettier --check specs/205-k8s-deploy-contract/*.md` (repo `.prettierrc.yml`)                                                                                                        | initially 6 files reformatted with `--write`; then "All matched files use Prettier code style"                                                                                                                                                               |
| `scripts/validate-configuration.sh`                                                                                                                                                   | `[OK] Configuration validation passed`                                                                                                                                                                                                                       |
| `make ...` Docker targets (`make ci`, `make unit-tests`, `make behat`, `make psalm`, `make deptrac`, `make phpinsights`, `make infection`)                                            | **not run**: planning-only change (no PHP, config or Docker file touched) and Docker is not available in this worker environment; the repository's own rule for documentation-only changes is to run the smallest relevant subset and rely on GitHub Actions |
| markdownlint                                                                                                                                                                          | **not run**: not installed here and the repository has no markdown lint gate (only `code-lint-and-prettify.yml` for PHP)                                                                                                                                     |

## Key decisions

- The Kafka transport is a monorepo package (`packages/messenger-kafka`) split to a public repository, to avoid editing locked quality configuration and to satisfy S13.6.
- Both `/ping` and `/healthz` are served; `/metrics` is on its own port.
- Outbox for every topic with a stateful or authoritative consumer; direct send only for topics in `best_effort_topics` (empty in the template); classic FrankenPHP requests never hold a producer for outbox topics.
- The prod image has no `.env`, no composer, no git, no curl, a numeric uid and a different entrypoint and Caddyfile.
- Locked files and steering files are maintainer tasks (H2), never agent edits.

## Warnings and open questions

See `implementation-readiness.md` (conditions C1 to C11 and the six cross-repository warnings) and
`prd.md` assumptions A1 to A9.

## Review round (pull request review, 19 inline findings)

Each finding was verified against the current files and the repository code (`Makefile` line 151,
`config/packages/messenger.yaml`, `.env`, `InMemorySymfonyEventBus`) before editing. All 19 were
valid; none declined. Story, task and requirement counts are unchanged (36 agent tasks, 37 after round 2, 4 human
tasks, 22 FR, 11 NFR); the story order changed (S13.2 before S13.5).

| Finding id | File               | Verdict | Fix                                                                                                                                                                                                                                                                                                                                                                                                                    |
| ---------- | ------------------ | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 4816879709 | `architecture.md`  | FIXED   | deploy-layout reference now names ADR-T8 and PT-FR-15 (no section 4.2 exists)                                                                                                                                                                                                                                                                                                                                          |
| 4816879713 | `architecture.md`  | FIXED   | relay sequence marks a row published only on a successful delivery report; a failed report leaves it unpublished and counts an attempt (PT-FR-9, T13.3.4 test)                                                                                                                                                                                                                                                         |
| 4816879723 | `architecture.md`  | FIXED   | ADR-T2 states the ordering contract: no per-aggregate order across retries, consumers tolerate reordering, `ordering: latest-wins` watermark; PT-FR-10 and T13.3.5 test it; follow-up: the watermark is the transactionally assigned per-aggregate `aggregate_version`, not the UUID v7 id (ids from different processes can sort against event order); T13.3.5 adds a UUID-sorts-opposite test and a stale-retry test |
| 4816879725 | `architecture.md`  | FIXED   | ADR-T3 requires the outbox for stateful or authoritative topics; direct send only for `best_effort_topics` (empty in the template), enforced by `kafka-config-check`                                                                                                                                                                                                                                                   |
| 4816879727 | `architecture.md`  | FIXED   | ADR-T4 denies `/metrics` on `:8080` before `php_server`; gateway exclusion stated; T13.5.3 updated                                                                                                                                                                                                                                                                                                                     |
| 4816879730 | `architecture.md`  | FIXED   | ADR-T6 and T13.1.6: exact zero-byte `.env` allowed only with `IMAGE_CHECK_ALLOW_EMPTY_ENV=1`; bats cases added; follow-up reply: PT-FR-1 and the S13.1 acceptance now state the same exception                                                                                                                                                                                                                         |
| 4816879732 | `architecture.md`  | FIXED   | T13.2.6 and ADR-T9 update the `RUN_LOAD_TEST` launcher (Makefile line 151) to start `kafka kafka-init`; file map updated                                                                                                                                                                                                                                                                                               |
| 4816879735 | `architecture.md`  | FIXED   | R-T9 and readiness C1 fallback is a `path` repository on `packages/messenger-kafka` in a clone at the tag; T13.6.3 aligned                                                                                                                                                                                                                                                                                             |
| 4816879738 | `epics.md`         | FIXED   | S13.5 now depends on S13.2; order S13.1, S13.2, S13.5, S13.3, S13.4, S24.4, S13.6; graph, text and file map (`init-aws.sh` moved to S13.2) updated; counts unchanged                                                                                                                                                                                                                                                   |
| 4816879742 | `epics.md`         | FIXED   | T13.5.1, ADR-T4 and research 4.4: Caddy access log records the response `traceparent` as `trace_id` plus the request header; follow-up: only the 32-hex trace-id field is logged (PHP sets `X-Trace-Id`), probe paths are skipped in the access log, PT-NFR-9 narrowed, three verification cases added; second follow-up: the `:8080` `/metrics` 404 is also skipped in the access log, with a check                   |
| 4816879744 | `epics.md`         | FIXED   | T13.5.4 matches `ecr` as a whole word (`grep -wi`) and adds a bats negative case with an `APP_SECRET` line                                                                                                                                                                                                                                                                                                             |
| 4816879748 | `epics.md`         | FIXED   | split repository receives `vX.Y.Z`, monorepo keeps `messenger-kafka/vX.Y.Z`; T13.6.1, T13.6.4, ADR-T1, PT-FR-11 aligned                                                                                                                                                                                                                                                                                                |
| 4816879751 | `prd.md`           | FIXED   | PT-FR-12 owners split: HTTP, produced and consumed metrics in S13.5, `outbox_pending` in S13.3; PRD story and verification columns and S13.3/S13.5 requirement lines match                                                                                                                                                                                                                                             |
| 4816879754 | `prd.md`           | FIXED   | PT-NFR-3 covers all outbox topics; only `best_effort_topics` may lose events and are excluded explicitly (reconciled with ADR-T3)                                                                                                                                                                                                                                                                                      |
| 4816879756 | `product-brief.md` | FIXED   | problem statement: SQS is configured, but `InMemorySymfonyEventBus` dispatches synchronously with empty Messenger routing                                                                                                                                                                                                                                                                                              |
| 4816879759 | `research.md`      | FIXED   | each worker pod serves its own `:9090/metrics` (`WorkerMetricsServer`, `WorkerRunningEvent`); ADR-T7, PT-FR-12, A4, T13.3.4, T13.4.1, T13.5.2 updated                                                                                                                                                                                                                                                                  |
| 4816879763 | `run-summary.md`   | FIXED   | conditions range now C1 to C11                                                                                                                                                                                                                                                                                                                                                                                         |
| 4816879769 | `run-summary.md`   | FIXED   | checksum table recomputed after the last edit                                                                                                                                                                                                                                                                                                                                                                          |
| 4816879780 | `run-summary.md`   | FIXED   | completed review removed from the next steps                                                                                                                                                                                                                                                                                                                                                                           |

An independent check of this round added consistency fixes: ADR-T2 names where event ids are
minted and that the `latest-wins` watermark is the per-aggregate `aggregate_version`; ADR-T7 admits vmagent to `:9090` on
worker pods; the ServiceMonitor port moved from T13.5.3 to T13.4.1 (the chart exists only after
S13.4); the epic header no longer calls S13.5 free of external dependencies; the key decision on
the outbox matches ADR-T3.

## Review round 2 (pull request review, 11 inline findings)

Each finding was verified against the repository (`infrastructure/docker/caddy/Caddyfile`, `docker-compose*.yml`, `Dockerfile`, `Makefile`, workflows, `tests/Load`) and a local Composer run before editing. All 11 were valid; none declined. Agent tasks are now 37 (T13.3.7 added); stories, requirements and engineer-days are unchanged.

| Finding id | File                          | Verdict | Fix                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| ---------- | ----------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 4817332216 | `architecture.md`             | FIXED   | outbox rows get `next_attempt_at` with capped exponential backoff and jitter; the relay selects `published_at IS NULL AND next_attempt_at <= now() ORDER BY id`, so failed rows no longer monopolise the batch (ADR sequence, R-T6, T13.3.2, T13.3.4 with a `--batch=2` fairness test); `attempts` counting unchanged (no attempt cap or dlq exists for outbox rows)                                                                         |
| 4817332224 | `architecture.md`             | FIXED   | latest-wins watermark is a conditional upsert (`ON CONFLICT DO UPDATE ... WHERE stored < excluded RETURNING`) as the first statement of the handler transaction, serialised per `(consumer, aggregate_id)` by the row lock; handler runs only when a row is returned; concurrent main-topic and retry-topic case added to T13.3.5 and ADR-T2                                                                                                 |
| 4817332229 | `architecture.md`             | FIXED   | ADR-T7 and T13.5.2: the worker metrics listener runs in a separate `app:metrics:serve` process started with `proc_open`, serving an atomically rewritten snapshot file, so scrapes are answered during a long handler or retry sleep; scrape tests during a blocked handler and retry delay added                                                                                                                                            |
| 4817332233 | `epics.md`                    | FIXED   | T13.1.1 baseline now runs `command -v composer git curl`                                                                                                                                                                                                                                                                                                                                                                                     |
| 4817332238 | `epics.md`                    | FIXED   | interim `BrokerHealthProbeInterface` is always unhealthy until T13.2.5 (an empty `KAFKA_BROKERS` is not reachable); PT-FR-4 states an unconfigured broker counts as not reachable; Behat uses a test double for the healthy path                                                                                                                                                                                                             |
| 4817332243 | `epics.md`                    | FIXED   | verified: `docker-compose.yml` and the load-test override build `frankenphp_prod`, the dev override builds `frankenphp_dev` with the `:8081` Caddyfile. Dev listener, `Makefile`, workflows and `tests/Load` stay on `:8081`; the shared compose healthcheck is removed (each stage bakes its own), the prod target is published on `:8080`, and the load-test override maps container `:8080` to host `:8081` with a `wget` check (T13.1.6) |
| 4817332247 | `epics.md`                    | FIXED   | S13.2 now depends on S13.1 (story header, org line, dependency text, mermaid edge `S131 --> S132`, org story mapping); recommended order unchanged                                                                                                                                                                                                                                                                                           |
| 4817332251 | `epics.md`                    | FIXED   | new T13.3.7: `doctrine_transaction` on the command bus, `OutboxEventBus` throws outside a transaction, rollback tests; acceptance line added; totals now 37 agent tasks (6 + 6 + 7 + 6 + 5 + 4 + 3), engineer-days unchanged at 22                                                                                                                                                                                                           |
| 4817332253 | `epics.md`                    | FIXED   | T13.5.1 and ADR-T4: Caddy `format filter` with a `request>uri query` rule replacing the named sensitive parameters; acceptance check with a PII query value; PT-NFR-9 and S13.5 acceptance updated                                                                                                                                                                                                                                           |
| 4817332255 | `epics.md`                    | FIXED   | T13.5.2 snapshot is written on every `WorkerRunningEvent` and every relay iteration; T13.3.4 relay scrape test fails if the loop does not write it                                                                                                                                                                                                                                                                                           |
| 4817332259 | `implementation-readiness.md` | FIXED   | verified with Composer 2.8 (`^1` fails against `dev-master` without it, resolves 1.0.0 with it): the path-repository fallback sets `options.versions` for the candidate version; C1, R-T9 and T13.6.3 aligned                                                                                                                                                                                                                                |

An independent check of this round added four follow-ups: the S13.1 interim readiness probe makes a real `ext-rdkafka` metadata request and the load-test override gains a single-node Kafka service and the prod runtime environment (so the k6 health scenario keeps its 204 between S13.1 and S13.2); the Caddy filter block uses the `fields` wrapper, case-sensitive parameter names and a `Referer` deletion; the worker metrics listener is a separate `proc_open` process with parent supervision and a `/tmp` `emptyDir` instead of a fork; the dev stage and compose port mappings are stated (`80` and `443` move to the dev override, `8080` to `docker-compose.prod.yml`). The backoff exponent is capped and the fairness test uses an injected clock. A last check fixed the compose details: the load-test stack does not include `docker-compose.yml`, so its stale port mappings are removed and `8080` is published once in `docker-compose.prod.yml` through `APP_HTTP_PORT`; the Caddy filter is given as a multi-line block; and the plan states that S13.1 needs no SQS or LocalStack at runtime.

## Artifact checksums (sha256, computed after the final prettier pass; this file excluded)

```text
eafafd0da08d8f9ec052727b0acca654614d19fb7b6fc6bc2db382275ad5922a  research.md
221d74e35ad4890ca361f32dbd42685d1c2ca905e3e0dc28a87931e13ec60f61  product-brief.md
6ba2414da6794d8038da48eabc9f5b5c7da09d4b90a809b47fd4ba6ec517f3f8  prd.md
eb412f6a82e25e49854229590c7d90cd15c255e09bea166f4e8ed5de96b37dfa  architecture.md
b0e5822e78aaf68af4ca91454b33f275848be6698fd4c48fe05122e0784bca34  epics.md
85fdda02d99745f9b89d4c264eecc3da8d56b48a384e0e65eabb188a16202bac  implementation-readiness.md
```

## Next step

Orchestrator: push the review-round changes to the open pull request (title
`docs(#205): plan E13 deploy contract for the PHP template`), and post the proposed checklist on
VilnaCRM-Org/php-service-template#205.
