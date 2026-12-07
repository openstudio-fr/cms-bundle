#!/usr/bin/env bash
#
# Mirrors the Thelia module (thelia-module/) of this repository over a checkout of TheliaCMS.
#
#   tools/release/mirror-module.sh <checkout of TheliaCMS> [<ref>]
#
# This repository (openstudio-fr/cms-bundle) is the source of the Thelia adapter; the repository of TheliaCMS is its mirror,
# the module standing at its root. The script makes the checkout hold what the module holds at <ref> (default: HEAD of this
# repository):
#
#   - every file tracked under thelia-module/ at <ref> is written at the root of the checkout, execution bit kept;
#   - every file the checkout tracks that is neither in the module nor kept by TheliaCMS is removed. TheliaCMS keeps its
#     LICENSE* files, REVIEW.md, and the folders .github/ and .claude/ (a file of the module at the same path, such as
#     .github/workflows/ci.yml, replaces the one of TheliaCMS).
#
# It commits nothing and pushes nothing: it ends by showing `git status --short` and `git diff --stat` of the checkout,
# for the one who reads the result and commits it.
#
# It refuses: a checkout that is not the top of a git repository, one with uncommitted changes (untracked files included),
# one that is this repository or sits inside it, and a <ref> this repository does not know.

set -euo pipefail

if [[ $# -lt 1 || $# -gt 2 ]]; then
    sed -n '3,/^$/p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//' >&2
    exit 64
fi

refuse() {
    printf 'mirror-module: %s\n' "$1" >&2
    exit 2
}

source_repository=$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)
checkout_argument=$1
reference=${2:-HEAD}

[[ -d "$checkout_argument" ]] || refuse "$checkout_argument is not a directory"
checkout=$(cd "$checkout_argument" && pwd -P)
checkout_top=$(git -C "$checkout" rev-parse --show-toplevel 2>/dev/null) || refuse "$checkout is not a git repository"
checkout_top=$(cd "$checkout_top" && pwd -P)
[[ "$checkout_top" == "$checkout" ]] || refuse "$checkout is inside a repository, not the top of one"

source_repository=$(cd "$source_repository" && pwd -P)
case "$checkout/" in
    "$source_repository"/*) refuse "the checkout is this repository, or inside it: the mirror goes over a checkout of TheliaCMS" ;;
esac

commit=$(git -C "$source_repository" rev-parse --verify --quiet "${reference}^{commit}") || refuse "unknown ref: $reference"

[[ -z "$(git -C "$checkout" status --porcelain)" ]] || refuse "the checkout has uncommitted changes: commit or discard them first"

declare -A in_module=()
copied=0

while IFS= read -r -d '' entry; do
    meta=${entry%%$'\t'*}
    path=${entry#*$'\t'}
    read -r mode type object <<<"$meta"
    relative=${path#thelia-module/}
    target="$checkout/$relative"

    [[ "$type" == blob ]] || continue

    mkdir -p "$(dirname "$target")"
    rm -f "$target"

    if [[ "$mode" == 120000 ]]; then
        ln -s "$(git -C "$source_repository" cat-file blob "$object")" "$target"
    else
        git -C "$source_repository" cat-file blob "$object" >"$target"
        if [[ "$mode" == 100755 ]]; then
            chmod 755 "$target"
        else
            chmod 644 "$target"
        fi
    fi

    in_module["$relative"]=1
    copied=$((copied + 1))
done < <(git -C "$source_repository" ls-tree -r -z --full-tree "$commit" -- thelia-module/)

[[ $copied -gt 0 ]] || refuse "no file under thelia-module/ at $reference"

kept_by_theliacms() {
    case "$1" in
        LICENSE* | REVIEW.md | .github/* | .claude/*) return 0 ;;
    esac

    return 1
}

removed=0

while IFS= read -r -d '' tracked; do
    if [[ -n "${in_module[$tracked]:-}" ]] || kept_by_theliacms "$tracked"; then
        continue
    fi

    rm -f "$checkout/$tracked"
    rmdir -p --ignore-fail-on-non-empty "$(dirname "$checkout/$tracked")" 2>/dev/null || true
    removed=$((removed + 1))
done < <(git -C "$checkout" ls-files -z)

printf 'mirror-module: %d files of the module at %s written, %d files of the checkout removed\n' "$copied" "$(git -C "$source_repository" rev-parse --short "$commit")" "$removed"
printf '\n== git status --short\n'
git -C "$checkout" status --short
printf '\n== git diff --stat\n'
git -C "$checkout" diff --stat
