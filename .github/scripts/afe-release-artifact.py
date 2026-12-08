#!/usr/bin/env python3
"""Build evidence, package, sign, and verify the AFE release artifact."""
import argparse
import base64
import gzip
import hashlib
import io
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile
import tempfile
import zlib
from datetime import datetime, timedelta, timezone

PRODUCT = "afe"
REPOSITORY = "CaptainPaws/mybb-advancedfunctionality"
PLATFORM = "linux-x86_64-gnu"
TARGET = "x86_64-unknown-linux-gnu"
TOOLCHAIN = "1.85.1"
LOADER = "/lib64/ld-linux-x86-64.so.2"
# GLIBC 2.31 still exposes compatibility libraries merged into libc in GLIBC 2.34.
LIBRARIES = {
    "libc.so.6", "libgcc_s.so.1", "libm.so.6", "libpthread.so.0", "libdl.so.2",
    "librt.so.1", LOADER.rsplit("/", 1)[-1],
}
BINARY = "bin/af-engine"
MAX_BINARY = 16 * 1024 * 1024
MAX_PAYLOAD = MAX_BINARY + 64 * 1024
MAX_MANIFEST = 16 * 1024
MAX_OFFLINE = timedelta(days=7)
MAX_PRODUCTION_CANDIDATE_AGE = timedelta(days=3)
SPKI_PREFIX = bytes.fromhex("302a300506032b6570032100")
SHA256 = r"[0-9a-f]{64}"
KEY_ID = rf"ed25519-{SHA256}"
VERSION = r"(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)"
SECTION = "Version needs section"


def require(condition, message):
    if not condition:
        raise ValueError(message)


def match(pattern, value):
    return isinstance(value, str) and re.fullmatch(pattern, value) is not None


def sha(data):
    return hashlib.sha256(data).hexdigest()


def read(path, maximum):
    require(path.is_file() and not path.is_symlink(), f"Missing or unsafe file: {path.name}")
    with path.open("rb") as stream:
        data = stream.read(maximum + 1)
    require(0 < len(data) <= maximum, f"Invalid file size: {path.name}")
    return data


def exact_files(directory, names):
    require(directory.is_dir() and not directory.is_symlink(), "Missing or unsafe bundle directory")
    require({entry.name for entry in directory.iterdir()} == set(names), "Unexpected bundle contents")


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "Duplicate JSON field")
        result[key] = value
    return result


def parse(data):
    return json.loads(data.decode("utf-8"), object_pairs_hook=unique_object)


def json_bytes(document):
    return (json.dumps(document, indent=2, sort_keys=True, allow_nan=False) + "\n").encode("utf-8")


def emit(**values):
    with open(os.environ["GITHUB_OUTPUT"], "a", encoding="utf-8") as output:
        for key, value in values.items():
            print(f"{key}={value}", file=output)


def now():
    return datetime.now(timezone.utc).replace(microsecond=0)


def timestamp(value):
    require(match(r"[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z", value),
            "Expected UTC timestamp with second precision")
    return datetime.fromisoformat(value[:-1] + "+00:00")


def run_evidence(version=None):
    require(os.environ["GITHUB_REPOSITORY"] == REPOSITORY, "Unexpected repository")
    ref = "refs/heads/main" if version is None else f"refs/tags/v{version}"
    require(os.environ["GITHUB_REF"] == ref, "Unexpected source ref")
    run_id = os.environ["GITHUB_RUN_ID"]
    attempt = os.environ["GITHUB_RUN_ATTEMPT"]
    require(match(r"[1-9][0-9]*", run_id) and match(r"[1-9][0-9]*", attempt), "Invalid run identity")
    return {
        "repository": REPOSITORY,
        "ref": ref,
        "run_id": run_id,
        "run_attempt": attempt,
        "rust_toolchain": TOOLCHAIN,
        "build_image": os.environ["AFE_BUILD_IMAGE"],
        "runtime_image": os.environ["AFE_RUNTIME_IMAGE"],
    }


def release_id(commit, build, channel):
    return f"{channel}-{commit}-{build['run_id']}.{build['run_attempt']}"


def build_outputs(metadata, binary):
    cargo = parse(read(metadata, MAX_MANIFEST))
    engines = [pkg for pkg in cargo["packages"] if pkg["name"] == "af-engine"]
    require(len(engines) == 1, "Expected a single af-engine Cargo package")
    engine = engines[0]
    require(engine["id"] in cargo["workspace_members"], "af-engine is outside the workspace")
    version = engine["version"]
    require(match(VERSION, version), "Expected a numeric AFE engine version")
    emit(engine_version=version, binary_sha256=sha(read(binary, MAX_BINARY)))


def glibc_max(versions):
    glibc = [tuple(map(int, value[6:].split("."))) for value in versions if value.startswith("GLIBC_")]
    require(glibc, "ELF has no GLIBC version requirements")
    maximum = max(glibc)
    require(maximum <= (2, 35), "ELF requires GLIBC newer than 2.35")
    return ".".join(map(str, maximum))


def verify_abi_contract(abi):
    require(isinstance(abi, dict), "Invalid ABI evidence")
    versions = abi.get("symbol_versions")
    needed = abi.get("dynamic_libraries")
    require(isinstance(versions, list) and all(
        match(r"(?:GLIBC|GCC)_[0-9]+(?:\.[0-9]+)+", value) for value in versions
    ), "Unexpected ELF version namespace or format")
    require(versions == sorted(set(versions)), "Duplicate or unordered version evidence")
    require(isinstance(needed, list) and all(value in LIBRARIES for value in needed)
            and needed == sorted(set(needed)) and "libc.so.6" in needed, "Unexpected dynamic libraries")
    require(abi == {
        "format": "ELF", "class_bits": 64, "endianness": "little", "architecture": "x86_64",
        "interpreter": LOADER, "dynamic_libraries": needed, "symbol_versions": versions,
        "max_glibc": glibc_max(versions), "tested_os": "ubuntu-22.04",
        "tested_glibc": "2.35", "smoke_commands": ["version", "capabilities"],
    }, "Unexpected ABI evidence")


def inspect_elf(binary):
    elf = subprocess.check_output(
        ["readelf", "-W", "-h", "-l", "-d", "-V", "-n", str(binary)],
        env={**os.environ, "LC_ALL": "C"}, text=True, timeout=20,
    )
    for pattern in (r"^\s*Class:\s+ELF64$", r"^\s*Data:.*little endian$",
                    r"^\s*Machine:\s+Advanced Micro Devices X86-64$",
                    r"^\s*Type:\s+(?:DYN|EXEC)\b"):
        require(re.search(pattern, elf, re.MULTILINE), "Unexpected ELF header")
    require(re.findall(r"Requesting program interpreter: ([^\]]+)", elf) == [LOADER],
            "Unexpected ELF interpreter")
    require(not re.search(r"\((?:RPATH|RUNPATH|AUDIT|DEPAUDIT|FILTER|AUXILIARY)\)", elf),
            "Unexpected ELF dynamic lookup directive")
    require(not re.search(r"x86-64-v[234]", elf), "Unexpected x86-64 ISA requirement")
    needed = sorted(re.findall(r"\(NEEDED\).*?\[([^\]]+)\]", elf))
    print(f"ELF DT_NEEDED: {needed}", flush=True)
    require(SECTION in elf, "Missing ELF version needs")
    versions = sorted(set(re.findall(r"Name:\s+(\S+)", elf.split(SECTION, 1)[1].split("\n\n", 1)[0])))
    # Validate all version names before converting GLIBC version components to integers.
    require(all(match(r"(?:GLIBC|GCC)_[0-9]+(?:\.[0-9]+)+", version) for version in versions),
            "Unsupported ELF symbol ABI")
    facts = {
        "format": "ELF", "class_bits": 64, "endianness": "little", "architecture": "x86_64",
        "interpreter": LOADER, "dynamic_libraries": needed, "symbol_versions": versions,
        "max_glibc": glibc_max(versions), "tested_os": "ubuntu-22.04",
        "tested_glibc": "2.35", "smoke_commands": ["version", "capabilities"],
    }
    verify_abi_contract(facts)
    return facts


def smoke(binary, version, source_commit):
    docker = [
        "docker", "run", "--rm", "--platform", "linux/amd64", "--network", "none", "--read-only",
        "--cap-drop", "ALL", "--security-opt", "no-new-privileges", "--user", "65534:65534",
        "--mount", f"type=bind,src={binary.resolve()},dst=/af-engine,readonly",
        os.environ["AFE_RUNTIME_IMAGE"], "sh", "-ec",
        '. /etc/os-release; test "$ID" = ubuntu; test "$VERSION_ID" = 22.04; '
        'test "$(getconf GNU_LIBC_VERSION)" = "glibc 2.35"; '
        'if command -v rustc || command -v cargo; then exit 1; fi; exec /af-engine "$1"',
        "afe-smoke",
    ]
    identity = parse(subprocess.check_output([*docker, "version"], timeout=120))
    require(identity == {
        "product": PRODUCT, "engine_version": version, "protocol_version": 1,
        "protocol_versions": [1], "target": TARGET, "source_revision": source_commit,
    }, "Build Identity or protocol mismatch")
    capabilities = parse(subprocess.check_output([*docker, "capabilities"], timeout=60))
    require(capabilities.get("engine_version") == version
            and capabilities.get("protocol_versions") == [1]
            and capabilities.get("modes") == ["standalone_cli"], "Unexpected capabilities")


def tar_bytes(binary):
    stream = io.BytesIO()
    with tarfile.open(fileobj=stream, mode="w", format=tarfile.USTAR_FORMAT) as archive:
        member = tarfile.TarInfo(BINARY)
        member.mode = 0o755
        member.size = len(binary)
        archive.addfile(member, io.BytesIO(binary))
    return stream.getvalue()


def payload_binary(payload):
    # Decode at most the allowed binary plus USTAR header and record padding.
    stream = zlib.decompressobj(wbits=16 + zlib.MAX_WBITS)
    data = stream.decompress(payload, MAX_BINARY + 10241)
    require(stream.eof and not stream.unused_data and len(data) <= MAX_BINARY + 10240,
            "Invalid, concatenated, or oversized gzip payload")
    with tarfile.open(fileobj=io.BytesIO(data), mode="r:") as archive:
        member = archive.next()
        require(member is not None and member.name == BINARY and member.type == tarfile.REGTYPE
                and 0 < member.size <= MAX_BINARY and member.mode == 0o755, "Unexpected USTAR entry")
        # No extraction to disk. The canonical byte comparison also rejects hidden metadata,
        # extensions, duplicate entries, or data after the one permitted file.
        binary = archive.extractfile(member).read(MAX_BINARY + 1)
    require(data == tar_bytes(binary), "Payload is not the canonical one-file USTAR archive")
    return binary


def manifest_document(version, commit, build, abi, issued, payload, binary, channel):
    return {
        "manifest_version": 1, "product": PRODUCT, "channel": channel,
        "release_id": release_id(commit, build, channel), "engine_version": version, "source_commit": commit,
        "platform": PLATFORM, "target": TARGET, "abi": abi, "issued_at": issued, "build": build,
        "compatibility": {"protocol_versions": [1], "scope": "infrastructure_diagnostics",
                          "integration_stage": "AFE-2.05"},
        "payload": {"name": "payload.tar.gz", "format": "tar.gz", "size": len(payload), "sha256": sha(payload)},
        "files": [{"path": BINARY, "type": "file", "mode": "0755", "size": len(binary), "sha256": sha(binary)}],
    }


def check_manifest(manifest, payload, binary, *, signed, channel="dev"):
    commit = manifest["source_commit"]
    version = manifest["engine_version"]
    build = manifest["build"]
    issued = manifest["issued_at"]
    require(match(r"[0-9a-f]{40}", commit) and match(VERSION, version), "Invalid source or engine version")
    timestamp(issued)
    require(build == {
        "repository": REPOSITORY, "ref": "refs/heads/main" if channel == "dev" else f"refs/tags/v{version}",
        "run_id": build["run_id"], "run_attempt": build["run_attempt"], "rust_toolchain": TOOLCHAIN,
        "build_image": build["build_image"], "runtime_image": build["runtime_image"],
    }, "Unexpected build evidence")
    require(all(match(r"[1-9][0-9]*", build[key]) for key in ("run_id", "run_attempt"))
            and match(rf"docker\.io/library/rust:1\.85\.1-bullseye@sha256:{SHA256}", build["build_image"])
            and match(rf"docker\.io/library/ubuntu:22\.04@sha256:{SHA256}", build["runtime_image"]),
            "Invalid build evidence")
    abi = manifest["abi"]
    verify_abi_contract(abi)
    expected = manifest_document(version, commit, build, abi, issued, payload, binary, channel)
    if signed:
        require(match(KEY_ID, manifest.get("key_id")), "Invalid manifest key ID")
        expected["key_id"] = manifest["key_id"]
    # Match types as well as values (Python treats true as equal to 1).
    require(json_bytes(manifest) == json_bytes(expected), "Manifest does not match the package or contract")


def package(raw, candidate, *, channel="dev"):
    exact_files(raw, ["af-engine"])
    binary_path = raw / "af-engine"
    binary = read(binary_path, MAX_BINARY)
    require(sha(binary) == os.environ["AFE_BINARY_SHA256"], "Build binary digest mismatch")
    commit = os.environ["GITHUB_SHA"]
    version = os.environ["AFE_ENGINE_VERSION"]
    abi = inspect_elf(binary_path)
    binary_path.chmod(0o755)
    smoke(binary_path, version, commit)
    payload = gzip.compress(tar_bytes(binary), mtime=0)
    issued = now().strftime("%Y-%m-%dT%H:%M:%SZ")
    manifest = manifest_document(version, commit, run_evidence(version if channel == "production" else None),
                                 abi, issued, payload, binary, channel)
    check_manifest(manifest, payload, payload_binary(payload), signed=False, channel=channel)
    document = json_bytes(manifest)
    candidate.mkdir()
    (candidate / "manifest.json").write_bytes(document)
    (candidate / "payload.tar.gz").write_bytes(payload)
    emit(manifest_sha256=sha(document))
    print(f"ABI verified on Ubuntu 22.04; required GLIBC: {abi['max_glibc']}")


def prepare(candidate, delivery, *, channel="dev"):
    variable = f"AFE_{channel.upper()}_SIGNING_KEY_ID"
    key_id = os.environ.get(variable)
    require(match(KEY_ID, key_id), f"SIGNING_BLOCKED: configure the protected {variable} variable")
    exact_files(candidate, ["manifest.json", "payload.tar.gz"])
    document = read(candidate / "manifest.json", MAX_MANIFEST)
    require(sha(document) == os.environ["AFE_MANIFEST_SHA256"], "Verified manifest digest mismatch")
    manifest = parse(document)
    payload = read(candidate / "payload.tar.gz", MAX_PAYLOAD)
    binary = payload_binary(payload)
    require(sha(binary) == os.environ["AFE_BINARY_SHA256"], "Candidate binary digest mismatch")
    check_manifest(manifest, payload, binary, signed=False, channel=channel)
    require(manifest["source_commit"] == os.environ["GITHUB_SHA"]
            and manifest["engine_version"] == os.environ["AFE_ENGINE_VERSION"]
            and manifest["build"] == run_evidence(manifest["engine_version"] if channel == "production" else None), "Candidate is from another build or workflow attempt")
    issued = timestamp(manifest["issued_at"])
    max_age = MAX_PRODUCTION_CANDIDATE_AGE if channel == "production" else MAX_OFFLINE
    require(issued <= now() <= issued + max_age, "Candidate is stale or dated in the future")
    manifest["key_id"] = key_id
    if channel == "production":
        production_key(manifest)
    document = json_bytes(manifest)
    delivery.mkdir()
    (delivery / "manifest.json").write_bytes(document)
    (delivery / "payload.tar.gz").write_bytes(payload)
    emit(manifest_sha256=sha(document),
         artifact_name=f"afe-{manifest['engine_version']}-{manifest['release_id']}-{PLATFORM}")


def openssl(*args):
    result = subprocess.run(
        ["openssl", *map(str, args)], stdin=subprocess.DEVNULL,
        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20,
    )
    require(result.returncode == 0, "OpenSSL key or signature operation failed")


def key_identifier(spki):
    require(len(spki) == 44 and spki.startswith(SPKI_PREFIX), "Expected an Ed25519 public key")
    return "ed25519-" + sha(spki)


def verify_signature(manifest_path, signature, public):
    require(len(read(signature, 64)) == 64, "Expected a raw 64-byte Ed25519 signature")
    openssl("pkeyutl", "-verify", "-rawin", "-pubin", "-keyform", "DER", "-inkey", public,
            "-in", manifest_path, "-sigfile", signature)


def sign(delivery, *, channel="dev"):
    private_pem = os.environ.pop(f"AFE_{channel.upper()}_SIGNING_PRIVATE_KEY", "")
    require(private_pem.isascii() and private_pem.startswith("-----BEGIN PRIVATE KEY-----"),
            "SIGNING_BLOCKED: configure the protected Ed25519 PKCS#8 PEM secret")
    exact_files(delivery, ["manifest.json", "payload.tar.gz"])
    manifest_path = delivery / "manifest.json"
    document = read(manifest_path, MAX_MANIFEST)
    require(sha(document) == os.environ["AFE_SIGNABLE_MANIFEST_SHA256"], "Signable manifest digest mismatch")
    manifest = parse(document)
    require(manifest["channel"] == channel, "Unexpected signing channel")
    pinned = production_key(manifest) if channel == "production" else None
    signature = delivery / "manifest.sig"
    with tempfile.TemporaryDirectory(prefix="afe-signing-") as directory:
        private = Path(directory) / "key.pem"
        public = Path(directory) / "public.der"
        fd = os.open(private, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, "w", encoding="ascii") as stream:
            stream.write(private_pem)
        del private_pem
        openssl("pkey", "-in", private, "-passin", "pass:", "-pubout", "-outform", "DER", "-out", public)
        spki = read(public, 44)
        require(key_identifier(spki) == manifest["key_id"] and (pinned is None or spki == pinned),
                "SIGNING_BLOCKED: private key does not match the pinned Ed25519 key ID")
        openssl("pkeyutl", "-sign", "-rawin", "-inkey", private, "-passin", "pass:",
                "-in", manifest_path, "-out", signature)
        private.unlink()
        verify_signature(manifest_path, signature, public)
    exact_files(delivery, ["manifest.json", "manifest.sig", "payload.tar.gz"])


def production_key(manifest):
    policy_path = (Path(__file__).resolve().parents[2] / "inc/plugins/advancedfunctionality/addons/"
                   "advancedgameengine/modules/production_trust.php")
    script = """define('IN_MYBB', true); require $argv[1]; echo json_encode([
        'keys' => AF_AGE_ProductionTrust::KEYS, 'revoked' => AF_AGE_ProductionTrust::REVOKED,
        'checked' => AF_AGE_ProductionTrust::REVOCATIONS_CHECKED_AT,
        'window' => AF_AGE_ProductionTrust::INSTALL_WINDOW, 'minimum' => AF_AGE_ProductionTrust::MINIMUM
    ], JSON_THROW_ON_ERROR);"""
    policy = parse(subprocess.check_output(
        ["php", "-n", "-r", script, str(policy_path)], stderr=subprocess.DEVNULL, timeout=10))
    checked = timestamp(policy["checked"])
    require(checked <= now() <= checked + timedelta(seconds=policy["window"]),
            "Production trust snapshot is outside the installation window")
    key_id = manifest["key_id"]
    require(key_id not in policy["revoked"] and key_id in policy["keys"], "Production key is unknown or revoked")
    record = policy["keys"][key_id]
    issued = timestamp(manifest["issued_at"])
    require(timestamp(record["not_before"]) <= issued <= now()
            and (record["not_after"] is None or now() <= timestamp(record["not_after"])),
            "Production key or manifest is outside its allowed dates")
    require(version_parts(manifest["engine_version"]) >= version_parts(policy["minimum"]),
            "Engine version is below the production policy minimum")
    spki = SPKI_PREFIX + base64.b64decode(record["public_key_base64"], validate=True)
    require(key_identifier(spki) == key_id, "Production anchor digest mismatch")
    return spki


def verify_production(bundle, public_pem=None):
    exact_files(bundle, ["manifest.json", "manifest.sig", "payload.tar.gz"])
    path = bundle / "manifest.json"
    document = read(path, MAX_MANIFEST)
    manifest = parse(document)
    require(manifest["channel"] == "production", "Expected a production manifest")
    require(timestamp(manifest["issued_at"]) <= now(), "Production manifest is dated in the future")
    with tempfile.TemporaryDirectory(prefix="afe-verify-") as directory:
        public = Path(directory) / "public.der"
        if public_pem is None:
            public.write_bytes(production_key(manifest))
            require(sha(document) == os.environ["AFE_SIGNABLE_MANIFEST_SHA256"]
                    and manifest["source_commit"] == os.environ["GITHUB_SHA"]
                    and manifest["engine_version"] == os.environ["AFE_ENGINE_VERSION"]
                    and manifest["build"] == run_evidence(manifest["engine_version"]),
                    "Signed manifest is not from this workflow attempt")
        else:
            openssl("pkey", "-pubin", "-in", public_pem, "-outform", "DER", "-out", public)
            require(key_identifier(read(public, 44)) == manifest["key_id"], "Independent production key ID mismatch")
        verify_signature(path, bundle / "manifest.sig", public)
    payload = read(bundle / "payload.tar.gz", MAX_PAYLOAD)
    require(manifest["payload"]["size"] == len(payload) and manifest["payload"]["sha256"] == sha(payload),
            "Payload SHA-256 or size mismatch")
    binary = payload_binary(payload)
    check_manifest(manifest, payload, binary, signed=True, channel="production")
    if public_pem is None:
        require(sha(binary) == os.environ["AFE_BINARY_SHA256"], "Signed bundle does not match the built binary")
    print(f"Verified {manifest['release_id']}: Ed25519, payload SHA-256 {sha(payload)}, and bundle contents")


def public_info(public_pem):
    with tempfile.TemporaryDirectory(prefix="afe-public-key-") as directory:
        public = Path(directory) / "public.der"
        openssl("pkey", "-pubin", "-in", public_pem, "-outform", "DER", "-out", public)
        spki = read(public, 44)
    print(json.dumps({
        "key_id": key_identifier(spki),
        "public_key_base64": base64.b64encode(spki[len(SPKI_PREFIX):]).decode("ascii"),
    }, indent=2))


def version_parts(value):
    require(match(VERSION, value), "Invalid minimum or actual engine version")
    return tuple(map(int, value.split(".")))


def trusted_key(keyring, manifest):
    require(isinstance(keyring, dict) and set(keyring) == {
        "keyring_version", "channel", "issued_at", "expires_at",
        "minimum_engine_version", "revoked_key_ids", "keys",
    } and type(keyring["keyring_version"]) is int and keyring["keyring_version"] == 1
        and keyring["channel"] == "dev", "Expected a dev keyring v1")
    revoked = keyring["revoked_key_ids"]
    require(isinstance(revoked, list) and all(match(KEY_ID, key_id) for key_id in revoked)
            and len(revoked) == len(set(revoked)), "Invalid dev revocation list")
    keys = keyring["keys"]
    require(isinstance(keys, list) and all(isinstance(key, dict) and set(key) == {
        "key_id", "public_key_base64", "not_before", "not_after",
    } and match(KEY_ID, key["key_id"]) for key in keys)
        and len(keys) == len({key["key_id"] for key in keys}), "Invalid or duplicate dev key entries")
    checked = now()
    start = timestamp(keyring["issued_at"])
    expiry = timestamp(keyring["expires_at"])
    issued = timestamp(manifest["issued_at"])
    require(start <= checked <= expiry <= start + MAX_OFFLINE, "Dev keyring is stale or invalid")
    require(issued <= checked <= issued + MAX_OFFLINE, "Dev artifact is stale or invalid")
    require(version_parts(manifest["engine_version"]) >= version_parts(keyring["minimum_engine_version"]),
            "Engine version is below the dev policy minimum")
    key_id = manifest["key_id"]
    require(key_id not in revoked, "Dev key was revoked")
    keys = [entry for entry in keys if entry["key_id"] == key_id]
    require(len(keys) == 1, "Unknown or duplicate dev key")
    key = keys[0]
    require(timestamp(key["not_before"]) <= issued <= checked <= timestamp(key["not_after"]),
            "Dev key validity interval does not cover this artifact and verification")
    raw = base64.b64decode(key["public_key_base64"], validate=True)
    require(len(raw) == 32 and base64.b64encode(raw).decode("ascii") == key["public_key_base64"],
            "Invalid public key encoding")
    spki = SPKI_PREFIX + raw
    require(key_identifier(spki) == key_id, "Public key does not match key ID")
    return spki


def verify(bundle, keyring_path):
    exact_files(bundle, ["manifest.json", "manifest.sig", "payload.tar.gz"])
    path = bundle / "manifest.json"
    manifest = parse(read(path, MAX_MANIFEST))
    keyring = parse(read(keyring_path, MAX_MANIFEST))
    public_key = trusted_key(keyring, manifest)
    with tempfile.TemporaryDirectory(prefix="afe-verify-") as directory:
        public = Path(directory) / "public.der"
        public.write_bytes(public_key)
        verify_signature(path, bundle / "manifest.sig", public)
    payload = read(bundle / "payload.tar.gz", MAX_PAYLOAD)
    require(manifest["payload"]["size"] == len(payload) and manifest["payload"]["sha256"] == sha(payload),
            "Payload SHA-256 or size mismatch")
    check_manifest(manifest, payload, payload_binary(payload), signed=True)
    print(f"Verified {manifest['release_id']}: Ed25519, payload SHA-256 {sha(payload)}, and bundle contents")


def summary(bundle):
    manifest = parse(read(bundle / "manifest.json", MAX_MANIFEST))
    with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as output:
        print("### Signed AFE dev artifact\n", file=output)
        for field, value in (
            ("Release ID", manifest["release_id"]),
            ("Source commit", manifest["source_commit"]),
            ("Platform", manifest["platform"]),
            ("Payload SHA-256", manifest["payload"]["sha256"]),
            ("Key ID", manifest["key_id"]),
            ("ABI", f"Ubuntu 22.04 smoke passed; max GLIBC {manifest['abi']['max_glibc']}"),
            ("Artifact", os.environ["AFE_ARTIFACT_URL"]),
        ):
            print(f"- **{field}** — {value}", file=output)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest="command", required=True)
    for handler, paths in (
        (build_outputs, ["metadata", "binary"]), (package, ["raw", "candidate"]),
        (prepare, ["candidate", "delivery"]), (sign, ["delivery"]),
        (summary, ["bundle"]), (verify, ["bundle", "keyring_path"]),
        (public_info, ["public_pem"]),
    ):
        command = commands.add_parser(handler.__name__.replace("_", "-"))
        for path in paths:
            command.add_argument(path, type=Path)
        command.set_defaults(handler=handler, paths=paths)
        if handler in (package, prepare, sign):
            command.add_argument("--channel", choices=("dev", "production"), default="dev")
    production = commands.add_parser("verify-production")
    production.add_argument("bundle", type=Path)
    production.add_argument("public_pem", type=Path, nargs="?")
    production.set_defaults(handler=verify_production, paths=["bundle", "public_pem"])
    args = parser.parse_args()
    try:
        args.handler(*(getattr(args, path) for path in args.paths),
                     **({"channel": args.channel} if hasattr(args, "channel") else {}))
    except (OSError, ValueError, KeyError, TypeError, EOFError, zlib.error, tarfile.TarError,
            subprocess.SubprocessError) as error:
        # OpenSSL output and private key bytes are never interpolated into exceptions here.
        parser.exit(1, f"AFE artifact: {error}\n")


if __name__ == "__main__":
    main()
