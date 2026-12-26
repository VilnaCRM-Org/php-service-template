#!/usr/bin/env bats

load 'bats-support/load'
load 'bats-assert/load'

@test "make rector execute" {
  run make rector-ci
  assert_success
  assert_output --partial 'Rector is done'
}

@test "make rector-ci refuses a file that Rector would change" {
  file=tests/Unit/RectorProbe.php
  printf '<?php\n\ndeclare(strict_types=1);\n\nnamespace App\\Tests\\Unit;\n\nfinal class RectorProbe\n{\n    public function run()\n    {\n    }\n}\n' > "$file"
  run make rector-ci
  rm -f "$file"
  assert_failure
  assert_output --partial 'RectorProbe.php'
  assert_output --partial 'would have been changed (dry-run) by Rector'
}

@test "make rector-apply leaves the code as it is" {
  before="$(git diff | sha256sum)"
  run make rector-apply
  assert_success
  assert_output --partial 'Rector is done'
  assert_equal "$(git diff | sha256sum)" "$before"
}
