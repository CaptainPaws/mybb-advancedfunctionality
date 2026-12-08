#!/usr/bin/env bash
set -euo pipefail

if [[ $# != 2 ]]; then
    printf 'Usage: %s COMMIT OUTPUT.zip\n' "$0" >&2
    exit 2
fi

output=$2
if [[ $output != /* ]]; then
    output=$PWD/$output
fi
cd "$(git rev-parse --show-toplevel)"
commit=$(git rev-parse --verify --end-of-options "$1^{commit}")
root_files=$(git ls-tree --name-only "$commit")
included=(inc)
while IFS= read -r path; do
    if [[ $path == *.php ]]; then
        included+=("$path")
    fi
done <<< "$root_files"

# Refuse a committed runtime or binary even if it was added by mistake.
files=$(git ls-tree -r --name-only "$commit" -- inc)
if [[ $files =~ (^|$'\n')inc/plugins/advancedfunctionality/engine(/|$'\n'|$) ]] ||
    grep -Eq '(^|/)(af-engine|Cargo\.lock|Cargo\.toml)$|(^|/)(target|\.github)/|\.(pem|key)$' <<< "$files"; then
    printf 'Unexpected runtime or development files in the AF installation tree.\n' >&2
    exit 1
fi
git cat-file -e "$commit:inc/plugins/advancedfunctionality/addons/advancedgameengine/modules/installer.php"
git archive --format=zip --output="$output" "$commit" -- "${included[@]}"
