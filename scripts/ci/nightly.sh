#!/usr/bin/env bash
# The two decisions of .github/workflows/nightly.yml.
#   nightly.sh changes            prints run=false if the last run was green on this very commit, else run=true
#   nightly.sh report NAME=RESULT ...  opens or updates one issue for a failed run, closes it after a green one
set -euo pipefail

title='The nightly run failed'
# Finds the issue again when somebody gives it another title.
marker='<!-- nightly-run -->'
repo="repos/${GITHUB_REPOSITORY:?}"

changes() {
  local last
  # A run by hand always runs.
  if [ "${GITHUB_EVENT_NAME:?}" = schedule ]; then
    last=$(gh api "$repo/actions/workflows/nightly.yml/runs?branch=${GITHUB_REF_NAME:?}&status=completed&per_page=1" \
      --jq '.workflow_runs[0] | "\(.conclusion) \(.head_sha)"')
    if [ "$last" = "success ${GITHUB_SHA:?}" ]; then
      echo 'run=false'
      return
    fi
  fi
  echo 'run=true'
}

report() {
  local issue result failed='' url="${GITHUB_SERVER_URL:?}/$GITHUB_REPOSITORY/actions/runs/${GITHUB_RUN_ID:?}"
  # Only an issue that this workflow opened itself.
  issue=$(gh api "$repo/issues?state=open&creator=github-actions%5Bbot%5D&per_page=100" \
    --jq "[.[] | select(.pull_request == null and ((.body // \"\") | contains(\"$marker\"))) | .number][0] // empty")

  for result in "$@"; do
    [ "${result#*=}" = success ] || failed+="- ${result%%=*}: ${result#*=}"$'\n'
  done

  if [ -n "$failed" ] && [ -n "$issue" ]; then
    gh api "$repo/issues/$issue/comments" -f body="$url"$'\n\n'"$failed" --silent
    echo "nightly: updated issue $issue"
  elif [ -n "$failed" ]; then
    gh api "$repo/issues" -f title="$title" -f body="$url"$'\n\n'"$failed"$'\n''The next green run closes this issue.'$'\n\n'"$marker" --silent
    echo 'nightly: opened an issue'
  elif [ -n "$issue" ]; then
    gh api "$repo/issues/$issue/comments" -f body="Green again: $url" --silent
    gh api -X PATCH "$repo/issues/$issue" -f state=closed --silent
    echo "nightly: closed issue $issue"
  else
    echo 'nightly: green'
  fi
}

case "${1:-}" in
  changes) changes ;;
  report)
    shift
    [ $# -gt 0 ] || { echo 'nightly: no results' >&2; exit 2; }
    report "$@"
    ;;
  *)
    echo 'usage: nightly.sh changes | report NAME=RESULT ...' >&2
    exit 2
    ;;
esac
