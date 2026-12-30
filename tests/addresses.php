<?php
// Clean addresses of categories, whichever way an old link names them. Runs after languages.php.

echo "\nAddresses\n";
$clean = value("SELECT value FROM fc_setting WHERE store_id = 0 AND `key` = 'config_seo_url'");
$top = (int)value("SELECT value FROM fc_seo_url WHERE `key` = 'path' AND value NOT LIKE '%\\_%' ORDER BY seo_url_id LIMIT 1");
$other = (int)value("SELECT value FROM fc_seo_url WHERE `key` = 'path' AND value NOT LIKE '%\\_%' AND value <> '" . $top . "' ORDER BY seo_url_id LIMIT 1");
$word = value("SELECT keyword FROM fc_seo_url WHERE `key` = 'path' AND language_id = 1 AND value = '" . $top . "'");

sql('INSERT INTO fc_category SET parent_id = ' . $top . ', status = 1');
$child = (int)value('SELECT MAX(category_id) FROM fc_category');
sql('INSERT INTO fc_category_description SET category_id = ' . $child . ", language_id = 1, name = 'Address test', description = '', meta_title = 'Address test', meta_description = '', meta_keyword = ''");
sql('INSERT INTO fc_category_to_store SET category_id = ' . $child . ', store_id = 0');
sql('INSERT INTO fc_category_path (category_id, path_id, level) VALUES (' . $child . ', ' . $top . ', 0), (' . $child . ', ' . $child . ', 1)');
sql("INSERT INTO fc_seo_url SET store_id = 0, language_id = 1, `key` = 'path', value = '" . $top . '_' . $child . "', keyword = '" . $word . "/address-test', sort_order = 0");
setting('config_seo_url', '1');

/** Where an address ends, with its status code and whether the page is the test category */
$ends = static function (string $query): array {
	$curl = request('product/category&language=en-gb' . $query);
	curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5]);
	$body = (string)curl_exec($curl);

	return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string)parse_url(curl_getinfo($curl, CURLINFO_EFFECTIVE_URL), PHP_URL_PATH), (bool)preg_match('~<h1[^>]*>\s*Address test~', $body)];
};

$page = [200, '/catalog/' . $word . '/address-test', true];
check('a category opens at its address by its full path, by itself and under a wrong parent', [$ends('&path=' . $top . '_' . $child), $ends('&path=' . $child), $ends('&path=' . $other . '_' . $child)], [$page, $page, $page]);
check('no category, or one that is gone, is "not found" and not the folder "catalog"', [array_slice($ends(''), 0, 2), array_slice($ends('&path='), 0, 2), array_slice($ends('&path=999999'), 0, 2)], [[404, '/index.php'], [404, '/index.php'], [404, '/index.php']]);

setting('config_seo_url', $clean);
sql('DELETE FROM fc_category WHERE category_id = ' . $child);

foreach (['category_description', 'category_to_store', 'category_path'] as $table) {
	sql('DELETE FROM fc_' . $table . ' WHERE category_id = ' . $child);
}

sql("DELETE FROM fc_seo_url WHERE `key` = 'path' AND value = '" . $top . '_' . $child . "'");
