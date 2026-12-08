#!/usr/bin/env python3
"""Sign a root-approved production snapshot with the delegated policy key."""
import argparse
import base64
import json
import os
from pathlib import Path
import runpy
import subprocess
import tempfile
from datetime import datetime, timezone

SHARED = runpy.run_path(str(Path(__file__).with_name("afe-release-artifact.py")))
read = SHARED["read"]
openssl = SHARED["openssl"]
key_identifier = SHARED["key_identifier"]
verify_signature = SHARED["verify_signature"]
require = SHARED["require"]


def sign(authorization, authorization_signature, registry, registry_signature, output):
    private = os.environ.pop("AFE_POLICY_SIGNING_PRIVATE_KEY", "")
    require(private.isascii() and private.startswith("-----BEGIN PRIVATE KEY-----"), "Missing delegated PKCS#8 key")
    source = json.loads(subprocess.check_output(
        ["php", str(Path(__file__).with_name("afe-policy-check.php")), "source",
         str(authorization), str(authorization_signature), str(registry), str(registry_signature)], timeout=10,
    ))
    utc = lambda value: datetime.fromtimestamp(value, timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    renewal = SHARED["json_bytes"]({
        "kind": "afe-delegated-renewal", "schema": 2, "channel": "production",
        "revision": source["revision"], "checked_at": utc(source["start"]), "expires_at": utc(source["expires"]),
        "authorization_revision": source["authority_revision"], "authorization_sha256": source["authority_digest"],
        "registry_revision": source["registry_revision"], "registry_sha256": source["registry_digest"],
        "signer_key_id": source["signer"], "source_commit": os.environ["GITHUB_SHA"],
    })
    def signature_bytes(path):
        return base64.b64decode(read(path, 128).strip(), validate=True)

    with tempfile.TemporaryDirectory(prefix="afe-policy-") as directory:
        work = Path(directory)
        key, public, signature, document = [work / name for name in ("key.pem", "key.der", "policy.sig", "policy.json")]
        document.write_bytes(renewal)
        fd = os.open(key, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, "w", encoding="ascii") as stream:
            stream.write(private)
        del private
        openssl("pkey", "-in", key, "-passin", "pass:", "-pubout", "-outform", "DER", "-out", public)
        require(key_identifier(read(public, 44)) == source["signer"], "Delegated key ID mismatch")
        openssl("pkeyutl", "-sign", "-rawin", "-inkey", key, "-passin", "pass:", "-in", document, "-out", signature)
        key.unlink()
        verify_signature(document, signature, public)
        envelope = {name: base64.b64encode(data).decode("ascii") for name, data in (
            ("authorization", read(authorization, 4096)),
            ("authorization_signature", signature_bytes(authorization_signature)),
            ("registry", read(registry, 4096)), ("registry_signature", signature_bytes(registry_signature)),
            ("renewal", renewal), ("renewal_signature", read(signature, 64)),
        )}
    data = SHARED["json_bytes"](envelope)
    require(len(data) <= 16384, "Signed policy envelope exceeds its limit")
    output.write_bytes(data)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    for argument in ("authorization", "authorization_signature", "registry", "registry_signature", "output"):
        parser.add_argument(argument, type=Path)
    args = parser.parse_args()
    try:
        sign(args.authorization, args.authorization_signature, args.registry, args.registry_signature, args.output)
    except (ValueError, OSError, subprocess.SubprocessError):
        parser.exit(1, "Delegated policy signing failed. Check the approved snapshot and signer configuration.\n")
