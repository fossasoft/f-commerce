#!/usr/bin/env bash
# Tests the nginx rules of docs/install.md on the files of a release. Needs podman or docker.
#
#   ./tests/nginx.sh [dist/f-commerce-x.y.z.zip]
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n "s/define('VERSION', '\(.*\)');/\1/p" upload/index.php)
zip=${1:-dist/f-commerce-$version.zip}
test -f "$zip" || { echo "There is no $zip. Run ./build.sh first, or FC_UNSIGNED=1 ./build.sh for a test build."; exit 1; }

run=$(command -v podman || command -v docker)
name=fc-nginx-$$
work=$(mktemp -d)
# One after the other: the first one uses the network of the second, which cannot go before it
trap '"$run" rm -f "$name" >/dev/null 2>&1 || true; "$run" rm -f "$name-php" >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

unzip -q "$zip" -d "$work"
shop=$work/f-commerce

# Pages only say which address they got
echo '<?php echo "shop:" . ($_GET["_route_"] ?? "");' > "$shop/index.php"
echo '<?php echo "ran";' | tee "$shop/image/x.php" "$shop/image/catalog/x.PHP" "$shop/system/x.php" "$shop/config.php" > /dev/null
echo secret | tee "$shop/dump.sql" "$shop/.env" "$shop/notes.txt" "$shop/notes.md" "$shop/old.zip" "$shop/image/x.svg" "$shop/image/x.html" "$shop/system/storage/logs/error.log" > /dev/null
echo public | tee "$shop/robots.txt" "$shop/image/x.png" > /dev/null

rules=$(sed -n '/^  ```nginx$/,/^  ```$/p' docs/install.md | sed '1d;$d')
php='location ~ \.php$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; fastcgi_pass 127.0.0.1:9000; }'
# Above the PHP part as the guide says, and below it, for people who miss that
printf 'server { listen 8081; root /shop; index index.php;\n%s\n%s\n}\nserver { listen 8082; root /shop; index index.php;\n%s\n%s\n}\n' "$rules" "$php" "$php" "$rules" > "$work/default.conf"
chmod -R a+rX "$work"

"$run" create --name "$name-php" docker.io/library/php:8.5-fpm-alpine >/dev/null
"$run" cp "$shop" "$name-php:/shop"
"$run" start "$name-php" >/dev/null
"$run" create --name "$name" --network "container:$name-php" docker.io/library/nginx:alpine >/dev/null
"$run" cp "$shop" "$name:/shop"
"$run" cp "$work/default.conf" "$name:/etc/nginx/conf.d/default.conf"
"$run" start "$name" >/dev/null
sleep 2
"$run" exec "$name" nginx -t 2>&1 | grep -q successful || { "$run" logs "$name"; exit 1; }

failed=0

# check ADDRESS STATUS [TEXT]
check() {
	local port answer
	for port in 8081 8082; do
		answer=$("$run" exec "$name" curl -s -w '\n%{http_code}' "http://127.0.0.1:$port$1")
		if [ "${answer##*$'\n'}" = "$2" ] && [[ "$answer" == *"${3:-}"* ]]; then
			echo "  ok    $port $1 $2"
		else
			echo "  FAIL  $port $1: got $(tr '\n' ' ' <<< "${answer: -80}"), expected $2 ${3:-}"
			failed=$((failed + 1))
		fi
	done
}

for address in /system/config/check.html /system/x.php /system/storage/logs/error.log /system/startup.php /fc /cron.php /php.ini /dump.sql /.env /.htaccess.txt /notes.txt /notes.md /old.zip /image/x.php /image/catalog/x.PHP /image/x.svg /image/x.html /image/.htaccess /catalog/view/template/common/home.twig; do
	check "$address" 403
done

check / 200 shop:
check /robots.txt 200 public
check /image/x.png 200 public
check /llms.txt 200 shop:llms.txt
check /sitemap.xml 200 shop:sitemap.xml
check /product/red-shoes 200 shop:product/red-shoes
check /product/red-shoes.md 200 shop:product/red-shoes.md
check "/$(cd "$shop" && find catalog/view -name '*.css' | head -1)" 200
check "/$(cd "$shop" && find catalog/view -name '*.js' | head -1)?v=1" 200

[ $failed = 0 ] && echo "All checks passed." || { echo "$failed checks failed."; exit 1; }
