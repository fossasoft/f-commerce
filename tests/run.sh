#!/usr/bin/env bash
# Installs a release zip in throwaway containers and tests its checkout. Needs podman or docker.
#
#   ./tests/run.sh [dist/f-commerce-x.y.z.zip]
#
# FC_EXTENSIONS: a folder with .fcmod.zip files of payment extensions to test too (mypos, piraeus_bank)
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n "s/define('VERSION', '\(.*\)');/\1/p" upload/index.php)
zip=${1:-dist/f-commerce-$version.zip}
test -f "$zip" || { echo "There is no $zip. Run ./build.sh first, or FC_UNSIGNED=1 ./build.sh for a test build."; exit 1; }

run=$(command -v podman || command -v docker)
name=fc-test-$$
work=$(mktemp -d)
# One after the other: the first one uses the network of the second, which cannot go before it. -v takes the data of the database too
trap '"$run" rm -f -v "$name" >/dev/null 2>&1 || true; "$run" rm -f -v "$name-db" >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

"$run" build -q -t fc-test tests >/dev/null 2>&1
"$run" run -d --name "$name-db" -e MARIADB_ROOT_PASSWORD=test -e MARIADB_DATABASE=fc -e MARIADB_USER=fc -e MARIADB_PASSWORD=test docker.io/library/mariadb:11.4 >/dev/null
"$run" run -d --name "$name" --network "container:$name-db" fc-test >/dev/null

unzip -q "$zip" -d "$work"
cp "$work/f-commerce/.htaccess.txt" "$work/f-commerce/.htaccess"
"$run" cp "$work/f-commerce/." "$name:/var/www/html/"
"$run" exec "$name" mkdir -p /tests /extensions
"$run" cp tests/. "$name:/tests/"

if [ -n "${FC_EXTENSIONS:-}" ]; then
	"$run" cp "$FC_EXTENSIONS/." "$name:/extensions/"
fi

"$run" exec "$name" chown -R www-data:www-data /var/www/html

for _ in $(seq 60); do
	"$run" exec "$name-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break
	sleep 1
done

shop() { "$run" exec -u www-data -w /var/www/html -e FC_PASSWORD=Test-pass-12345 -e FC_DB_PASSWORD=test -e ROUNDS="${ROUNDS:-5}" "$name" "$@"; }

# Nothing is installed when a detail is wrong
if shop php install/cli_install.php --url http://127.0.0.1/ --name Test --firstname Test --lastname Test --email test@example.com --db_hostname 127.0.0.1 --db_username fc --db_database fc --smtp_hostname smtp.example.com --smtp_security wrong >/dev/null 2>&1; then
	echo "  FAIL  the installer took a wrong --smtp_security"
	exit 1
fi

shop php install/cli_install.php --url http://127.0.0.1/ --name Test --firstname Test --lastname Test --email test@example.com --db_hostname 127.0.0.1 --db_username fc --db_database fc --demo 1 >/dev/null
"$run" exec "$name" rm -rf /var/www/html/install

if [ -n "${FC_EXTENSIONS:-}" ]; then
	for file in "$FC_EXTENSIONS"/*.fcmod.zip; do
		shop php fc package add "/extensions/$(basename "$file")" --install >/dev/null 2>&1
	done
fi

shop php /tests/checkout.php
