#!/usr/bin/env bash
#
# Pushes packages/messenger-kafka to its own repository, with the history of the package only.
# Only package-release.yml runs it, after its checks (docs/kafka.md, "Releases").
#
# Usage: scripts/ci/split-package.sh messenger-kafka/v<version> <git url>
#
# DEPLOY_KEY is the private key for an SSH url. A tag that exists there with other content stays: the
# push is refused, because a published version never changes.
set -euo pipefail

tag="${1:?usage: split-package.sh <tag> <url>}"
url="${2:?usage: split-package.sh <tag> <url>}"
[[ "$tag" =~ ^messenger-kafka/(v[0-9]+\.[0-9]+\.[0-9]+)$ ]] || {
  echo "split-package: $tag is not messenger-kafka/v<version>" >&2
  exit 1
}
version="${BASH_REMATCH[1]}"
cd "${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"

if [[ "$url" == git@* ]]; then
  [[ -n "${DEPLOY_KEY:-}" ]] || {
    echo "split-package: the secret PACKAGE_SPLIT_DEPLOY_KEY of the environment package-release is missing" >&2
    exit 1
  }
  workdir="$(mktemp -d)"
  trap 'rm -rf "$workdir"' EXIT
  (umask 077 && printf '%s\n' "$DEPLOY_KEY" > "$workdir/key")
  # https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/githubs-ssh-key-fingerprints
  echo 'github.com ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl' \
    > "$workdir/known_hosts"
  export GIT_SSH_COMMAND="ssh -i $workdir/key -o IdentitiesOnly=yes -o UserKnownHostsFile=$workdir/known_hosts -o StrictHostKeyChecking=yes"
fi

commit="$(git subtree split --quiet --prefix=packages/messenger-kafka "refs/tags/$tag")"
git push --atomic "$url" "$commit:refs/heads/main" "$commit:refs/tags/$version"
echo "split-package: $version is $commit"
