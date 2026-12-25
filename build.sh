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

# Sign "f-commerce", the version and the SHA-256 with the release key (Ed25519). The updater checks this signature
# against the public key in admin/model/tool/update.php and refuses a release without it.
# The private key never goes in the repository. FC_UNSIGNED=1 builds a zip for testing only.
key=${FC_SIGNING_KEY:-$HOME/.config/f-commerce/release-signing.pem}
if [ -f "$key" ]; then
	sha=$(cut -d' ' -f1 "$out.sha256")
	printf 'f-commerce\n%s\n%s\n' "$version" "$sha" > "$stage/signed.txt"
	openssl pkeyutl -sign -inkey "$key" -rawin -in "$stage/signed.txt" -out "$stage/signature.bin"
	openssl pkey -in "$key" -pubout -out "$stage/public.pem"
	openssl pkeyutl -verify -pubin -inkey "$stage/public.pem" -rawin -in "$stage/signed.txt" -sigfile "$stage/signature.bin" > /dev/null
	builtin=$(sed -n "s/.*PUBLIC_KEY = '\(.*\)';/\1/p" upload/admin/model/tool/update.php)
	actual=$(openssl pkey -in "$key" -pubout -outform DER | tail -c 32 | base64 -w0)
	if [ "$builtin" != "$actual" ]; then
		echo "The signing key does not match the public key in admin/model/tool/update.php" >&2
		exit 1
	fi
	base64 -w0 "$stage/signature.bin" > "$out.sig"
	echo >> "$out.sig"
elif [ "${FC_UNSIGNED:-}" = 1 ]; then
	rm -f "$out.sig"
	echo "Not signed (FC_UNSIGNED=1): the updater will not install this zip" >&2
else
	echo "No signing key at $key. Set FC_SIGNING_KEY, or FC_UNSIGNED=1 for a test build." >&2
	exit 1
fi
echo "$out $(du -h "$out" | cut -f1)"

# f-commerce is English only. Official language pack: Greek. Other packs in languages/ are checked, then left unpublished.
node tools/language-pack/pack.mjs check
node tools/language-pack/pack.mjs build greek
rm -f dist/french.fcmod.zip dist/french.fcmod.zip.sha256

# Example themes, attached to the same release: dist/<theme>.fcmod.zip and .sha256
for theme in themes/*/; do
	code=$(basename "$theme")
	rm -f "dist/$code.fcmod.zip"
	(cd "$theme" && zip -qrX "../../dist/$code.fcmod.zip" . -x '.DS_Store')
	(cd dist && sha256sum "$code.fcmod.zip" > "$code.fcmod.zip.sha256")
	echo "dist/$code.fcmod.zip"
done
