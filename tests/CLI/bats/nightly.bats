#!/usr/bin/env bats

load 'bats-support/load'
load 'bats-assert/load'

# Runs the jq filter of the script on the prepared answer, and notes every other call.
setup() {
  command -v jq > /dev/null || fail 'this test needs jq on this machine'
  export GITHUB_REPOSITORY=acme/app GITHUB_REF_NAME=main GITHUB_SHA=abc GITHUB_RUN_ID=7
  export GITHUB_SERVER_URL=https://github.com GITHUB_EVENT_NAME=schedule
  export ANSWER="$BATS_TEST_TMPDIR/answer" CALLS="$BATS_TEST_TMPDIR/calls" PATH="$BATS_TEST_TMPDIR:$PATH"
  touch "$CALLS"
  cat > "$BATS_TEST_TMPDIR/gh" <<'GH'
#!/usr/bin/env bash
if [ "${3:-}" = --jq ]; then jq -r "$4" "$ANSWER"; else echo "$*" >> "$CALLS"; fi
GH
  chmod +x "$BATS_TEST_TMPDIR/gh"
}

@test "the nightly run skips a commit that was green in the last run" {
  echo '{"workflow_runs": [{"conclusion": "success", "head_sha": "abc"}]}' > "$ANSWER"
  run scripts/ci/nightly.sh changes
  assert_success
  assert_output 'run=false'

  GITHUB_EVENT_NAME=workflow_dispatch run scripts/ci/nightly.sh changes
  assert_output 'run=true'
}

@test "the nightly run repeats a failed commit and tests a new one" {
  echo '{"workflow_runs": [{"conclusion": "failure", "head_sha": "abc"}]}' > "$ANSWER"
  run scripts/ci/nightly.sh changes
  assert_output 'run=true'

  echo '{"workflow_runs": [{"conclusion": "success", "head_sha": "old"}]}' > "$ANSWER"
  run scripts/ci/nightly.sh changes
  assert_output 'run=true'

  echo '{"workflow_runs": []}' > "$ANSWER"
  run scripts/ci/nightly.sh changes
  assert_output 'run=true'
}

@test "a failed nightly run opens one issue and updates the open one" {
  echo '[{"number": 3, "title": "The nightly run failed", "body": null}]' > "$ANSWER"
  run scripts/ci/nightly.sh report Bats=failure Infection=success
  assert_success
  assert_output 'nightly: opened an issue'
  run cat "$CALLS"
  assert_output --partial 'api repos/acme/app/issues -f title=The nightly run failed'
  assert_output --partial 'https://github.com/acme/app/actions/runs/7'
  assert_output --partial '- Bats: failure'
  assert_output --partial '<!-- nightly-run -->'
  refute_output --partial 'Infection'

  echo '[{"number": 5, "title": "Renamed by somebody", "body": "text\n<!-- nightly-run -->"}]' > "$ANSWER"
  run scripts/ci/nightly.sh report Bats=success Infection=skipped
  assert_output 'nightly: updated issue 5'
}

@test "a green nightly run closes the issue" {
  echo '[{"number": 5, "title": "Renamed by somebody", "body": "text\n<!-- nightly-run -->"}]' > "$ANSWER"
  run scripts/ci/nightly.sh report Bats=success Infection=success
  assert_success
  assert_output 'nightly: closed issue 5'
  run cat "$CALLS"
  assert_output --partial 'api -X PATCH repos/acme/app/issues/5 -f state=closed'

  echo '[]' > "$ANSWER"
  run scripts/ci/nightly.sh report Bats=success Infection=success
  assert_output 'nightly: green'
}
