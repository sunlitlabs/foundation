#!/usr/bin/env bash
# Tags every dated "## vX.Y.Z - YYYY-MM-DD" CHANGELOG heading that origin has no tag for,
# at the commit on this branch's first-parent history that added the heading.
# An existing tag is never moved. Needs the full history (fetch-depth: 0).
set -euo pipefail

# Releases up to here are left as they are (v1.36.0 was never tagged).
after="${TAG_AFTER:-v1.40.0}"

headings() { sed -n 's/^## \(v[0-9]\+\.[0-9]\+\.[0-9]\+\) - [0-9]\{4\}-[0-9]\{2\}-[0-9]\{2\}.*/\1/p'; }

existing="$(git ls-remote --tags origin)"
failed=0

# Newest first, so a failure on an older one cannot hold back the latest release.
for version in $(headings < CHANGELOG.md | sort -rV); do
    [ "$(printf '%s\n%s\n' "$after" "$version" | sort -V | tail -1)" != "$after" ] || continue

    if grep -q "refs/tags/${version}\$" <<< "$existing"; then
        echo "$version: already tagged"
        continue
    fi

    commit=''
    for candidate in $(git log --first-parent --format=%H -- CHANGELOG.md); do
        git show "$candidate:CHANGELOG.md" 2>/dev/null | headings | grep -qxF "$version" || break
        commit="$candidate"
    done

    if [ -z "$commit" ]; then
        echo "$version: heading is not committed" >&2
        failed=1
    elif git push origin "$commit:refs/tags/$version"; then
        echo "$version: tagged $commit"
    else
        echo "$version: could not push the tag for $commit" >&2
        failed=1
    fi
done

exit "$failed"
