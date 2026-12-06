---
stepsCompleted: [document-discovery, traceability, code-grounding, dependency-check, review]
bmalphCommand: implementation-readiness
project_name: 'VilnaCRM PHP Service Template - Kubernetes deploy contract'
epic: 'E13 (VilnaCRM-Org/php-service-template#205)'
date: '2026-12-06'
revision: '3 - pull request review round'
---

# Implementation Readiness - PHP template deploy contract (E13)

## Verdict

**READY WITH CONDITIONS** (PASS for planning; the conditions below gate specific stories, not the bundle).

Independent review: done in revision 2 (see the section "Independent review"). Revision 1 held
only the author's mechanical self-check. The independent reviewer confirmed the verdict, found
no blocking defect, fixed three major and six minor defects in the bundle and left two minor
findings open as conditions C10 and C11.

## Mechanical checks (run by the author, evidence in `run-summary.md`)

| Check                                                                                                              | Result                                          |
| ------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------- |
| Every PT-FR (1 to 22) and PT-NFR (1 to 11) is referenced by at least one story                                     | pass (range-expanding script, 0 uncovered)      |
| Every PT requirement maps to at least one org FR or NFR                                                            | pass (`prd.md` columns "Refines" and section 4) |
| Every org story of E13 (S13.1 to S13.6) and the template slice of E24 (S24.4) appears with its acceptance criteria | pass                                            |
| Every task names concrete files or make targets and a verification                                                 | pass (37 tasks)                                 |
| Current-state claims cite a file; the Dockerfile line numbers were re-checked against the file                     | pass                                            |
| No production code, protected configuration, `AGENTS.md`, `CLAUDE.md` or `.claude/**` changed by this bundle       | pass (`git diff --stat` shows `specs/` only)    |
| No github.com blob URL on a `claude/` branch used as a reference                                                   | pass                                            |

## Alignment with the organisation bundle

- Same story ids and titles as `epics.md` of VilnaCRM-Org/bootstrap-infrastructure#311 (S13.1 to S13.6, S24.4).
- The layout follows strategy §4.2; the probes follow §4.2 and §5.4 (both `/ping` and `/healthz`);
  the Kafka rules follow §3.9 and FR-31 and FR-32; outbox placement follows the outbox rule.
- Disagreements between org documents are resolved by assumptions A1 and A8 (see `prd.md`) and
  are listed for the orchestrator below.

## Conditions and warnings

| ID  | Condition                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    | Gates                      |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------- |
| C1  | Human task H1: the split repository `VilnaCRM-Org/php-messenger-kafka` must exist before S13.6 starts; the fallback is a Composer `path` repository on `packages/messenger-kafka` in a clone of the template at the tag, with `"options": {"versions": {"vilnacrm/messenger-kafka": "X.Y.Z"}}` because Composer cannot infer a version from the tag `messenger-kafka/vX.Y.Z` and would resolve `dev-master` (verified with Composer 2.8: `^1` fails without the option and resolves 1.0.0 with it); a `vcs` repository would expose the root `composer.json` | S13.6                      |
| C2  | Human task H2 (opened at the start of S13.1): `deptrac.yaml` coverage for new `src/` classes and layers for the vendor namespaces they depend on (`RdKafka`, `VilnaCRM\MessengerKafka`, `Monolog`, `Prometheus`), `AGENTS.md` and `.claude/**` updates, and `/sdlc-setup` to create `.claude/php-sdlc.yml`, are maintainer actions under the approval label                                                                                                                                                                                                  | S13.2, S13.3, S13.4, S13.5 |
| C3  | S5.2 (envelope schema) and S27.4 (ACL and prefix tests) are not merged yet; the envelope in S13.3 is provisional (A3) and the CI comparison is added when S5.2 lands                                                                                                                                                                                                                                                                                                                                                                                         | S13.2, S13.3               |
| C4  | `ext-rdkafka` on arm64 Alpine is unproven; the T13.1.2 spike decides Alpine versus Debian before S13.1 builds on it                                                                                                                                                                                                                                                                                                                                                                                                                                          | S13.1, S24.4               |
| C5  | Symfony Runtime without `.env` is unproven; T13.1.3 proves it first                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          | S13.1                      |
| C6  | S24.2 (multi-arch matrix in the reusable workflow) and S12.5 (Rust twin) are inputs of S13.4 and S24.4                                                                                                                                                                                                                                                                                                                                                                                                                                                       | S13.4, S24.4               |
| C7  | The php-backend-sdlc profile is absent: `validate-profile.sh` exits 1 here (verified). Implementer sessions follow `AGENTS.md` and `make` targets until H2 runs `/sdlc-setup`                                                                                                                                                                                                                                                                                                                                                                                | all                        |
| C8  | The AWS k6 harness (`tests/Load/aws-*`) stays outside this epic (A6); its owner must be named by the orchestrator                                                                                                                                                                                                                                                                                                                                                                                                                                            | none                       |
| C9  | The template backlog was not re-triaged (no GitHub read access in this session); H3 stays open                                                                                                                                                                                                                                                                                                                                                                                                                                                               | E0 close                   |
| C10 | The T24.4.3 failure run needs a trigger that the reusable publish workflow accepts off `main` (`workflow_dispatch` or the PR build of `service-ci.yml`); decided with S24.2                                                                                                                                                                                                                                                                                                                                                                                  | S24.4                      |
| C11 | Pre-existing: the `deptrac.yaml` HealthCheck Application collector lists `EventSubscriber`, while the code uses `Application/EventSub` and `Application/Controller`, so the health subscribers and controller are uncovered today; H2 should cover them when the broker probe lands                                                                                                                                                                                                                                                                          | S13.1, S13.2               |

## Warnings for the orchestrator (cross-repository)

1. The org S13.1 says `/healthz`; strategy §4.2 says the library chart probes `/ping`. This bundle
   serves both. The library chart (E7, S7.2) should document that `/ping` is the default.
2. The org S13.5 says "EMF classes in the template"; the template has none (EMF is in user-service
   and core-service). The grep gate is preventive.
3. The org S13.3 AC "exactly once to the outbox" is read as in assumption A8 (at-least-once to
   Kafka, one outbox row, one effect after deduplication). The org text should be reworded.
4. S13.6 needs a decision on where the split repository lives; the org docs say only "a versioned package".
5. The template's `.env` is tracked in git and shipped in today's image; the same may be true in
   user-service and core-service (their E14 and E15 bundles should check).
6. The library chart defaults should expose a metrics port named `metrics` on 9090 (A4), or this
   repository will override it in `values.yaml`.

## Verification plan

Per story, in the order of `AGENTS.md`: `composer-validate`, `check-requirements`,
`check-security`, `validate-configuration`, `phpcsfixer`, `psalm`, `psalm-security`,
`phpinsights`, `deptrac`, `setup-test-db`, `unit-tests`, `integration-tests`, `behat`,
`infection`, `generate-openapi-spec`, `openapi-diff`, `generate-graphql-spec`, then the story's new
targets (`image-check`, `package-tests`, `package-static`, `kafka-config-check`, `migration-lint`, `no-aws-check`,
`chart-lint`, `chart-render`, `chart-test`, `chart-thin-check`, `package-release-check`), and
`smoke-load-tests` for S13.5. After implementation the `bmad-fr-nfr-review-gate` runs against
this bundle: `BMAD_REVIEW_SPEC_PATH=specs/205-k8s-deploy-contract` through the plugin's
`fr-nfr-gate.sh`.

## Independent review

- Status: DONE at revision 2.
- Reviewer: independent readiness agent (did not write the bundle).
- Date: 2026-12-06.
- Inputs: all seven bundle files; `Dockerfile`, `.dockerignore`, `infrastructure/docker/caddy/Caddyfile`,
  `infrastructure/docker/php/docker-entrypoint.sh`, `BrokerCheckSubscriber.php`,
  `config/packages/{messenger,cache}.yaml`, `config/services.yaml`, `.env`, `composer.json`,
  `composer.lock`, `features/health_check.feature`, `deptrac.yaml`, `psalm.xml`, `infection.json5`,
  `phpinsights.php`, `.php-cs-fixer.dist.php`, `scripts/validate-configuration.sh`, `Makefile`,
  `docker-compose*.yml`, `captainhook.json`; org `migration-strategy.md` §3.9, §4.2, §5, §5.4, §5.7,
  `prd.md` FR-32 and NFR-8, `epics.md` S13.1 to S13.6, S24.4 and S7.13.
- Code claims: every current-state claim checked in research §2 is true (Dockerfile lines 4, 11 to 24,
  28 to 36, 43, 45, 60, 120; `.env` tracked and not in `.dockerignore`; entrypoint behaviour;
  `:8081` default `APP_ENV` `test`; `createQueue` probe; SQS service and env; no monolog; one
  migration; 20 workflows; locked file list). One AC note was wrong (finding 4).
- Traceability: PT-FR-1 to PT-FR-22 and PT-NFR-1 to PT-NFR-11 are measurable and mapped to tasks;
  PT-FR-5 lacked a task for its migration lint (finding 6). Every org AC of S13.1 to S13.6 and S24.4
  has a task and a negative or edge test where the org AC is negative.
- Dependencies: no cycle; the recommended order respects every edge; H1 to H4 are placed before the
  stories they gate, after the change to H2 (finding 2).
- Deviations judged: dual `/ping` and `/healthz` (accepted, finding 11), A8 outbox semantics
  (accepted, finding 12), monorepo package split (accepted, with findings 1 to 3 and 9 fixed).

| #   | Severity | Finding                                                                                                                                                                                                                                                        | Disposition                                                                                                   |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| 1   | MAJOR    | Outbox writer, relay and `IdempotencyMiddleware` were placed in the template `src/`, so the versioned package of S13.6 would not carry them, against strategy §3.9 ("it lives in the shared PHP transport (E13)") and the E13 goal (consumed by both services) | fixed: T13.3.3 to T13.3.5 and the file map put the engine in `packages/messenger-kafka`, glue in `src/`       |
| 2   | MAJOR    | `deptrac --report-uncovered --fail-on-uncovered` fails when a covered class depends on a class in no layer; glue in S13.1, S13.2 and S13.5 depends on `RdKafka`, `Monolog`, `Prometheus` and the package, but H2 and C2 gated only S13.3 and S13.4             | fixed: H2, C2 and R-T2 widened (vendor layers, S13.2, S13.3, S13.5), H2 opened at the start of S13.1          |
| 3   | MAJOR    | The `Dockerfile` copies only `composer.* symfony.*` before `composer install` (line 47), so a `path` repository to `packages/messenger-kafka` breaks the image build; a default symlinked path package is not a real copy in the image                         | fixed: T13.2.1 copies `packages/` first, sets `"symlink": false`, verifies with `make image-check`            |
| 4   | MINOR    | S13.1 added AC said Behat covers only DB and cache; `features/health_check.feature` already has a broker scenario (mocking `SqsClient`)                                                                                                                        | fixed: AC says the broker scenario is rewritten against `BrokerHealthProbeInterface`                          |
| 5   | MINOR    | The interim broker probe (T13.1.5) had no defined result when `KAFKA_BROKERS` is set                                                                                                                                                                           | fixed: unhealthy until the real probe of T13.2.5                                                              |
| 6   | MINOR    | PT-FR-5 named a migration lint script that no task created                                                                                                                                                                                                     | fixed: T13.3.2 adds `make migration-lint` with a bats negative fixture; PT-FR-5 maps to S13.3                 |
| 7   | MINOR    | T13.4.6 listed `deploy/chart/Chart.lock` in `.templatesyncignore` (not in PT-FR-22 or S7.13); a synced `Chart.yaml` with a stale lock breaks `helm dependency build`                                                                                           | fixed: `Chart.lock` removed from the list                                                                     |
| 8   | MINOR    | research §2 table rendered broken: unescaped pipes in the commit-message regex split the row                                                                                                                                                                   | fixed: pipes escaped                                                                                          |
| 9   | MINOR    | architecture §5 said phpinsights covers `src` and `tests` only; the locked `.php-cs-fixer.dist.php` uses `in(__DIR__)` and reaches `packages/`, and the phpinsights scope is unproven                                                                          | fixed: §5 rows corrected; the phpinsights scope is checked in T13.2.1                                         |
| 10  | MINOR    | S13.3 depends on S13.5 here, not in the org story; both are in org wave 2                                                                                                                                                                                      | accepted: trace context in the envelope justifies it; no cycle and no wave change                             |
| 11  | MINOR    | Dual `/ping` and `/healthz` (A1) deviates from the single path of each org text                                                                                                                                                                                | accepted: strategy §4.2 (`/ping`) and §5.4 (`/healthz`) disagree; both are static Caddy routes without PHP    |
| 12  | MINOR    | A8 rewords the org AC "published exactly once" to one outbox row plus at-least-once delivery with consumer deduplication                                                                                                                                       | accepted: correct (a relay crash after produce re-sends even with Kafka transactions); org wording, warning 3 |
| 13  | MINOR    | T24.4.3 runs the failure path on a test branch; the reusable publish workflow runs on `main`                                                                                                                                                                   | open: condition C10                                                                                           |
| 14  | MINOR    | Pre-existing deptrac gap: the health subscribers and controller are uncovered today (`EventSub`, `Controller` are not in the collector)                                                                                                                        | open: condition C11, maintainer H2                                                                            |

Counts: 0 BLOCKING, 3 MAJOR (3 fixed), 11 MINOR (6 fixed, 3 accepted, 2 open).

### Review round 3 (pull request review)

19 inline findings, all verified and fixed (table in `run-summary.md`, section "Review round"). Effects
on this report: S13.5 now depends on S13.2 (recommended order S13.1, S13.2, S13.5, S13.3, S13.4,
S24.4, S13.6); C1 fallback is a `path` repository on the package directory; PT-NFR-3 is scoped to
outbox topics with an explicit `best_effort_topics` exclusion; the ordering contract, worker metrics
scrape path and split-repository `vX.Y.Z` tag are specified. Task, requirement and condition counts
are unchanged.

Verdict: **READY WITH CONDITIONS**. Conditions C1 to C11 gate the named stories; none blocks the
bundle or S13.1 from starting.
