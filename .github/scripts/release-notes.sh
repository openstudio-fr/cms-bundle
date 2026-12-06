#!/usr/bin/env bash
# Writes on the standard output the notes of a release of the bundle: the body of the section
# "## [<tag>]" of CHANGELOG.md at the root, without its title, up to the next section or the links of the foot.
#
# Fails, with a message on the standard error, when the root composer.json is not the one of
# openstudio/cms-bundle, or when the section is missing or empty. The workflow bundle-release.yml
# calls it on a tag; with GitHub Actions blocked, the same call feeds a release made by hand:
#   bash .github/scripts/release-notes.sh 1.0.0-alpha.1 > notes.md
#   gh release create 1.0.0-alpha.1 --verify-tag --title 1.0.0-alpha.1 --notes-file notes.md --prerelease
#
# Usage: .github/scripts/release-notes.sh <tag>
# Environment: none. Run it from the root of the repository.
set -euo pipefail

if [ "$#" -ne 1 ] || [ -z "$1" ]; then
    echo "Usage: release-notes.sh <tag>" >&2
    exit 2
fi
tag="$1"

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

if ! grep -Eq '^[[:space:]]*"name"[[:space:]]*:[[:space:]]*"openstudio/cms-bundle"[[:space:]]*,?[[:space:]]*$' "$root/composer.json"; then
    echo "release-notes.sh: composer.json at the root is not the one of openstudio/cms-bundle." >&2
    exit 1
fi

if [ ! -f "$root/CHANGELOG.md" ]; then
    echo "release-notes.sh: CHANGELOG.md is missing at the root." >&2
    exit 1
fi

notes="$(awk -v heading="## [${tag}]" '
    found && (/^## / || /^\[[^]]+\]: /) { exit }
    found { lines[++count] = $0 }
    !found && index($0, heading) == 1 {
        rest = substr($0, length(heading) + 1)
        if (rest == "" || rest ~ /^[[:space:]]/) { found = 1 }
    }
    END {
        first = 1
        while (first <= count && lines[first] ~ /^[[:space:]]*$/) { first++ }
        last = count
        while (last >= first && lines[last] ~ /^[[:space:]]*$/) { last-- }
        for (i = first; i <= last; i++) { print lines[i] }
    }
' "$root/CHANGELOG.md")"

if ! grep -q '[^[:space:]]' <<< "$notes"; then
    echo "release-notes.sh: no section \"## [${tag}]\" with content in CHANGELOG.md." >&2
    exit 1
fi

printf '%s\n' "$notes"
