---
stepsCompleted: [vision, users, scope, success]
workflowType: 'product-brief'
project_name: 'VilnaCRM PHP Service Template - Kubernetes deploy contract'
epic: 'E13 (VilnaCRM-Org/php-service-template#205)'
date: '2026-12-06'
revision: '1 - planning baseline'
inputDocuments: [specs/205-k8s-deploy-contract/research.md]
---

# Product Brief - PHP template deploy contract (E13)

## Problem

`php-service-template` is the parent of user-service and core-service. Today it builds a fat
image (composer, git, curl, a baked `.env`), migrates and installs dependencies at container
start, configures SQS and LocalStack for async messaging although `InMemorySymfonyEventBus`
dispatches domain events synchronously in process and the Messenger routing is empty (SQS is not
on the event path today), and has no chart, no metrics, no JSON logs and no publish workflow. The approved strategy puts every service on Kubernetes with one
reference layout, Kafka instead of SQS and Prometheus instead of EMF. If each PHP service solves
this alone, the two copies drift and the Kafka delivery rules (outbox, idempotency, retry and
DLQ) are implemented twice.

## Vision

A service generated from this template starts life in the platform shape: a small hardened
image, honest probes, a thin chart on `vilna-service`, one shared Messenger Kafka package with
an outbox and idempotent consumers, Prometheus metrics, JSON logs with a trace id, multi-arch
publishing through the bootstrap reusable workflows, and a Tilt fragment. It passes
`service-ci.yml` without edits.

## Users

| User                                                                | Need                                                                                         |
| ------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Service developer (user-service, core-service, future PHP services) | Consume one tested transport and one layout instead of writing them                          |
| Release manager                                                     | Generated services publish and promote through the reusable workflows without per-repo edits |
| SRE                                                                 | Standard metric names, JSON logs with trace id, probes that never page on a downstream blip  |
| Security reviewer                                                   | Non-root, read-only image with no secrets and no build tools; signed multi-arch artifacts    |
| Template maintainer                                                 | Template-sync PRs that do not overwrite service values                                       |

## Scope (this repository)

In: slim image and probes (S13.1), Kafka transport package (S13.2), outbox, UUID v7 and
idempotency (S13.3), reference layout and workflows (S13.4), Prometheus and JSON logs (S13.5),
package versioning (S13.6), multi-arch publish for the template (S24.4), the template side of
`.templatesyncignore` (S7.13), removal of SQS, LocalStack and the AWS SDK from runtime code and
compose, local Kafka in compose and Tilt, documentation and model sync.

Out: persistence migration to a different engine (E32, E33 in the consuming services), service
code changes inside user-service and core-service (E14, E15), the reusable workflows and the
library chart themselves (E6, E7 in bootstrap-infrastructure), Kafka broker and ACL setup (E5,
E27), the Doctrine ORM spike (E21), GO Feature Flag wiring in each service (E14, E15), Mercure
removal in core-service (#355), the AWS k6 harness.

## Success measures

| Measure       | Target                                                                                                                              | Source       |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------- | ------------ |
| Image checks  | non-root numeric uid, read-only rootfs run, no `.env`, no composer or git, Trivy no critical                                        | S13.1        |
| Delivery      | duplicate delivery produces one effect; crash between write and publish loses no event                                              | S13.2, S13.3 |
| Contract      | a generated service passes `service-ci.yml` unmodified; a thick chart template fails the check                                      | S13.4        |
| Observability | every request log line is JSON with a trace id; `/metrics` exposes the standard histogram                                           | S13.5        |
| Reuse         | user-service and core-service suites pass on a package version bump; a breaking change without a major bump fails the release check | S13.6        |
| Architectures | amd64 and arm64 manifests under one digest, `ext-rdkafka` loaded on both                                                            | S24.4        |
| Gates         | no quality threshold lowered; locked configuration untouched                                                                        | AGENTS.md    |

## Constraints

- No production code change in the planning pull request that carries this bundle.
- Agents never edit locked configuration, `AGENTS.md`, `CLAUDE.md` or `.claude/**`; those edits
  are tasks for a maintainer under the approval label.
- Commits and pull request titles use `type(#205): subject`.
- Versions of new dependencies are at least 14 days old (NFR-28).
