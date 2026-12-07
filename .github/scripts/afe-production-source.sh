#!/usr/bin/env bash
set -euo pipefail

[[ "$GITHUB_REPOSITORY" == CaptainPaws/mybb-advancedfunctionality ]]
[[ "$GITHUB_EVENT_NAME" == workflow_dispatch && "$GITHUB_ACTOR" == CaptainPaws ]]
[[ "$GITHUB_TRIGGERING_ACTOR" == CaptainPaws && "$GITHUB_REF_PROTECTED" == true ]]
[[ "$GITHUB_REF" =~ ^refs/tags/v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]
[[ "$GITHUB_SHA" =~ ^[0-9a-f]{40}$ ]]
test "$(git rev-parse HEAD)" = "$GITHUB_SHA"

# Resolve the current remote ref. Use the peeled commit for annotated tags.
remote=$(git ls-remote --exit-code origin "$GITHUB_REF" "$GITHUB_REF^{}")
commit=$(awk -v ref="$GITHUB_REF" '$2 == ref { tag = $1 } $2 == ref "^{}" { peeled = $1 }
    END { print (peeled == "" ? tag : peeled) }' <<< "$remote")
test "$commit" = "$GITHUB_SHA"

# GH does not expose tag protection rules through the branch rules endpoint.
# Require the exact repository ruleset documented for this release process.
ids=$(gh api --paginate "repos/$GITHUB_REPOSITORY/rulesets?includes_parents=false" \
    --jq '.[] | select(.name == "AFE production tags" and .target == "tag" and .enforcement == "active") | .id')
[[ "$ids" =~ ^[0-9]+$ ]]
gh api "repos/$GITHUB_REPOSITORY/rulesets/$ids" | jq -e '
    .name == "AFE production tags" and .target == "tag" and .enforcement == "active"
    and (.bypass_actors // []) == []
    and .conditions.ref_name.include == ["refs/tags/v*"] and .conditions.ref_name.exclude == []
    and ([.rules[].type] | index("update") != null and index("deletion") != null)
' >/dev/null

if [[ ${1:-} == validate ]]; then
    test "$(gh api "repos/$GITHUB_REPOSITORY/branches/main" --jq .protected)" = true
    git merge-base --is-ancestor "$GITHUB_SHA" refs/remotes/origin/main
    version=${GITHUB_REF#refs/tags/v}
    workspace_version=$(awk '
        /^\[workspace\.package\]$/ { inside = 1; next }
        /^\[/ { inside = 0 }
        inside && /^version = "[0-9]+\.[0-9]+\.[0-9]+"$/ { split($0, field, "\""); print field[2] }
    ' engine/Cargo.toml)
    test "$workspace_version" = "$version"
    printf 'engine_version=%s\n' "$version" >> "$GITHUB_OUTPUT"
fi
