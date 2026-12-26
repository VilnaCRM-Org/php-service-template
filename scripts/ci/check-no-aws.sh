#!/usr/bin/env bash
#
# The platform has no AWS (bootstrap-infrastructure, ADR-47 and ADR-48). This check keeps queues,
# metrics and registries of it from coming back.
set -euo pipefail

cd "${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"

# `ecr` is a word of its own, so APP_SECRET is no finding. The lock file of pnpm has hashes with any letters.
pattern='sqs|localstack|aws/aws-sdk|\bAws\\|\bAWS_|amazonaws|cloudwatch|\becr\b|aws-actions'
# EMF as a word or as a part of a name, but not the letters in `itemFactory`.
pattern+='|\bemfs?(\b|_)|_emfs?(\b|_)|(?-i:\bemf(?=[A-Z0-9])|(?<![A-Z])EMF(?![a-z])|\bAWSEMF|Emfs?(?![a-z]))'
paths=()
for path in .github/workflows Dockerfile bin composer.json config deploy docker-compose*.yml .env .env.test features \
  infrastructure Makefile packages scripts src templates tests workspace.dsl README.md docs; do
  [[ ! -e "$path" ]] || paths+=("$path")
done

if git grep --untracked --line-number --ignore-case --perl-regexp "$pattern" -- "${paths[@]}" \
  ':!tests/CLI/bats/deploy_checks.bats' ':!scripts/ci/check-no-aws.sh' \
  ':!tests/Load/pnpm-lock.yaml'; then
  echo "check-no-aws: the lines above bring AWS back" >&2
  exit 1
fi
# Other packages only mention the SDK in the lock file; an installed one has this name.
if grep -nE '"name": "(aws/|async-aws/|symfony/amazon-)' composer.lock; then
  echo "check-no-aws: the packages above are for AWS" >&2
  exit 1
fi
echo "check-no-aws: passed"
