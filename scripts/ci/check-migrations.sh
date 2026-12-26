#!/usr/bin/env bash
#
# The migration Job runs while the pods of the previous release still serve requests, so a migration
# may only add (docs/deployment.md, "Migrations"). A statement that takes something away belongs to a
# later release, in a migration that says so in a comment:
#
#   // Contract phase: <the release that stopped using it>
#
# Usage: scripts/ci/check-migrations.sh [base commit]
#
# With a base commit, a change that adds such a migration must leave src/ alone: the code that needed
# the old column has to be gone from the release before.
set -euo pipefail

root_dir="${PROJECT_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"
cd "$root_dir"
base="${1:-}"
marker='Contract phase:'
removes='DROP +(TABLE|SCHEMA|TYPE|VIEW)|ALTER +TABLE.*[ ,]DROP +|TRUNCATE|RENAME +(TO|COLUMN|CONSTRAINT)'
removes+='|ALTER +(COLUMN +)?[^ ]+ +(SET +DATA +)?TYPE|SET +NOT +NULL|ADD +(COLUMN +)?[^,;]*NOT +NULL'
removes+='|->(drop(Table|Column)|rename(Table|Column)|(change|modify)Column)'
failed=0

# The whole class without the bodies of these three methods, because up() may call any other one. One
# line for each statement, without comments.
statements() {
  awk '/function +[A-Za-z0-9_]+ *\(/ { off = /function +(down|getDescription|isTransactional) *\(/ } !off' "$1" |
    sed -E 's#^[[:space:]]*(//|\*|--).*$##' | tr '\n' ' ' | tr ';' '\n' | tr -s ' '
}

contracts=()
while IFS= read -r file; do
  # Take out what is safe first: a new table, a new column with a default, and a rule that goes.
  found="$(statements "$file" | sed -E 's/CREATE +TABLE.*//I; s/ADD +[^,;]*DEFAULT[^,;]*//Ig
    s/DROP +(DEFAULT|NOT +NULL|IDENTITY|EXPRESSION)//Ig' | grep -iE -e "$removes" || true)"
  [[ -n "$found" ]] || continue
  if grep -qF "$marker" "$file"; then
    contracts+=("$file")
    continue
  fi
  echo "check-migrations: $file takes something away from the running release:" >&2
  printf '%s\n' "$found" >&2
  failed=1
done < <(find migrations -name '*.php' | sort)

if [[ -n "$base" ]] && ! git diff --quiet "$base" -- src; then
  for file in "${contracts[@]:-}"; do
    [[ -n "$file" ]] || continue
    if ! git cat-file -e "$base:$file" 2> /dev/null; then
      echo "check-migrations: $file is a contract migration, and the same change edits src/." >&2
      failed=1
    fi
  done
fi

[[ "$failed" = 0 ]] || exit 1
echo "check-migrations: passed"
