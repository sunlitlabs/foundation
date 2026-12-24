#!/usr/bin/env bash
# Runs tag-releases.sh against a throwaway repo and remote.
set -euo pipefail

script="$(cd "$(dirname "$0")" && pwd)/tag-releases.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@example.com GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@example.com

git init -q --bare "$tmp/origin.git"
git init -q -b main "$tmp/work"
cd "$tmp/work"
git remote add origin "$tmp/origin.git"

release() {
    printf '## %s - 2026-01-01\n\n%s\n' "$1" "$(cat CHANGELOG.md 2>/dev/null || true)" > CHANGELOG.md
    git add CHANGELOG.md
    git commit -qm "$1"
    git rev-parse HEAD
}
tag_of() { git ls-remote origin "refs/tags/$1" | cut -f1; }
check() { [ "$2" = "$3" ] || { echo "FAIL $1: expected '$3', got '$2'" >&2; exit 1; }; }

old="$(release v1.39.0)"
kept="$(release v1.41.0)"
missed="$(release v1.42.0)"
newest="$(release v1.43.0)"
# A later edit to the changelog is not the release commit.
echo note >> CHANGELOG.md && git commit -qam edit
git push -q origin main
# Already tagged somewhere else: must stay there.
git push -q origin "$old:refs/tags/v1.41.0"

bash "$script" > /dev/null 2>&1
check 'existing tag is not moved' "$(tag_of v1.41.0)" "$old"
check 'missing tag' "$(tag_of v1.42.0)" "$missed"
check 'newest tag' "$(tag_of v1.43.0)" "$newest"
check 'before the cut-off' "$(tag_of v1.39.0)" ''

bash "$script" > /dev/null 2>&1
check 'second run keeps the tag' "$(tag_of v1.43.0)" "$newest"

echo 'tag-releases: ok'
