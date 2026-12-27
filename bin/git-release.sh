#!/usr/bin/env bash
# Builds cardano-wallet-login.zip: the plugin folder as WordPress installs it,
# without the files listed in .distignore. Run after composer install --no-dev.
set -euo pipefail

PROJECT_ROOT="$( cd "$( dirname "${BASH_SOURCE[0]}" )/.." && pwd )"
PLUGIN_NAME="cardano-wallet-login"
BUILD_PATH="$PROJECT_ROOT/$PLUGIN_NAME"
ZIP_ARCHIVE="$PROJECT_ROOT/$PLUGIN_NAME.zip"

rm -f "$ZIP_ARCHIVE"
rm -rf "$BUILD_PATH" && mkdir "$BUILD_PATH"

rsync -a --exclude-from="$PROJECT_ROOT/.distignore" "$PROJECT_ROOT/" "$BUILD_PATH/"
cd "$PROJECT_ROOT" && zip -qr "$ZIP_ARCHIVE" "$PLUGIN_NAME"
