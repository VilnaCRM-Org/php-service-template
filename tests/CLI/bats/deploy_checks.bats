#!/usr/bin/env bats

# Each check of the deploy files passes on the repository and fails on the mistake it is for. They run
# on a copy, so a broken test leaves the repository alone.

load 'bats-support/load'
load 'bats-assert/load'

setup() {
  repository="$(git rev-parse --show-toplevel)"
  PROJECT_ROOT="$(mktemp -d)"
  export PROJECT_ROOT
  (cd "$repository" && git ls-files --cached --others --exclude-standard -z |
    xargs -0 sh -c 'for file; do [ ! -e "$file" ] || printf "%s\0" "$file"; done' sh |
    tar --null --files-from=- --create --file=-) | tar --extract --file=- --directory="$PROJECT_ROOT"
  git -C "$PROJECT_ROOT" init --quiet --initial-branch=main
  git -C "$PROJECT_ROOT" config user.email bats@example.com
  git -C "$PROJECT_ROOT" config user.name bats
  git -C "$PROJECT_ROOT" config commit.gpgsign false
  git -C "$PROJECT_ROOT" config core.hooksPath /dev/null
  git -C "$PROJECT_ROOT" add --all
  git -C "$PROJECT_ROOT" commit --quiet --message base
  checks="$repository/scripts/ci"
  # Stands in for PHP: the API is the file that the test prepares.
  api="$PROJECT_ROOT/packages/messenger-kafka/public-api.txt"
  printf '#!/bin/sh\ncat "%s"\n' "$PROJECT_ROOT/source-api.txt" > "$PROJECT_ROOT/php"
  chmod +x "$PROJECT_ROOT/php"
  cp "$api" "$PROJECT_ROOT/source-api.txt"
}

teardown() {
  rm -rf "$PROJECT_ROOT"
}

migration() {
  printf "<?php\nfinal class V {\npublic function up(Schema \$s): void\n{\n%s\n}\npublic function down(Schema \$s): void\n{\n\$this->addSql(\"DROP TABLE a\");\n}\n}\n" \
    "$1" > "$PROJECT_ROOT/migrations/VersionTest.php"
}

@test "the repository passes every deploy check" {
  for check in check-chart-thin check-release check-migrations check-kafka-config check-verify check-no-aws; do
    run "$checks/$check.sh"
    assert_success
  done
}

@test "a chart that renders its own Rollout is not thin" {
  echo 'kind: Rollout' > "$PROJECT_ROOT/deploy/chart/templates/rollout.yaml"
  run "$checks/check-chart-thin.sh"
  assert_failure
  assert_output --partial 'rollout.yaml is not a template of a thin chart'
}

@test "a permitted template may not render another kind" {
  printf -- '---\nkind: Ingress\n' >> "$PROJECT_ROOT/deploy/chart/templates/workers.yaml"
  run "$checks/check-chart-thin.sh"
  assert_failure
  assert_output --partial 'renders a Ingress'
}

@test "a chart without the library is not thin" {
  sed -i 's/vilna-service.all/own.all/' "$PROJECT_ROOT/deploy/chart/templates/_helpers.tpl"
  run "$checks/check-chart-thin.sh"
  assert_failure
}

@test "a migration that only adds passes, whatever its down() does" {
  migration "\$this->addSql(\"ALTER TABLE a ADD b INT DEFAULT 0 NOT NULL\");
\$this->addSql(\"ALTER TABLE a ALTER b DROP NOT NULL\");
\$this->addSql(\"CREATE TABLE c (d INT NOT NULL)\");"
  run "$checks/check-migrations.sh"
  assert_success
}

@test "a migration that takes something away fails" {
  for sql in 'DROP TABLE a' 'ALTER TABLE a DROP COLUMN b' 'ALTER TABLE a RENAME COLUMN b TO c' \
    'ALTER TABLE a ALTER b TYPE BIGINT' 'ALTER TABLE a ALTER b SET NOT NULL' \
    'ALTER TABLE a ADD b INT NOT NULL' 'ALTER TABLE a DROP b' 'alter table a rename to b' \
    'ALTER TABLE a ADD b INT DEFAULT 0 NOT NULL, ADD c INT NOT NULL'; do
    migration "\$this->addSql('$sql');"
    run "$checks/check-migrations.sh"
    assert_failure
    assert_output --partial 'takes something away'
  done
}

@test "a helper of up() counts, wherever it stands" {
  helper="private function helper(): void\n{\n\$this->addSql(\"DROP TABLE a\");\n}\n"
  for place in 's/public function up/HELPER&/' "s/^}\$/&/; \$s/^}\$/HELPER}/"; do
    migration "\$this->helper();"
    sed -i "${place//HELPER/$(printf '%s' "$helper" | sed 's/[&/]/\\&/g')}" "$PROJECT_ROOT/migrations/VersionTest.php"
    grep -q 'function helper' "$PROJECT_ROOT/migrations/VersionTest.php"
    run "$checks/check-migrations.sh"
    assert_failure
    assert_output --partial 'takes something away'
  done
}

@test "a contract migration passes alone and fails together with a change of the code" {
  migration "// Contract phase: 1.2.0
\$this->addSql(\"ALTER TABLE a DROP COLUMN b\");"
  run "$checks/check-migrations.sh" HEAD
  assert_success

  echo '// changed' >> "$PROJECT_ROOT/src/Shared/Kernel.php"
  run "$checks/check-migrations.sh" HEAD
  assert_failure
  assert_output --partial 'the same change edits src/'
}

@test "a transport that creates its topics fails" {
  sed -i 's/          topic_prefix: .*/&\n          auto_setup: true/' "$PROJECT_ROOT/config/packages/messenger.yaml"
  run "$checks/check-kafka-config.sh"
  assert_failure
  assert_output --partial 'auto_setup is on'
}

@test "auto_setup in capitals fails" {
  sed -i 's/          topic_prefix: .*/&\n          auto_setup: True/' "$PROJECT_ROOT/config/packages/messenger.yaml"
  run "$checks/check-kafka-config.sh"
  assert_failure
  assert_output --partial 'auto_setup is on'
}

@test "auto_setup in a DSN fails" {
  echo 'MESSENGER_TRANSPORT_DSN=kafka://default?auto_setup=true' >> "$PROJECT_ROOT/.env"
  run "$checks/check-kafka-config.sh"
  assert_failure
}

@test "auto_setup fails without the other files too" {
  sed -i 's/          topic_prefix: .*/&\n          auto_setup: true/' "$PROJECT_ROOT/config/packages/messenger.yaml"
  rm "$PROJECT_ROOT/.env.test"
  run "$checks/check-kafka-config.sh"
  assert_failure
}

@test "an own topic that is not declared fails" {
  sed -i -E 's/( topic: [a-z0-9-]+)\.events\.v1$/\1.other.v1/' "$PROJECT_ROOT/config/packages/messenger.yaml"
  run "$checks/check-kafka-config.sh"
  assert_failure
  assert_output --partial '.other.v1'
}

@test "a topic without its dead letters fails" {
  sed -i '/events.v1.dlq/,$d' "$PROJECT_ROOT/deploy/kafka/topics.yaml"
  run "$checks/check-kafka-config.sh"
  assert_failure
  assert_output --partial '.events.v1.dlq must exist'
}

@test "a service without the verify declaration fails" {
  rm "$PROJECT_ROOT/deploy/verify.yaml"
  run "$checks/check-verify.sh"
  assert_failure
  assert_output --partial 'deploy/verify.yaml is missing'
}

@test "a declared target that does not exist fails" {
  sed -i 's/target: quality/target: nothing/' "$PROJECT_ROOT/deploy/verify.yaml"
  run "$checks/check-verify.sh"
  assert_failure
  assert_output --partial "'nothing' is not in the Makefile"
}

@test "a publish that does not wait for the declared target fails" {
  sed -i '/^    needs: quality$/d' "$PROJECT_ROOT/.github/workflows/publish.yml"
  run "$checks/check-verify.sh"
  assert_failure
  assert_output --partial 'does not need the job quality'
}

@test "a suite without a target that only reads fails" {
  sed -i 's/ test-deployed-load-prod-safe:/:/' "$PROJECT_ROOT/Makefile"
  run "$checks/check-verify.sh"
  assert_failure
  assert_output --partial "'test-deployed-load-prod-safe' is not in the Makefile"
}

@test "a declaration without suites fails" {
  sed -i '/^  - test-deployed/d' "$PROJECT_ROOT/deploy/verify.yaml"
  run "$checks/check-verify.sh"
  assert_failure
  assert_output --partial 'suites names no make target'
}

@test "the caller of deployed-verify.yml must run the declared suites" {
  caller="$PROJECT_ROOT/.github/workflows/deployed-verify.yml"
  printf '    with:\n      suites: >-\n        ["test-deployed-openapi",\n        "test-deployed-load"]\n      profile: "test"\n' > "$caller"
  run "$checks/check-verify.sh"
  assert_success
  sed -i 's/"test-deployed-openapi",//' "$caller"
  run "$checks/check-verify.sh"
  assert_failure
  assert_output --partial 'does not run the declared suites'
}

@test "a suite for a deployed release refuses anything but an address" {
  for address in '' 'https://a.example;id' 'https://a.example/path'; do
    SITE_URL="$address" run make -C "$repository" test-deployed-openapi
    assert_failure
    assert_output --partial 'SITE_URL must be the address'
    SITE_URL="${address:-x}" run "$repository/tests/Load/execute-load-test.sh" health
    assert_failure
    assert_output --partial 'SITE_URL is not an address'
  done
}

@test "release.yaml is the placeholder of the service or a release" {
  file="$PROJECT_ROOT/deploy/chart/release.yaml"
  printf '%s\n' '# Written only by release-pr.yml of bootstrap-infrastructure. Do not edit.' \
    'schemaVersion: 1' "service: $(sed -n 's/^name: //p' "$PROJECT_ROOT/deploy/chart/Chart.yaml")" > "$file"
  run "$checks/check-release.sh"
  assert_success

  digest="sha256:$(printf 'a%.0s' {1..64})"
  printf '%s\n' "source-sha: \"$(printf 'b%.0s' {1..40})\"" image: "  digest: $digest" chart: '  version: "1.2.3"' \
    "  digest: $digest" >> "$file"
  run "$checks/check-release.sh"
  assert_success

  echo '# a comment' >> "$file"
  run "$checks/check-release.sh"
  assert_failure
  assert_output --partial 'neither the placeholder'

  printf 'schemaVersion: 1\nservice: another\n' > "$file"
  run "$checks/check-release.sh"
  assert_failure
}

@test "the prod-safe suite sends only GET" {
  command -v python3 > /dev/null || fail 'this test needs python3 on this machine'

  python3 -u - > "$PROJECT_ROOT/requests" 3>&- << 'PYTHON' &
from http.server import BaseHTTPRequestHandler, HTTPServer


class Handler(BaseHTTPRequestHandler):
    def answer(self):
        print(self.command)
        self.send_response(204)
        self.end_headers()

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = do_OPTIONS = do_TRACE = do_QUERY = answer


server = HTTPServer(("127.0.0.1", 0), Handler)
print("port", server.server_port)
server.serve_forever()
PYTHON
  server=$!
  for _ in $(seq 50); do [ -s "$PROJECT_ROOT/requests" ] || sleep 0.1; done
  SITE_URL="http://127.0.0.1:$(sed -n 's/^port //p' "$PROJECT_ROOT/requests")" \
    run make -C "$repository" test-deployed-openapi-prod-safe
  kill "$server"
  assert_success
  run sh -c "sed 1d '$PROJECT_ROOT/requests' | sort -u"
  assert_output GET
}

@test "code for AWS fails" {
  for line in 'use Aws\Sqs\SqsClient;' 'AWS_REGION' 'localstack' 'amazonaws.com' 'ecr' 'EMF' \
    'final class SystemEmfTimestampProvider {}' 'class EMFLogger {}' 'write_emf_line' \
    '$emfPayload' 'AWSEMFLogger' 'emfs'; do
    printf '<?php\n// %s\n' "$line" > "$PROJECT_ROOT/src/Shared/Aws.php"
    run "$checks/check-no-aws.sh"
    assert_failure
  done
}

@test "a word that only contains the letters of an AWS name passes" {
  printf '<?php\n// APP_SECRET, laws, decrypt, OrderItemFactory, filesystemFactory, itemFields, SystemFailure\n' > "$PROJECT_ROOT/src/Shared/Words.php"
  run "$checks/check-no-aws.sh"
  assert_success
}

@test "the package passes as its first release and refuses the tag of another version" {
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh" messenger-kafka/v0.1.0
  assert_success
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh" messenger-kafka/v0.2.0
  assert_failure
  assert_output --partial 'is not messenger-kafka/v0.1.0'
}

@test "an API that changed without its file fails" {
  echo 'class New' >> "$PROJECT_ROOT/source-api.txt"
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_failure
  assert_output --partial 'public-api.txt is old'
}

# release <version>: the next version, after 0.1.0 was tagged.
release() {
  [ -n "$(git -C "$PROJECT_ROOT" tag)" ] || git -C "$PROJECT_ROOT" tag messenger-kafka/v0.1.0
  sed -i -E "s/^## [0-9.]+$/## $1/" "$PROJECT_ROOT/packages/messenger-kafka/CHANGELOG.md"
  sed -i -E "s/(\"vilnacrm\/messenger-kafka\": \")[0-9][0-9.]*\"/\1$1\"/" "$PROJECT_ROOT/composer.json"
  cp "$PROJECT_ROOT/source-api.txt" "$api"
}

@test "a breaking change needs a breaking version" {
  sed -i '/OutboxWriter method store/d' "$PROJECT_ROOT/source-api.txt"
  release 0.1.1
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_failure
  assert_output --partial 'OutboxWriter method store'
  release 0.2.0
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_success
}

@test "a new method of an interface is a breaking change, a new class is not" {
  echo 'class VilnaCRM\MessengerKafka\New' >> "$PROJECT_ROOT/source-api.txt"
  release 0.1.1
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_success
  echo 'interface VilnaCRM\MessengerKafka\Event\InboundEventHandlerInterface method more(): void' >> "$PROJECT_ROOT/source-api.txt"
  release 0.1.1
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_failure
}

@test "after 1.0.0 a minor version may not break" {
  release 1.0.0
  git -C "$PROJECT_ROOT" add --all
  git -C "$PROJECT_ROOT" commit --quiet --message 1.0.0
  git -C "$PROJECT_ROOT" tag messenger-kafka/v1.0.0
  sed -i '/OutboxWriter method store/d' "$PROJECT_ROOT/source-api.txt"
  release 1.1.0
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_failure
  release 2.0.0
  PHP="$PROJECT_ROOT/php" run "$checks/check-package.sh"
  assert_success
}

@test "the split has the package only, and a published version never changes" {
  git init --quiet --bare "$PROJECT_ROOT/split.git"
  git -C "$PROJECT_ROOT" tag messenger-kafka/v0.1.0
  run "$checks/split-package.sh" messenger-kafka/v0.1.0 "$PROJECT_ROOT/split.git"
  assert_success
  run git -C "$PROJECT_ROOT/split.git" ls-tree --name-only v0.1.0
  assert_line composer.json
  refute_line Makefile

  echo changed >> "$PROJECT_ROOT/packages/messenger-kafka/README.md"
  git -C "$PROJECT_ROOT" commit --quiet --all --message changed
  git -C "$PROJECT_ROOT" tag --force messenger-kafka/v0.1.0
  run "$checks/split-package.sh" messenger-kafka/v0.1.0 "$PROJECT_ROOT/split.git"
  assert_failure
}

@test "the split names the missing deploy key" {
  DEPLOY_KEY='' run "$checks/split-package.sh" messenger-kafka/v0.1.0 git@github.com:example/example.git
  assert_failure
  assert_output --partial 'PACKAGE_SPLIT_DEPLOY_KEY'
}
