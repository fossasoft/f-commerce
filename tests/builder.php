<?php
// Design > Page Builder. Runs after the fixtures in checkout.php and with the login of admin_operations.php.

/** What the editor gets for a page, and what it sends back */
class Editor {
	public array $data;
	public int $version;
	public string $token;

	public function __construct(string $page = 'kind=home&store_id=0', bool $lock = true) {
		preg_match('~<script[^>]*id="pb-data"[^>]*>(.*?)</script>~s', adminRequest('design/page_builder.edit&' . $page . $GLOBALS['session']), $match);

		$this->data = json_decode($match[1] ?? '', true) ?: [];
		$this->version = $this->data['page']['version'] ?? 0;
		$this->token = bin2hex(random_bytes(12));

		if ($lock) {
			$this->post('lock', ['force' => 1]);
		}
	}

	public function route(string $name): string {
		return explode('route=', $this->data['url'][$name] ?? '')[1] ?? '';
	}

	public function post(string $name, array $post = []): array {
		return json_decode(adminRequest($this->route($name), $post + ['token' => $this->token, 'version' => $this->version]), true) ?: [];
	}

	public function get(string $name, string $args = ''): array {
		return json_decode(adminRequest($this->route($name) . $args), true) ?: [];
	}

	public function save(array $blocks, array $settings = []): array {
		$answer = $this->post('save', ['document' => json_encode(['schema' => 1, 'settings' => $settings, 'blocks' => $blocks])]);

		$this->version = $answer['version'] ?? $this->version;

		return $answer;
	}

	public function draft(int $page_id = 0): array {
		return json_decode(value('SELECT draft FROM fc_builder_page WHERE page_id = ' . ($page_id ?: $this->data['page']['page_id'])), true) ?: [];
	}

	/** The preview, with the login of the admin or as somebody else */
	public function preview(string $name = 'preview', ?array $post = null, bool $staff = true): string {
		$route = explode('route=', $this->data['url'][$name])[1];

		return $staff ? adminRequest('', $post, 'http://127.0.0.1/index.php?route=' . $route) : (string)curl_exec(request($route, $post));
	}
}

$page = static fn (string $route = 'common/home', string $jar = ''): string => (string)curl_exec(request($route, null, $jar));
$code = static function (string $route): int {
	$curl = request($route);
	curl_exec($curl);

	return curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
};
// What changes from one visit to the next is not a change of the page
$plain = static fn (string $html): string => (string)preg_replace(['/(token|session|FCSESSID)=[a-zA-Z0-9]+/', '/carousel-banner-\d+|banner-\d+|\bid="[^"]*\d{4,}"/'], '', $html);
$section = static fn (array ...$blocks): array => ['type' => 'section', 'props' => [], 'blocks' => $blocks];
$text = static fn (string $text): array => ['type' => 'heading', 'props' => ['text' => ['en-gb' => $text]]];

echo "\nPage Builder\n";
$home = $page();
check('a shop that did not use it shows nothing of it', [str_contains($home, 'fcb-'), str_contains($home, 'builder.css')], [false, false]);
check('the list opens', str_contains(adminRequest('design/page_builder' . $session), 'Campaign pages'), true);

$editor = new Editor();
check('the editor opens the home page as it is now', [count($editor->data['document']['blocks'] ?? []) > 0, $editor->data['document']['blocks'][0]['blocks'][0]['type'] ?? '', $editor->data['page']['new'] ?? null], [true, 'module', true]);
check('opening it changes nothing in the shop', $plain($page()) === $plain($home), true);

$editor->save([$section($text('First words'))]);
check('a draft is not shown to visitors', str_contains($page(), 'First words'), false);
check('the preview shows it to staff', str_contains($editor->preview(), 'First words'), true);
check('the preview address is worth nothing without the login', str_contains($editor->preview('preview', null, false), 'First words'), false);
check('and neither is the one the editor draws with', $editor->preview('render', ['document' => '{"blocks":[]}'], false), '{"error":"login"}');

$answer = $editor->post('publish');
$new = $page();
check('publishing shows it', [isset($answer['success']), str_contains($new, 'First words'), str_contains($new, 'builder.css')], [true, true, true]);
check('without a trace of the editor', (bool)preg_match('/data-fcb|fcb-note|fcb-empty|page_builder/', $new), false);
check('one main heading', substr_count($new, '<h1'), 1);
check('an address to an old version of the editor is refused', isset($editor->post('publish', ['version' => 1])['error']), true);

echo "\nBad input\n";
$evil = '"><script>alert(1)</script><img src=x onerror=alert(1)>\'';
$props = [];

foreach ($editor->data['blocks'] as $type => $block) {
	foreach ($block['fields'] as $name => $field) {
		$props[$type][$name] = match (true) {
			$field['type'] === 'items' => [array_map(static fn (array $item): mixed => $item['type'] === 'link' ? ['kind' => 'url', 'url' => "java\nscript:alert(1)//" . $evil] : (!empty($item['translate']) ? ['en-gb' => 'x' . $evil . '<a href="javascript:alert(1)" onclick="alert(1)">y</a>'] : $evil), $field['fields'])],
			$field['type'] === 'link' => ['kind' => 'url', 'url' => 'javascript:alert(1)' . $evil],
			!empty($field['translate']) => ['en-gb' => 'x' . $evil . '<svg/onload=alert(1)><a href="&#106;avascript:alert(1)">y</a><p onclick="alert(1)" style="x:y">z', 'en-gb"><script>' => 'x'],
			$field['type'] === 'ids' => [[1], '1 OR 1=1', -5, 40],
			default => $evil
		};
	}
}

$bad = [];

foreach (array_keys($props) as $type) {
	$block = ['id' => 'x"onload="alert(1)', 'type' => $type, 'props' => $props[$type], 'set' => ['anchor' => $evil, 'class' => 'a"onclick=alert(1) b', 'hide' => [$evil, 'phone'], 'languages' => [$evil]], 'blocks' => $type === 'columns' ? [['type' => 'column', 'blocks' => []]] : []];
	$bad[] = $type === 'section' ? $block : ($type === 'column' ? $section(['type' => 'columns', 'blocks' => [$block]]) : $section($block));
}

$bad[] = $section(['type' => 'extension/no_such_block', 'props' => ['html' => $evil]], ['type' => '../../evil', 'props' => []], ['type' => ['a'], 'props' => 'x'], ['type' => 'module', 'props' => ['code' => '../../../config']]);
$answer = $editor->save($bad);
check('a page of bad settings is cleaned and saved', isset($answer['version']), true);
$editor->post('publish');
$unsafe = static function (string $html): array {
	$dom = new DOMDocument();
	@$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
	$found = [];

	foreach ((new DOMXPath($dom))->query('//*[contains(concat(" ", @class, " "), " fcb-blocks ")]//*') as $node) {
		if (in_array($node->nodeName, ['script', 'iframe', 'object', 'embed', 'style', 'base', 'meta', 'link'], true)) {
			$found[] = $node->nodeName;
		}

		foreach ($node->attributes as $attribute) {
			if (str_starts_with(strtolower($attribute->nodeName), 'on') || preg_match('/^\s*(javascript|data|vbscript):/i', $attribute->nodeValue)) {
				$found[] = $node->nodeName . ' ' . $attribute->nodeName;
			}
		}
	}

	return $found;
};
$html = $page();
check('nothing in it runs in the shop', [$unsafe($html), str_contains($html, 'fcb-heading')], [[], true]);
$html = $editor->preview();
check('nor in the preview', [$unsafe($html), str_contains($html, 'fcb-heading')], [[], true]);
$answer = json_decode($editor->preview('render', ['document' => json_encode(['blocks' => $bad])]), true);
check('nor in what the editor draws', $unsafe('<div class="fcb-blocks">' . implode('', $answer['html'] ?? ['<script>']) . '</div>'), []);
check('a document that is none is refused', [isset($editor->post('save', ['document' => 'nonsense'])['error']), isset($editor->post('save', ['document' => '{"blocks":"x"}'])['error'])], [true, true]);

$deep = $text('deep');

for ($i = 0; $i < 10; $i++) {
	$deep = ['type' => 'box', 'props' => [], 'blocks' => [$deep]];
}

check('too many, too deep and too large pages are refused', [
	str_contains($editor->save([$section(...array_fill(0, 250, $text('x')))])['error'] ?? '', '250'),
	isset($editor->save([$section($deep)])['error']),
	isset($editor->save([$section(...array_fill(0, 249, ['type' => 'text', 'props' => ['text' => ['en-gb' => str_repeat('ab cd ', 900)]]]))])['error'])
], [true, true, true]);

check('a page has one row, also when two people open it for the first time at once', (static function (): string {
	sql("INSERT IGNORE INTO fc_builder_page SET kind = 'home', target_id = '0', store_id = '0', draft = '{}', date_added = NOW(), date_modified = NOW()");

	return value("SELECT COUNT(*) FROM fc_builder_page WHERE kind = 'home' AND store_id = 0");
})(), '1');

echo "\nLanguages, lists and the old page\n";
$other = ['type' => 'heading', 'props' => ['text' => ['el-gr' => 'Μόνο ελληνικά', 'en-gb' => 'Only Greek']], 'set' => ['languages' => ['el-gr']]];
$empty = ['type' => 'products', 'props' => ['source' => 'chosen', 'products' => []]];
$editor->save([$section($other, $text('For all')), $section($text('Above nothing'), $empty), $section(['type' => 'products', 'props' => ['source' => 'chosen', 'products' => [PRODUCT, 999999]]])]);
$editor->post('publish');
$html = $page();
check('a block for another language is left out', [str_contains($html, 'Only Greek'), str_contains($html, 'For all')], [false, true]);
check('so is a heading above an empty list', str_contains($html, 'Above nothing'), false);
check('chosen products are shown, a deleted one is not missed', [substr_count($html, 'class="product-thumb'), str_contains($html, 'product_id=' . PRODUCT)], [1, true]);
check('the FAQ of a page is known to search engines', (static function () use ($editor, $section, $page): bool {
	$editor->save([$section(['type' => 'faq', 'props' => ['items' => array_map(static fn (int $i): array => ['question' => ['en-gb' => 'Is this question ' . $i . '?'], 'answer' => ['en-gb' => '<p>Yes, this is the answer to it.</p>']], [1, 2])]])]);
	$editor->post('publish');

	return str_contains($page(), 'FAQPage');
})(), true);

$editor->post('unpublish');
check('one click brings the old page back', $plain($page()) === $plain($home), true);

echo "\nDates, versions and two editors\n";
$editor->save([$section($text('From a date on'))]);
check('a date in the past is refused', isset($editor->post('publish', ['date' => '2020-01-01T10:00'])['error']), true);
$answer = $editor->post('publish', ['date' => date('Y-m-d\TH:i', time() + 86400)]);
check('a date is taken', isset($answer['scheduled']), true);
check('until then nothing changes', str_contains($page(), 'From a date on'), false);
check('the editor shows the date', (new Editor('kind=home&store_id=0', false))->data['page']['scheduled'] !== '', true);
$editor->save([$section($text('Later work'))]);
sql("UPDATE fc_builder_page SET date_publish = '2020-01-01 00:00:00' WHERE kind = 'home'");
$pages = together(array_map(static fn (): CurlHandle => request('common/home'), range(1, 5)));
check('then every visitor sees what was published, not the later work', [count(array_filter($pages, static fn (string $html): bool => str_contains($html, 'From a date on'))), str_contains(implode('', $pages), 'Later work')], [5, false]);

$second = new Editor();
$answer = $editor->save([$section($text('Too late'))]);
check('an editor whose page was taken over cannot save', [isset($answer['lost']), isset($answer['version'])], [true, false]);
check('but the work is kept', value("SELECT COUNT(*) FROM fc_builder_revision WHERE type = 'kept' AND document LIKE '%Too late%'"), '1');
$editor->save([$section($text('TOO LATE'))]);
check('also when only capitals changed', value("SELECT COUNT(*) FROM fc_builder_revision WHERE type = 'kept' AND CAST(document AS BINARY) LIKE CAST('%TOO LATE%' AS BINARY)"), '1');
$second->save([$section($text('Work of the second'))]);
$revisions = value('SELECT COUNT(*) FROM fc_builder_revision');
$answer = $editor->post('publish');
check('nobody publishes a draft they did not see', [isset($answer['error']), str_contains($page(), 'Work of the second'), value('SELECT COUNT(*) FROM fc_builder_revision')], [true, false, $revisions]);
$page_id = (int)$second->data['page']['page_id'];
$published = value('SELECT published_id FROM fc_builder_page WHERE page_id = ' . $page_id);

for ($i = 0; $i < 55; $i++) {
	sql("INSERT INTO fc_builder_revision SET page_id = " . $page_id . ", type = 'auto', username = 'x', document = '{}', date_added = NOW()");
}

sql("UPDATE fc_builder_revision SET date_added = '2020-01-01' WHERE page_id = " . $page_id);
$second->save([$section($text('One more'))]);
check('50 versions stay, and the one visitors see', [(int)value('SELECT COUNT(*) FROM fc_builder_revision WHERE page_id = ' . $page_id), value('SELECT COUNT(*) FROM fc_builder_revision WHERE revision_id = ' . $published)], [51, '1']);
check('visitors still see it', str_contains($page(), 'From a date on'), true);
$second->post('unpublish');

echo "\nCampaign pages, rights and blocks of extensions\n";
$answer = json_decode(adminRequest('design/page_builder.add' . $session, ['name' => 'Summer & sun', 'design' => 'campaign']), true);
preg_match('/target_id=(\d+)/', $answer['redirect'] ?? '', $match);
$information_id = (int)($match[1] ?? 0);
check('a campaign page is made', [$information_id > 0, value("SELECT keyword FROM fc_seo_url WHERE `key` = 'information_id' AND `value` = '" . $information_id . "'")], [true, 'summer-sun']);
$route = 'information/information&information_id=' . $information_id;
check('nobody finds it yet', $code($route), 404);
$campaign = new Editor('kind=information&target_id=' . $information_id);
$campaign->post('publish');
check('published it is there', [$code($route), str_contains($page($route), 'Your offer in a few words')], [200, true]);
check('and no menu lists it', str_contains($page(), 'Summer &amp; sun'), false);
$campaign->post('unpublish');
check('taken offline it is gone, and the work is there', [$code($route), str_contains(json_encode($campaign->draft()), 'Your offer in a few words')], [404, true]);
$campaign->post('publish', ['date' => date('Y-m-d\\TH:i', time() + 86400)]);
$campaign->post('cancel');
sql("UPDATE fc_builder_page SET date_publish = '2020-01-01 00:00:00' WHERE page_id = " . (int)$campaign->data['page']['page_id']);
check('without its date it stays offline', $code($route), 404);
$campaign->post('publish');
sql("INSERT INTO fc_setting SET store_id = 7, code = 'config', `key` = 'config_checkout_id', value = '" . $information_id . "', serialized = 0");
check('the terms of another store cannot be deleted', [isset(json_decode(adminRequest('design/page_builder.delete&page_id=' . $campaign->data['page']['page_id'] . $session, []), true)['error']), $code($route)], [true, 200]);
sql("DELETE FROM fc_setting WHERE store_id = 7");
adminRequest('design/page_builder.delete&page_id=' . $campaign->data['page']['page_id'] . $session, []);
check('deleted it is gone', [$code($route), value('SELECT COUNT(*) FROM fc_builder_revision WHERE page_id = ' . (int)$campaign->data['page']['page_id'])], [404, '0']);

$about = new Editor('kind=information&target_id=' . value('SELECT MIN(information_id) FROM fc_information'));
check('an information page starts with its own text', array_column(array_merge(...array_column($about->data['document']['blocks'], 'blocks')), 'type'), ['content']);

$permission = value('SELECT permission FROM fc_user_group WHERE user_group_id = 1');
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string(json_encode(['access' => json_decode($permission, true)['access'], 'modify' => array_values(array_diff(json_decode($permission, true)['modify'], ['design/page_publish']))])) . "' WHERE user_group_id = 1");
$third = new Editor();
check('who may not publish can save', [isset($third->save([$section($text('For approval'))])['version']), isset($third->post('publish')['error'])], [true, true]);
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string($permission) . "' WHERE user_group_id = 1");

$extension = '/var/www/html/extension/fctest';
@mkdir($extension . '/builder', 0777, true);
@mkdir($extension . '/catalog/view/template/builder', 0777, true);
sql("INSERT INTO fc_extension SET extension = 'fctest', type = 'module', code = 'fctest'");
file_put_contents($extension . '/catalog/view/template/builder/hello.twig', '<div class="hello">{{ text }}|{{ note }}</div>');
$third->save([$section(['type' => 'fctest/hello', 'props' => ['text' => ['en-gb' => '<b onclick="x()">Hi</b><script>x()</script>'], 'note' => '<i>']]), $section($text('After it'))]);
$third->post('publish');
$third->save([$section(['type' => 'fctest/frame', 'blocks' => [$text('In a frame')]]), $section(['type' => 'fctest/hello', 'props' => ['text' => ['en-gb' => '<b onclick="x()">Hi</b><script>x()</script>'], 'note' => '<i>']]), $section($text('After it'))]);
$third->post('publish');
check('what is in such a block stays in the page, and is not shown', [str_contains(json_encode($third->draft()), 'In a frame'), str_contains($page(), 'In a frame')], [true, false]);
check('a block of an extension that is not there is left out', [str_contains($page(), 'class="hello"'), str_contains($page(), 'After it')], [false, true]);
file_put_contents($extension . '/builder/hello.php', "<?php\nreturn ['name' => 'Hello', 'fields' => ['text' => ['type' => 'rich', 'translate' => true], 'note' => ['type' => 'line']]];\n");
check('with the extension it is back, and clean', str_contains($page(), '<div class="hello"><p><strong>Hi</strong></p>|&lt;i&gt;</div>') || str_contains($page(), '<div class="hello"><strong>Hi</strong>|&lt;i&gt;</div>'), true);
check('the editor offers it', isset((new Editor())->data['blocks']['fctest/hello']), true);
sql("DELETE FROM fc_extension WHERE extension = 'fctest'");
check('without it in Extensions the block is gone', str_contains($page(), 'class="hello"'), false);
sql("INSERT INTO fc_extension_install SET name = 'Test', description = '', code = 'fctest', version = '1.0', author = '', link = '', status = '1', date_added = NOW()");
check('a package with nothing but blocks works too', [str_contains($page(), 'class="hello"'), isset((new Editor())->data['blocks']['fctest/hello'])], [true, true]);
exec('rm -rf ' . escapeshellarg($extension));
sql("DELETE FROM fc_extension_install WHERE code = 'fctest'");
(new Editor())->post('unpublish');

echo "\nThe upgrade\n";
$builder_upgrade = require DIR_SYSTEM . 'upgrade/3.0.0.php';
$state = static fn (): array => [(int)value("SELECT COUNT(*) FROM fc_cron WHERE code = 'builder'"), substr_count(value('SELECT GROUP_CONCAT(permission) FROM fc_user_group'), 'page_builder'), substr_count(value('SELECT GROUP_CONCAT(permission) FROM fc_user_group'), 'page_publish')];
$before = $state();
$builder_upgrade($registry);
check('on a new shop it changes nothing', [$state(), $before], [[1, 2, 2], [1, 2, 2]]);
sql("DELETE FROM fc_cron WHERE code = 'builder'");
sql("UPDATE fc_user_group SET permission = REPLACE(REPLACE(permission, '\"design\\\\/page_builder\",', ''), '\"design\\\\/page_publish\",', '') WHERE user_group_id = 1");
$old = $state();
$builder_upgrade($registry);
$builder_upgrade($registry);
check('an older shop gets the task and the rights once', [$old, $state()], [[0, 0, 0], [1, 2, 2]]);
$permission = value('SELECT permission FROM fc_user_group WHERE user_group_id = 1');
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string(json_encode(['access' => json_decode($permission, true)['access'], 'modify' => array_values(array_diff(json_decode($permission, true)['modify'], ['design/page_publish']))])) . "' WHERE user_group_id = 1");
$builder_upgrade($registry);
check('a right that was taken away does not come back', $state(), [1, 2, 1]);
sql("UPDATE fc_user_group SET permission = '" . $db->real_escape_string($permission) . "' WHERE user_group_id = 1");

$errors = array_filter(is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [], static fn (string $line): bool => (bool)preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)|Page Builder: block/', $line));
check('no PHP warnings and no failed blocks in the log', array_slice(array_values(array_unique($errors)), 0, 5), []);
