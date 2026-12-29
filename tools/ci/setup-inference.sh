#!/usr/bin/env bash
# Keep the unpublished integration graph out of the Knowledge library lock.
set -euo pipefail
cd "$(dirname "$0")/../.."
mkdir -p build/inference
cp tests/research/local-inference/consumer.json build/inference/composer.json
cd build/inference

checkout() {
    local repo=$1 revision=$2 dir="$1-$2"
    if [[ ! -d "$dir/.git" ]]; then
        git init -q "$dir"
    fi
    if ! git -C "$dir" rev-parse --verify -q HEAD >/dev/null; then
        git -C "$dir" fetch -q --depth=1 "https://github.com/KaririCode-PHP/$repo.git" "$revision"
        git -C "$dir" checkout -q --detach FETCH_HEAD
    fi
    [[ $(git -C "$dir" rev-parse HEAD) == "$revision" && -z $(git -C "$dir" status --porcelain) ]]
    ln -sfn "$dir" "$repo"
}

checkout ai-platform e940d6be75d06c6daa72e12e1cc8efc254e7fb4c
checkout ai-agent 4310f8484e491151f33d56c7ea65b823934f9ca0
checkout mcp c7002a613fddd4f11cd90fa5f2d8b11516287eb9
composer update --no-interaction --no-plugins --no-scripts --no-progress
composer audit --locked --abandoned=fail --no-plugins --no-scripts
