#!/usr/bin/env bash
# Makes build/vallonic-assistant.zip from the last commit, with the folder name WordPress
# installs it under. Files marked export-ignore in .gitattributes stay out.
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p build
git archive --format=zip --prefix=vallonic-assistant/ -o build/vallonic-assistant.zip HEAD
echo "build/vallonic-assistant.zip"
