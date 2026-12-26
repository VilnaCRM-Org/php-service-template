#!/usr/bin/env bash
#
# Checks the production image the way the cluster runs it: a user without rights, a read-only root
# with only /tmp writable, and no capability (docs/deployment.md, "Image").
#
# Usage: scripts/ci/check-image.sh <image> [commit]    with a commit, /version.json must name it
#
# It starts the image without a database and without Kafka, so it proves the image and its server;
# `make start` and the test suites prove the application.
set -euo pipefail

image="${1:?usage: check-image.sh <image> [commit]}"
commit="${2:-}"
container="image-check-$$"
restricted=(--read-only --tmpfs /tmp:size=64m --cap-drop ALL --security-opt no-new-privileges)
settings=(-e SERVICE_NAME=check -e APP_SECRET=check -e DB_URL=postgresql://check@127.0.0.1:9/check -e DB_VERSION=16
  -e KAFKA_BOOTSTRAP_SERVERS=127.0.0.1:9 -e KAFKA_CLIENT_ID=check
  -e KAFKA_REQUIRE_ENCRYPTION=false -e MESSENGER_TRANSPORT_DSN=kafka://default)
trap 'docker rm --force "$container" > /dev/null 2>&1 || true' EXIT

fail() {
  echo "check-image: $*" >&2
  exit 1
}

history="$(docker history --no-trunc --format '{{.CreatedBy}}' "$image")"
# The newest line comes first.
user="$(sed -nE 's/^USER ([^ ]+).*/\1/p' <<< "$history" | head -n 1)"
[[ "$user" =~ ^[1-9][0-9]*:[1-9][0-9]*$ ]] || fail "the user must be a number other than 0, got '$user'"
echo "ok  runs as $user"

# The history is only text, so ask the image too.
user="$(docker run --rm --entrypoint sh "${restricted[@]}" "$image" -euc 'echo "$(id -u):$(id -g)"')"
[[ "$user" =~ ^[1-9][0-9]*:[1-9][0-9]*$ ]] || fail "the image starts as $user"

# The variables of the image hold no credential, not even a sample. This prints names, never values.
credential='secret|passw|passphrase|[._-]pass$|token|credential|(api|access|private)[._-]?key|[._-](url|dsn)'
# A registry shows the history too, also the variables that a later layer took away.
names="$(sed -nE 's/^(.*#\(nop\) *)?ENV / /p' <<< "$history" | grep -oE ' [A-Za-z0-9_.-]+=' | tr -d ' =' || true)"
[ -n "$names" ] || fail "the history of the image names no variables"
if grep -iE "$credential" <<< "$names"; then
  fail "a variable above, from the history of the image, looks like a credential"
fi
names="$(docker run --rm --entrypoint php "${restricted[@]}" "$image" -r '
  foreach (explode("\0", file_get_contents("/proc/self/environ")) as $variable) {
      echo explode("=", $variable)[0], "\n";
  }')"
grep -qx PATH <<< "$names" || fail "the variables of the image cannot be read"
if grep -iE "$credential" <<< "$names"; then
  fail "a variable above looks like a credential"
fi

docker run --rm --entrypoint sh "${restricted[@]}" "$image" -euc '
  for tool in composer git curl gcc make npm phpize xdebug; do
    if command -v "$tool" > /dev/null; then echo "$tool is in the image" >&2; exit 1; fi
  done
  found="$(find /srv/app \( -name ".env*" -o -name ".git" -o -name "composer.json" \
    -path "/srv/app/composer.json" -o -path "/srv/app/tests" -o -path "/srv/app/packages" \
    -o -path "/srv/app/config/secrets" -o -path "/srv/app/config/jwt" \) -print)"
  [ -z "$found" ] || { echo "not for an image: $found" >&2; exit 1; }
  found="$(find /srv/app -path /srv/app/vendor -prune -o \( -name "*.pem" -o -name "*.key" -o -name "*.p12" \
    -o -name "*.p8" -o -name "*.pfx" -o -name "*.jks" -o -name "id_rsa*" -o -name "id_ed25519*" -o -name ".npmrc" \
    -o -name ".netrc" -o -name "auth.json" \) -print)"
  [ -z "$found" ] || { echo "a key is in the image: $found" >&2; exit 1; }
  modules="$(php -m)"
  for module in apcu intl pcntl pdo_pgsql rdkafka redis "Zend OPcache"; do
    echo "$modules" | grep -qxF "$module" || { echo "PHP lacks $module" >&2; exit 1; }
  done
  if echo "$modules" | grep -qi xdebug; then echo "xdebug is in the image" >&2; exit 1; fi
  if touch /srv/app/x 2> /dev/null; then echo "/srv/app is writable" >&2; exit 1; fi
  [ -z "$(find /srv/app -perm -0002 ! -type l -print | head -n 1)" ] || { echo "world-writable files" >&2; exit 1; }
' || fail "the content of the image is wrong"
echo "ok  the content"

# Docker hides both files in every container, so read them from the layers of the image.
layers="$(mktemp -d)"
docker save "$image" | tar -x -C "$layers"
network="$(for file in resolv.conf hosts; do
  find "$layers" -type f -exec tar -xOf {} "etc/$file" \; 2> /dev/null
done)"
rm -rf "$layers"
[[ "$network" == $'127.0.0.1\tlocalhost\n::1\tlocalhost' ]] ||
  fail "/etc/resolv.conf or /etc/hosts comes from the build machine"
echo "ok  no network files of the build machine"

for config in Caddyfile.prod Caddyfile.worker; do
  docker run --rm "${restricted[@]}" "$image" \
    frankenphp validate --config "/etc/caddy/$config" --adapter caddyfile > /dev/null 2>&1 ||
    fail "$config is not valid"
done
echo "ok  both Caddyfiles"

docker run --detach --name "$container" "${restricted[@]}" "${settings[@]}" "$image" > /dev/null
request() {
  docker exec "$container" wget -q -O - "http://127.0.0.1:$1" 2>&1 || true
}
for _ in $(seq 30); do
  [[ "$(request 8080/ping)" = pong ]] && break
  sleep 1
done
[[ "$(request 8080/ping)" = pong ]] || { docker logs "$container" >&2; fail "/ping does not answer"; }
[[ "$(request 8080/healthz)" = pong ]] || fail "/healthz does not answer"
grep -q '^# TYPE frankenphp_' <<< "$(request 9090/metrics)" || fail "no metrics on 9090"
grep -q '404' <<< "$(request 8080/metrics)" || fail "the public port serves /metrics"
# No database: liveness is green and readiness is not.
grep -q '500\|503' <<< "$(request 8080/api/health)" || fail "/api/health is green without a database"
# A promotion to prod reads the commit here (docs/service-release.md of bootstrap-infrastructure).
version="$(request 8080/version.json)"
headers="$(docker exec "$container" wget -q -S -O /dev/null http://127.0.0.1:8080/version.json 2>&1 || true)"
[[ "$version" =~ ^\{\"commit\":\"([0-9a-f]{40}|unknown)\"\}$ ]] || fail "/version.json is wrong: $version"
[[ -z "$commit" ]] || [[ "${BASH_REMATCH[1]}" = "$commit" ]] || fail "/version.json does not name $commit"
grep -qi 'cache-control: no-store' <<< "$headers" || fail "a cache may store /version.json"
# The application logs the page that a visitor came from.
docker exec "$container" wget -q -O /dev/null --header 'Referer: https://a.example/?token=referer-check&mail=jane@example.com' \
  http://127.0.0.1:8080/api/missing > /dev/null 2>&1 || true
# What a person typed can be in any parameter.
docker exec "$container" wget -q -O /dev/null \
  'http://127.0.0.1:8080/api/graphql?query=%7Bjane@example.com%7D&variables=%7B%22mail%22:%22jane@example.com%22%7D&Email[]=jane@example.com' > /dev/null 2>&1 || true
grep -q '"title"' <<< "$(request 8080/api/docs)" || fail "/api/docs does not answer"
# A browser gets a page that needs the bundles of config/bundles.php.
page="$(docker exec "$container" wget -q -O - --header 'Accept: text/html' http://127.0.0.1:8080/api/docs 2>&1 || true)"
grep -qi '<!doctype html' <<< "$page" || fail "/api/docs does not answer a browser"
script="$(request 8080/bundles/apiplatform/swagger-ui/swagger-ui-bundle.js | head -c 2000 || true)"
grep -q 'swagger-ui' <<< "$script" || fail "the scripts of /api/docs are not in the image"
echo "ok  the server"

# Each line is JSON, and none tells that a path of the image is not writable.
logs="$(docker logs "$container" 2>&1)"
if grep -vE '^\{.*\}$' <<< "$logs"; then fail "a log line above is not JSON"; fi
if grep -E 'Failed to (save|open)|Read-only file system|Permission denied' <<< "$logs" | head -n 3; then
  fail "the application writes outside /tmp"
fi
if grep -E 'referer-check|jane(@|%40)example' <<< "$logs"; then fail "personal data is in the logs"; fi
grep -q '/api/graphql?REDACTED"' <<< "$logs" || fail "the access log does not hide the query"
if grep '"handled request"' <<< "$logs" | grep -v '"trace_id":"[0-9a-f]\{32\}"'; then
  fail "an access log line above has no trace_id"
fi
grep -q '"service":"check","env":"prod","trace_id":"[0-9a-f]\{32\}","span_id":"' <<< "$logs" ||
  fail "a log line of the application does not say where it is from"
echo "ok  the logs"

# A command that fails says so in the same way. The console would print the message as it is.
if text="$(docker exec "$container" php bin/console messenger:consume --quiet jane@example.com 2>&1)"; then
  fail "a transport that does not exist is consumed"
fi
if [[ -z "$text" ]] || grep -vE '^\{.*\}$' <<< "$text"; then fail "a failed command does not write JSON"; fi
if grep -q 'jane@example' <<< "$text"; then fail "a failed command writes personal data"; fi
echo "ok  the console"

docker stop --time 30 "$container" > /dev/null
code="$(docker wait "$container")"
[[ "$code" = 0 ]] || fail "SIGTERM ends the server with $code"
echo "ok  SIGTERM"
echo "check-image: passed"
