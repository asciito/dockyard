#!/bin/sh
# Replaces the DMG that electron-builder makes with Dockyard's own: the same
# app, in a window with a background and the app placed next to Applications.
# Runs after the build (postbuild in config/nativephp.php) and needs dmgbuild
# (pipx install dmgbuild). The zip, which the updater reads, is left alone.
set -eu

cd "$(dirname "$0")/../.."

version=$(grep '^NATIVEPHP_APP_VERSION=' .env | cut -d= -f2)
dist=nativephp/electron/dist
app=$dist/mac-arm64/Dockyard.app
dmg=$dist/Dockyard-$version-arm64.dmg

if ! command -v dmgbuild > /dev/null; then
    echo "dmgbuild is missing: install it with pipx install dmgbuild." >&2
    exit 1
fi

if [ ! -d "$app" ]; then
    echo "There is no app to put in the DMG at $app." >&2
    exit 1
fi

# The DMG's blockmap only serves the updater, which reads the zip's.
rm -f "$dmg" "$dmg.blockmap"
dmgbuild -s resources/dmg/settings.py -D app="$app" "Dockyard $version" "$dmg"
