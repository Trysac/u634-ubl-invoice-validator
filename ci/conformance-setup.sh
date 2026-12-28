#!/usr/bin/env bash
# Downloads the official OASIS UBL 2.1 package for the conformance tests (CI only).
set -euo pipefail

url='https://docs.oasis-open.org/ubl/os-UBL-2.1/UBL-2.1.zip'
sha256='60b80d76394a8a2add90723ecb8e0e2e9d826775de9749df37a72d60703f86ed'
dest="${1:-build/ubl-official}"

mkdir -p "$dest"
tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
curl -fsSL "$url" -o "$tmp"
echo "$sha256  $tmp" | sha256sum -c -
unzip -q -o "$tmp" -d "$dest"
