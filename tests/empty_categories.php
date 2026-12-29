<?php
// Empty categories stay out of search engines until they have a product. Runs after addresses.php.

echo "\nEmpty categories\n";
$had = value("SELECT value FROM fc_setting WHERE store_id = 0 AND `key` = 'seo_noindex_empty'");
$made = [];

/** A category of the test, below another one or by itself */
$make = static function (string $name, int $parent = 0) use (&$made): int {
	sql('INSERT INTO fc_category SET parent_id = ' . $parent . ', status = 1');
	$id = (int)value('SELECT MAX(category_id) FROM fc_category');
	sql('INSERT INTO fc_category_description SET category_id = ' . $id . ", language_id = 1, name = '" . $name . "', description = '', meta_title = '" . $name . "', meta_description = '', meta_keyword = ''");
	sql('INSERT INTO fc_category_to_store SET category_id = ' . $id . ', store_id = 0');
	sql('INSERT INTO fc_category_path (category_id, path_id, level) VALUES ' . ($parent ? '(' . $id . ', ' . $parent . ', 0), ' : '') . '(' . $id . ', ' . $id . ', ' . ($parent ? 1 : 0) . ')');

	return $made[] = $id;
};

$parent = $make('Empty test parent');
$child = $make('Empty test child', $parent);
$other = $make('Empty test other');

$body = static fn (string $route): string => (string)curl_exec(request($route));
/** For the parent, the child and the other one: may search engines keep the page? */
$pages = static fn (): array => array_map(static fn (string $path): string => preg_match('~<meta name="robots" content="(noindex|index)~', $body('product/category&language=en-gb&path=' . $path), $match) ? $match[1] : 'none', [(string)$parent, $parent . '_' . $child, (string)$other]);
/** The same three in the sitemap and in llms.txt */
$listed = static function () use ($body, $parent, $child, $other): array {
	$xml = html_entity_decode($body('seo/sitemap.part&type=category&page=1'));
	$text = $body('seo/llms');

	return [
		array_map(static fn (string $path): bool => (bool)preg_match('~path=' . $path . '</loc>~', $xml), [(string)$parent, $parent . '_' . $child, (string)$other]),
		array_map(static fn (string $name): bool => str_contains($text, $name), ['Empty test parent', 'Empty test child', 'Empty test other'])
	];
};

$clean = value("SELECT value FROM fc_setting WHERE store_id = 0 AND `key` = 'config_seo_url'");
setting('config_seo_url', '0');

check('a new shop has the setting on', $had, '1');
check('empty categories ask search engines to skip them', $pages(), ['noindex', 'noindex', 'noindex']);
check('they are not in the sitemap or llms.txt', $listed(), [[false, false, false], [false, false, false]]);

$curl = request('product/category&language=en-gb&path=' . $other);
curl_exec($curl);
check('visitors still see them', curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 200);

sql('INSERT INTO fc_product_to_category SET product_id = ' . PRODUCT . ', category_id = ' . $child);
check('a product brings back its category and the one above it', [$pages(), $listed()], [['index', 'index', 'noindex'], [[true, true, false], [true, true, false]]]);

$status = value('SELECT status FROM fc_product WHERE product_id = ' . PRODUCT);
sql('UPDATE fc_product SET status = 0 WHERE product_id = ' . PRODUCT);
check('a product that is off does not count', $pages(), ['noindex', 'noindex', 'noindex']);
sql('UPDATE fc_product SET status = ' . (int)$status . ' WHERE product_id = ' . PRODUCT);

setting('seo_noindex_empty', '0');
check('with the setting off, empty categories are normal pages', [$pages(), $listed()], [['index', 'index', 'index'], [[true, true, true], [true, true, true]]]);

setting('seo_noindex_empty', $had);
setting('config_seo_url', $clean);
sql('DELETE FROM fc_product_to_category WHERE category_id IN (' . implode(',', $made) . ')');

foreach (['category', 'category_description', 'category_to_store', 'category_path'] as $table) {
	sql('DELETE FROM fc_' . $table . ' WHERE category_id IN (' . implode(',', $made) . ')');
}
