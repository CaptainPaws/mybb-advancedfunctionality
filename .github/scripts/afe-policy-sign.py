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

SHARED = runpy.run_path(str(Path(__file__).with_name("afe-dev-artifact.py")))
read = SHARED["read"]
openssl = SHARED["openssl"]
key_identifier = SHARED["key_identifier"]
verify_signature = SHARED["verify_signature"]
require = SHARED["require"]


def sign(policy, root_signature, output):
    private = os.environ.pop("AFE_POLICY_SIGNING_PRIVATE_KEY", "")
    require(private.isascii() and private.startswith("-----BEGIN PRIVATE KEY-----"), "Missing delegated PKCS#8 key")
    expected = subprocess.check_output(
        ["php", str(Path(__file__).with_name("afe-policy-check.php")), "source", str(policy), str(root_signature)],
        timeout=10, text=True,
    ).strip()
    source = read(policy, 12000)
    root_sig = base64.b64decode(read(root_signature, 128).strip(), validate=True)
    with tempfile.TemporaryDirectory(prefix="afe-policy-") as directory:
        work = Path(directory)
        key, public, signature, document = [work / name for name in ("key.pem", "key.der", "policy.sig", "policy.json")]
        document.write_bytes(source)
        fd = os.open(key, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
        with os.fdopen(fd, "w", encoding="ascii") as stream:
            stream.write(private)
        del private
        openssl("pkey", "-in", key, "-passin", "pass:", "-pubout", "-outform", "DER", "-out", public)
        require(key_identifier(read(public, 44)) == expected, "Delegated key ID mismatch")
        openssl("pkeyutl", "-sign", "-rawin", "-inkey", key, "-passin", "pass:", "-in", document, "-out", signature)
        key.unlink()
        verify_signature(document, signature, public)
        envelope = {name: base64.b64encode(data).decode("ascii") for name, data in (
            ("policy", source), ("root_signature", root_sig), ("signature", read(signature, 64)),
        )}
    data = SHARED["json_bytes"](envelope)
    require(len(data) <= 16384, "Signed policy envelope exceeds its limit")
    output.write_bytes(data)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    for argument in ("policy", "root_signature", "output"):
        parser.add_argument(argument, type=Path)
    args = parser.parse_args()
    try:
        sign(args.policy, args.root_signature, args.output)
    except (ValueError, OSError, subprocess.SubprocessError):
        parser.exit(1, "Delegated policy signing failed. Check the approved snapshot and signer configuration.\n")
