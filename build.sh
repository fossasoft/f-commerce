#!/usr/bin/env bash
# Builds the zip that people install: dist/f-commerce-<version>.zip
set -euo pipefail
cd "$(dirname "$0")"

version=$(sed -n "s/define('VERSION', '\(.*\)');/\1/p" upload/index.php)
test -n "$version"
node design/build.mjs

# The admin can uninstall and reinstall the built-in extensions from this package, so keep it equal to the code
package=$PWD/upload/system/storage/packages/fcommerce.fcmod.zip
rm -f "$package"
(cd upload/extension/fcommerce && zip -qrX "$package" .)

stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
mkdir "$stage/f-commerce"
tar -C upload --exclude=./config.php --exclude=./admin/config.php --exclude=./.htaccess --exclude='./system/storage/logs/*.log' --exclude='./system/storage/install-*.php' --exclude='*/flot/examples' --exclude='build.log' --exclude='Makefile' --exclude='.DS_Store' -cf - . | tar -C "$stage/f-commerce" -xf -
cp LICENSE.md README.md design/INTER-LICENSE.txt design/LUCIDE-LICENSE.txt "$stage/f-commerce/"
python3 -I tools/manifest.py "$stage/f-commerce" "$version"

mkdir -p dist
out=$PWD/dist/f-commerce-$version.zip
rm -f "$out"
(cd "$stage" && zip -qrX "$out" f-commerce)
(cd dist && sha256sum "$(basename "$out")" > "$(basename "$out").sha256")
echo "$out $(du -h "$out" | cut -f1)"
