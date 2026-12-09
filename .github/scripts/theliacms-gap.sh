#!/usr/bin/env bash
# Reports how far this repository is behind TheliaCMS, and tries the merge without keeping it.
#
# Fails when a release of TheliaCMS older than MAX_AGE_DAYS is not merged here: each release of TheliaCMS is merged
# within the week (docs/plans/standalone-bundle.md, "While the work lasts"). The real merge is done by hand, with the
# test suites, never by this script.
#
# The branches watched are THELIACMS_BRANCHES: `main` until the cutover of step 9, then the maintenance branch `2.x`
# alone (after the cutover, `main` of TheliaCMS is the mirror of this repository, and a fix of 2.x released over there
# is merged here by hand like any release before it). A release counts when its tag is in the history of a watched
# branch; a watched branch TheliaCMS does not have is reported as absent.
#
# Usage: .github/scripts/theliacms-gap.sh [<ref of this repository, HEAD by default>]
# Environment: THELIACMS_URL, THELIACMS_BRANCHES ("main 2.x"), MAX_AGE_DAYS (7), GITHUB_STEP_SUMMARY (stdout when unset).
set -euo pipefail

ref="${1:-HEAD}"
url="${THELIACMS_URL:-https://github.com/thelia-modules/TheliaCMS.git}"
branches="${THELIACMS_BRANCHES:-main 2.x}"
max_age_days="${MAX_AGE_DAYS:-7}"
summary="${GITHUB_STEP_SUMMARY:-/dev/stdout}"

refspecs=("+refs/tags/*:refs/theliacms/tags/*")
watched=()
absent=()
for branch in $branches; do
    if [ -n "$(git ls-remote --heads "$url" "refs/heads/$branch")" ]; then
        refspecs+=("+refs/heads/$branch:refs/theliacms/$branch")
        watched+=("$branch")
    else
        absent+=("$branch")
    fi
done

git fetch --quiet --no-tags "$url" "${refspecs[@]}"

now=$(date +%s)

unmerged=()
late=()
while read -r tag created; do
    released=false
    for branch in "${watched[@]}"; do
        if git merge-base --is-ancestor "$tag" "refs/theliacms/$branch"; then
            released=true
            break
        fi
    done
    [ "$released" = true ] || continue
    git merge-base --is-ancestor "$tag" "$ref" && continue
    age_days=$(( (now - created) / 86400 ))
    name=${tag#refs/theliacms/tags/}
    unmerged+=("$name ($age_days d)")
    if (( age_days >= max_age_days )); then
        late+=("$name")
    fi
done < <(git for-each-ref --sort=creatordate --format='%(refname) %(creatordate:unix)' refs/theliacms/tags)

rows=()
conflicts=()
for branch in "${watched[@]}"; do
    upstream="refs/theliacms/$branch"
    behind=$(git rev-list --count "$ref..$upstream")
    ahead=$(git rev-list --count "$upstream..$ref")
    merge_state="nothing to merge"
    if (( behind > 0 )); then
        worktree=$(mktemp -d)
        git worktree add --quiet --detach "$worktree" "$ref"
        if git -C "$worktree" -c user.name=gap -c user.email=gap@localhost merge --quiet --no-commit --no-ff "$upstream" > /dev/null 2>&1; then
            merge_state="clean"
        else
            merge_state="conflicts"
            for file in $(git -C "$worktree" diff --name-only --diff-filter=U); do
                conflicts+=("\`$branch\`: \`$file\`")
            done
        fi
        git -C "$worktree" merge --abort > /dev/null 2>&1 || true
        git worktree remove --force "$worktree"
    fi
    rows+=("| \`$branch\` | $behind | $ahead | $merge_state |")
done

{
    echo "## Gap with TheliaCMS"
    echo
    echo "| Branch of TheliaCMS | Its commits not merged | Commits here not in it | Trial merge |"
    echo "|---|---|---|---|"
    for row in "${rows[@]}"; do
        echo "$row"
    done
    for branch in "${absent[@]}"; do
        echo "| \`$branch\` | absent | | |"
    done
    echo
    echo "Releases not merged: ${unmerged[*]:-none}"
    if (( ${#conflicts[@]} > 0 )); then
        echo
        echo "Files in conflict:"
        echo
        printf -- '- %s\n' "${conflicts[@]}"
    fi
} >> "$summary"

if (( ${#late[@]} > 0 )); then
    echo "::error::Releases of TheliaCMS not merged after ${max_age_days} days: ${late[*]}. Merge them by hand, then run the suites."
    exit 1
fi
