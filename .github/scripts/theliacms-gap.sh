#!/usr/bin/env bash
# Reports how far this repository is behind TheliaCMS, and tries the merge without keeping it.
#
# Fails when a release of TheliaCMS older than MAX_AGE_DAYS is not merged here: during the work on
# OpenStudioCMS, each release of TheliaCMS is merged within the week (docs/plans/standalone-bundle.md,
# "While the work lasts"). The real merge is done by hand, with the test suites, never by this script.
#
# Usage: .github/scripts/theliacms-gap.sh [<ref of this repository, HEAD by default>]
# Environment: THELIACMS_URL, MAX_AGE_DAYS (7), GITHUB_STEP_SUMMARY (stdout when unset).
set -euo pipefail

ref="${1:-HEAD}"
url="${THELIACMS_URL:-https://github.com/thelia-modules/TheliaCMS.git}"
max_age_days="${MAX_AGE_DAYS:-7}"
summary="${GITHUB_STEP_SUMMARY:-/dev/stdout}"

git fetch --quiet --no-tags "$url" "+refs/heads/main:refs/theliacms/main" "+refs/tags/*:refs/theliacms/tags/*"

upstream=refs/theliacms/main
behind=$(git rev-list --count "$ref..$upstream")
ahead=$(git rev-list --count "$upstream..$ref")
now=$(date +%s)

unmerged=()
late=()
while read -r tag created; do
    git merge-base --is-ancestor "$tag" "$upstream" || continue
    git merge-base --is-ancestor "$tag" "$ref" && continue
    age_days=$(( (now - created) / 86400 ))
    name=${tag#refs/theliacms/tags/}
    unmerged+=("$name ($age_days d)")
    if (( age_days >= max_age_days )); then
        late+=("$name")
    fi
done < <(git for-each-ref --sort=creatordate --format='%(refname) %(creatordate:unix)' refs/theliacms/tags)

merge_state="nothing to merge"
conflicts=""
if (( behind > 0 )); then
    worktree=$(mktemp -d)
    git worktree add --quiet --detach "$worktree" "$ref"
    if git -C "$worktree" -c user.name=gap -c user.email=gap@localhost merge --quiet --no-commit --no-ff "$upstream" > /dev/null 2>&1; then
        merge_state="clean"
    else
        merge_state="conflicts"
        conflicts=$(git -C "$worktree" diff --name-only --diff-filter=U)
    fi
    git -C "$worktree" merge --abort > /dev/null 2>&1 || true
    git worktree remove --force "$worktree"
fi

{
    echo "## Gap with TheliaCMS"
    echo
    echo "| | |"
    echo "|---|---|"
    echo "| Commits of TheliaCMS not merged | $behind |"
    echo "| Commits here not in TheliaCMS | $ahead |"
    echo "| Releases not merged | ${unmerged[*]:-none} |"
    echo "| Trial merge of \`main\` of TheliaCMS | $merge_state |"
    if [ -n "$conflicts" ]; then
        echo
        echo "Files in conflict:"
        echo
        printf -- '- `%s`\n' $conflicts
    fi
} >> "$summary"

if (( ${#late[@]} > 0 )); then
    echo "::error::Releases of TheliaCMS not merged after ${max_age_days} days: ${late[*]}. Merge them by hand, then run the suites."
    exit 1
fi
