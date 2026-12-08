#!/usr/bin/env bash
set -euo pipefail

test "$(git rev-parse HEAD)" = "$GITHUB_SHA"
staging=$(mktemp -d "$RUNNER_TEMP/afe-build.XXXXXX")
mkdir -p "$staging/cargo" "$RUNNER_TEMP/afe-binary"
docker run --rm --platform linux/amd64 \
  --user "$(id -u):$(id -g)" \
  --mount "type=bind,src=$GITHUB_WORKSPACE,dst=/source,readonly" \
  --mount "type=bind,src=$staging,dst=/out" \
  --workdir /source/engine \
  --env "AFE_SOURCE_REVISION=$GITHUB_SHA" \
  --env CARGO_HOME=/out/cargo --env CARGO_TARGET_DIR=/out/target \
  "$AFE_BUILD_IMAGE" bash -euc '
    test "$(getconf GNU_LIBC_VERSION)" = "glibc 2.31"
    test "$(rustc --version | cut -d " " -f 2)" = "1.85.1"
    cargo build --release --locked --target x86_64-unknown-linux-gnu -p af-engine
    cargo metadata --locked --offline --no-deps --format-version 1 > /out/cargo-metadata.json
  '
install -m 0755 "$staging/target/x86_64-unknown-linux-gnu/release/af-engine" \
  "$RUNNER_TEMP/afe-binary/af-engine"
python3 .github/scripts/afe-release-artifact.py build-outputs \
  "$staging/cargo-metadata.json" "$RUNNER_TEMP/afe-binary/af-engine"
