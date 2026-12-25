<?php
namespace Fcommerce\Admin\Model\Design;

use Fcommerce\System\Library\Builder\Blocks;
use Fcommerce\System\Library\Builder\Document;

/**
 * Class Page Builder
 *
 * Can be loaded using $this->load->model('design/page_builder');
 *
 * A page has one draft, which saves itself while somebody works on it, and versions that are never changed. The shop shows
 * the version that published_id names.
 *
 * @package Fcommerce\Admin\Model\Design
 */
class PageBuilder extends \Fcommerce\System\Engine\Model {
	/**
	 * How many older versions a page keeps
	 */
	private const VERSIONS = 50;
	/**
	 * Seconds after which somebody who no longer answers does not hold the page any more
	 */
	private const LOCK = 90;
	/**
	 * Whether visitors see a page now, and since when: also from its date on, before the first visitor came. As in the shop.
	 */
	private const LIVE = "(`bp`.`status` = '1' OR (`bp`.`scheduled_id` > '0' AND `bp`.`date_publish` <= NOW()))";
	private const SINCE = "IF(`bp`.`status` = '1', `bt`.`date_live`, `bp`.`date_publish`)";
	/**
	 * @var ?Blocks
	 */
	private ?Blocks $blocks = null;
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $samples = [];

	/**
	 * Get Blocks
	 *
	 * @return Blocks the blocks of f-commerce and of the installed extensions
	 */
	public function getBlocks(): Blocks {
		// A package can have nothing but blocks, so packages count too
		return $this->blocks ??= new Blocks(array_column($this->db->query("SELECT `extension` FROM `" . DB_PREFIX . "extension` UNION SELECT `code` FROM `" . DB_PREFIX . "extension_install` WHERE `status` = '1'")->rows, 'extension'));
	}

	/**
	 * Get Page
	 *
	 * @param int $page_id
	 *
	 * @return array<string, mixed>
	 */
	public function getPage(int $page_id): array {
		return $this->db->query("SELECT *, (`scheduled_id` > 0 AND `date_publish` <= NOW()) AS `due` FROM `" . DB_PREFIX . "builder_page` WHERE `page_id` = '" . $page_id . "'")->row;
	}

	/**
	 * Get Page By Target
	 *
	 * @param string $kind
	 * @param int    $target_id
	 * @param int    $store_id
	 *
	 * @return array<string, mixed>
	 */
	public function getPageByTarget(string $kind, int $target_id = 0, int $store_id = 0): array {
		return $this->db->query("SELECT *, (`scheduled_id` > 0 AND `date_publish` <= NOW()) AS `due` FROM `" . DB_PREFIX . "builder_page` WHERE `kind` = '" . $this->db->escape($kind) . "' AND `target_id` = '" . $target_id . "' AND `store_id` = '" . $store_id . "'")->row;
	}

	/**
	 * Get Pages
	 *
	 * @return array<string, array<string, mixed>> what was opened in the Page Builder so far, by kind-target-store
	 */
	public function getPages(): array {
		$pages = [];

		foreach ($this->db->query("SELECT `bp`.`page_id`, `bp`.`kind`, `bp`.`target_id`, `bp`.`store_id`, `bp`.`landing`, `bp`.`status`, `bp`.`scheduled_id`, `bp`.`date_publish`, `bp`.`date_modified`, (`bp`.`scheduled_id` > 0 AND `bp`.`date_publish` <= NOW()) AS `due`, (`br`.`document` IS NOT NULL AND CAST(`br`.`document` AS BINARY) = CAST(`bp`.`draft` AS BINARY)) AS `same`, IF(`bp`.`lock_date` > DATE_SUB(NOW(), INTERVAL " . self::LOCK . " SECOND), `bp`.`lock_name`, '') AS `editor` FROM `" . DB_PREFIX . "builder_page` `bp` LEFT JOIN `" . DB_PREFIX . "builder_revision` `br` ON (`br`.`revision_id` = `bp`.`published_id`)")->rows as $row) {
			$pages[$row['kind'] . '-' . $row['target_id'] . '-' . $row['store_id']] = $row;
		}

		return $pages;
	}

	/**
	 * Add Page
	 *
	 * @param string               $kind
	 * @param int                  $target_id
	 * @param int                  $store_id
	 * @param array<string, mixed> $document
	 * @param bool                 $landing a campaign page, which exists only in the Page Builder
	 *
	 * @return int page ID, also when somebody else opened the same page for the first time a moment ago
	 */
	public function addPage(string $kind, int $target_id, int $store_id, array $document, bool $landing = false): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "builder_page` SET `kind` = '" . $this->db->escape($kind) . "', `target_id` = '" . $target_id . "', `store_id` = '" . $store_id . "', `landing` = '" . (int)$landing . "', `status` = '0', `draft` = '" . $this->db->escape(Document::encode($document)) . "', `version` = '1', `date_added` = NOW(), `date_modified` = NOW() ON DUPLICATE KEY UPDATE `page_id` = LAST_INSERT_ID(`page_id`)");

		return $this->db->getLastId();
	}

	/**
	 * Delete Page
	 *
	 * @param int $page_id
	 *
	 * @return void
	 */
	public function deletePage(int $page_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_page` WHERE `page_id` = '" . $page_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "'");
	}

	/**
	 * Delete Page By Target
	 *
	 * @param string $kind
	 * @param int    $target_id
	 *
	 * @return void
	 */
	public function deletePageByTarget(string $kind, int $target_id): void {
		foreach ($this->db->query("SELECT `page_id` FROM `" . DB_PREFIX . "builder_page` WHERE `kind` = '" . $this->db->escape($kind) . "' AND `target_id` = '" . $target_id . "'")->rows as $row) {
			$this->deletePage((int)$row['page_id']);
		}
	}

	/**
	 * Get Templates
	 *
	 * @param string $type product
	 *
	 * @return array<int, array<string, mixed>> with "targets": what each is used for
	 */
	public function getTemplates(string $type): array {
		$templates = array_map(static fn (array $row): array => $row + ['targets' => ['all' => [], 'category' => [], 'product' => []]], array_column($this->db->query("SELECT * FROM `" . DB_PREFIX . "builder_template` WHERE `type` = '" . $this->db->escape($type) . "' ORDER BY `name`, `template_id`")->rows, null, 'template_id'));

		foreach ($templates ? $this->db->query("SELECT * FROM `" . DB_PREFIX . "builder_assignment` WHERE `template_id` IN (" . implode(',', array_keys($templates)) . ") ORDER BY `target_id`")->rows : [] as $row) {
			$templates[$row['template_id']]['targets'][$row['scope']][] = (int)$row['target_id'];
		}

		return $templates;
	}

	/**
	 * Get Template
	 *
	 * @param string $type
	 * @param int    $template_id
	 *
	 * @return array<string, mixed>
	 */
	public function getTemplate(string $type, int $template_id): array {
		return $this->getTemplates($type)[$template_id] ?? [];
	}

	/**
	 * Add Template
	 *
	 * @param string               $type
	 * @param array<string, mixed> $data     name, store_id and targets
	 * @param array<string, mixed> $document
	 *
	 * @return int template ID
	 */
	public function addTemplate(string $type, array $data, array $document): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "builder_template` SET `type` = '" . $this->db->escape($type) . "', `name` = '" . $this->db->escape($data['name']) . "', `store_id` = '" . (int)$data['store_id'] . "', `date_added` = NOW()");

		$template_id = $this->db->getLastId();

		$this->addAssignments($template_id, $data['targets']);
		$this->addPage($type, $template_id, 0, $document);

		return $template_id;
	}

	/**
	 * Edit Template
	 *
	 * @param int                  $template_id
	 * @param array<string, mixed> $data        name, store_id and targets
	 * @param bool                 $publisher   whether this user may change what visitors see
	 *
	 * @return bool false when visitors see the page, or will from a date on, and this user may not change for which products
	 */
	public function editTemplate(int $template_id, array $data, bool $publisher = true): bool {
		$type = $this->db->query("SELECT `type` FROM `" . DB_PREFIX . "builder_template` WHERE `template_id` = '" . $template_id . "'")->row['type'] ?? '';

		$page_info = $type ? $this->getPageByTarget($type, $template_id) : [];

		// Nobody publishes the page while its products change
		return $page_info && $this->locked((int)$page_info['page_id'], function (array $page_info) use ($template_id, $data, $publisher, $type): bool {
			$old = $this->getTemplate($type, $template_id);

			if (!$old) {
				return false;
			}

			$changed = $old['targets'] != $data['targets'] || (int)$old['store_id'] !== (int)$data['store_id'];

			if ($changed && !$publisher && ($page_info['status'] || $page_info['scheduled_id'])) {
				return false;
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "builder_template` SET `name` = '" . $this->db->escape($data['name']) . "', `store_id` = '" . (int)$data['store_id'] . "' WHERE `template_id` = '" . $template_id . "'");

			// Used for something else from now on: there it is the last one
			if ($changed) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_assignment` WHERE `template_id` = '" . $template_id . "'");

				$this->addAssignments($template_id, $data['targets']);

				$this->db->query("UPDATE `" . DB_PREFIX . "builder_template` SET `date_live` = NOW() WHERE `template_id` = '" . $template_id . "' AND `date_live` IS NOT NULL");
			}

			return true;
		});
	}

	/**
	 * Get State
	 *
	 * @param array<string, mixed> $template_info
	 *
	 * @return string changes with the store and the products of a template
	 */
	public function getState(array $template_info): string {
		return md5(json_encode([(int)$template_info['store_id'], $template_info['targets']]));
	}

	/**
	 * @param int                            $template_id
	 * @param array<string, array<int, int>> $targets
	 *
	 * @return void
	 */
	private function addAssignments(int $template_id, array $targets): void {
		foreach ($targets as $scope => $ids) {
			foreach ($ids as $id) {
				$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "builder_assignment` SET `template_id` = '" . $template_id . "', `scope` = '" . $this->db->escape($scope) . "', `target_id` = '" . (int)$id . "'");
			}
		}
	}

	/**
	 * Delete Template
	 *
	 * @param string $type
	 * @param int    $template_id
	 *
	 * @return void
	 */
	public function deleteTemplate(string $type, int $template_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_assignment` WHERE `template_id` = '" . $template_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_template` WHERE `template_id` = '" . $template_id . "' AND `type` = '" . $this->db->escape($type) . "'");

		$this->deletePageByTarget($type, $template_id);
	}

	/**
	 * Get Templates By Target
	 *
	 * @param string $type
	 * @param string $scope     category or product
	 * @param int    $target_id
	 *
	 * @return array<int, array<string, mixed>> the pages made for just this product or category, first those that visitors see
	 */
	public function getTemplatesByTarget(string $type, string $scope, int $target_id): array {
		return $this->db->query("SELECT `bt`.`template_id`, `bt`.`name`, `bt`.`store_id`, " . self::LIVE . " AS `live` FROM `" . DB_PREFIX . "builder_assignment` `ba` INNER JOIN `" . DB_PREFIX . "builder_template` `bt` ON (`bt`.`template_id` = `ba`.`template_id`) INNER JOIN `" . DB_PREFIX . "builder_page` `bp` ON (`bp`.`kind` = `bt`.`type` AND `bp`.`target_id` = `bt`.`template_id`) WHERE `ba`.`scope` = '" . $this->db->escape($scope) . "' AND `ba`.`target_id` = '" . $target_id . "' AND `bt`.`type` = '" . $this->db->escape($type) . "' ORDER BY `live` DESC, `bt`.`store_id` DESC, " . self::SINCE . " DESC, `bt`.`template_id` DESC")->rows;
	}

	/**
	 * Delete Assignments
	 *
	 * @param string $scope     product or category
	 * @param int    $target_id
	 *
	 * @return void
	 */
	public function deleteAssignments(string $scope, int $target_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_assignment` WHERE `scope` = '" . $this->db->escape($scope) . "' AND `target_id` = '" . $target_id . "'");
	}

	/**
	 * Get Rivals
	 *
	 * Other templates that visitors see now and that are for the same products or categories, in the same store or in all
	 *
	 * @param array<string, mixed> $template_info
	 *
	 * @return array<int, array{template_id: int, name: string, store_id: int, since: ?string, targets: int}> as the shop looks at them, and how many products and categories they share
	 */
	public function getRivals(array $template_info): array {
		$store_id = (int)$template_info['store_id'];

		return $this->db->query("SELECT `bt`.`template_id`, `bt`.`name`, `bt`.`store_id`, " . self::SINCE . " AS `since`, COUNT(*) AS `targets` FROM `" . DB_PREFIX . "builder_assignment` `own` INNER JOIN `" . DB_PREFIX . "builder_assignment` `ba` ON (`ba`.`scope` = `own`.`scope` AND `ba`.`target_id` = `own`.`target_id` AND `ba`.`template_id` != `own`.`template_id`) INNER JOIN `" . DB_PREFIX . "builder_template` `bt` ON (`bt`.`template_id` = `ba`.`template_id`) INNER JOIN `" . DB_PREFIX . "builder_page` `bp` ON (`bp`.`kind` = `bt`.`type` AND `bp`.`target_id` = `bt`.`template_id`) WHERE `own`.`template_id` = '" . (int)$template_info['template_id'] . "' AND `bt`.`type` = '" . $this->db->escape($template_info['type']) . "'" . ($store_id < 0 ? "" : " AND `bt`.`store_id` IN (-1, " . $store_id . ")") . " AND " . self::LIVE . " GROUP BY `bt`.`template_id`, `bt`.`name`, `bt`.`store_id`, `since` ORDER BY `bt`.`store_id` DESC, `since` DESC, `bt`.`template_id` DESC")->rows;
	}

	/**
	 * Get Sample
	 *
	 * A product to show a template with
	 *
	 * @param array<string, mixed> $template_info
	 * @param int                  $store_id
	 * @param int                  $product_id   this one, when visitors of the store can see it
	 * @param bool                 $options      rather one with something to choose: it shows most of the page
	 *
	 * @return array{product_id: int, name: string, match: bool}|array{} match: the template is for this one
	 */
	public function getSample(array $template_info, int $store_id, int $product_id = 0, bool $options = false): array {
		$targets = $template_info['targets'];
		$where = [];

		if ($product_id) {
			$where[] = "`p`.`product_id` = '" . $product_id . "'";
		}

		if ($targets['product']) {
			$where[] = "`p`.`product_id` IN (" . implode(',', $targets['product']) . ")";
		}

		if ($targets['category']) {
			$where[] = "`p`.`product_id` IN (SELECT `p2c`.`product_id` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `cp`.`path_id` IN (" . implode(',', $targets['category']) . "))";
		}

		$where[] = "";

		foreach ($where as $condition) {
			$key = $store_id . '-' . (int)$options . '-' . $condition;

			if (!isset($this->samples[$key])) {
				$this->samples[$key] = [];

				// The newest one with a picture. Each question stops at the first product, also in a large catalog.
				foreach (array_filter([$options ? " AND `p`.`image` != '' AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_option` `po` WHERE `po`.`product_id` = `p`.`product_id`)" : "", " AND `p`.`image` != ''", " "]) as $better) {
					$product_info = $this->db->query("SELECT `p`.`product_id`, `pd`.`name` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p2s`.`product_id` = `p`.`product_id` AND `p2s`.`store_id` = '" . $store_id . "') INNER JOIN `" . DB_PREFIX . "product_description` `pd` ON (`pd`.`product_id` = `p`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `p`.`status` = '1' AND `p`.`date_available` <= NOW()" . ($condition ? " AND " . $condition : "") . $better . " ORDER BY `p`.`product_id` DESC LIMIT 1")->row;

					if ($product_info) {
						$this->samples[$key] = ['product_id' => (int)$product_info['product_id'], 'name' => html_entity_decode($product_info['name'], ENT_QUOTES, 'UTF-8')];

						break;
					}
				}
			}

			if ($this->samples[$key]) {
				return $this->samples[$key] + ['match' => $condition !== '' || $targets['all'] || (!$targets['product'] && !$targets['category'])];
			}
		}

		return [];
	}

	/**
	 * Delete Pages By Store ID
	 *
	 * @param int $store_id
	 *
	 * @return void
	 */
	public function deletePagesByStoreId(int $store_id): void {
		foreach ($store_id ? $this->db->query("SELECT `template_id`, `type` FROM `" . DB_PREFIX . "builder_template` WHERE `store_id` = '" . $store_id . "'")->rows : [] as $row) {
			$this->deleteTemplate($row['type'], (int)$row['template_id']);
		}

		foreach ($store_id ? $this->db->query("SELECT `page_id` FROM `" . DB_PREFIX . "builder_page` WHERE `store_id` = '" . $store_id . "'")->rows : [] as $row) {
			$this->deletePage((int)$row['page_id']);
		}
	}

	/**
	 * Get Start
	 *
	 * The page as the shop shows it now, as a first draft: its modules, and between them its text when it is an information
	 * page, or the parts of the product page
	 *
	 * @param string                           $kind
	 * @param int                              $target_id
	 * @param int                              $store_id
	 * @param array<int, array<string, mixed>> $middle    sections for a product
	 *
	 * @return array<string, mixed> document
	 */
	public function getStart(string $kind, int $target_id, int $store_id, array $middle = []): array {
		$layout_id = 0;

		if ($kind === 'information') {
			$layout_id = (int)($this->db->query("SELECT `layout_id` FROM `" . DB_PREFIX . "information_to_layout` WHERE `information_id` = '" . $target_id . "' AND `store_id` = '" . $store_id . "'")->row['layout_id'] ?? 0);
		}

		if (!$layout_id) {
			$route = ['home' => 'common/home', 'product' => 'product/product'][$kind] ?? 'information/information';

			$layout_id = (int)($this->db->query("SELECT `layout_id` FROM `" . DB_PREFIX . "layout_route` WHERE '" . $this->db->escape($route) . "' LIKE `route` AND `store_id` = '" . $store_id . "' ORDER BY `route` DESC LIMIT 1")->row['layout_id'] ?? 0);
		}

		if (!$layout_id) {
			$this->load->model('setting/setting');

			$layout_id = (int)$this->model_setting_setting->getValue('config_layout_id', $store_id);
		}

		$modules = ['content_top' => [], 'content_bottom' => [], 'column_left' => [], 'column_right' => []];

		foreach ($this->db->query("SELECT `code`, `position` FROM `" . DB_PREFIX . "layout_module` WHERE `layout_id` = '" . $layout_id . "' ORDER BY `sort_order`")->rows as $row) {
			$modules[$row['position']][] = ['type' => 'module', 'props' => ['code' => $row['code']]];
		}

		$blocks = $modules['content_top'];

		if ($kind === 'information') {
			$blocks[] = ['type' => 'content'];
		}

		$wrap = static fn (array $block): array => ['type' => 'section', 'props' => ['space_top' => 'small', 'space_bottom' => 'small'], 'blocks' => [$block]];

		$sections = array_merge(array_map($wrap, $blocks), $middle, array_map($wrap, $modules['content_bottom']));

		return Document::clean([
			'schema'   => Document::SCHEMA,
			'settings' => ['title' => $kind === 'information', 'breadcrumb' => $kind !== 'home', 'columns' => $modules['column_left'] || $modules['column_right']],
			'blocks'   => $sections
		], $this->getBlocks());
	}

	/**
	 * Save Draft
	 *
	 * Only when the page is still as it was when this editor read it, and nobody else took it over
	 *
	 * @param int    $page_id
	 * @param string $document
	 * @param int    $version  what this editor had
	 * @param string $token    the editor's lock
	 * @param string $username
	 *
	 * @return int the new version, or 0 when somebody else has the page: then this text is kept as an older version
	 */
	public function saveDraft(int $page_id, string $document, int $version, string $token, string $username): int {
		$page_info = $this->getPage($page_id);

		if (!$page_info) {
			return 0;
		}

		if ($token !== '' && $page_info['lock_token'] === $token && (int)$page_info['version'] === $version) {
			if ($page_info['draft'] === $document) {
				return $version;
			}

			// Every ten minutes of work leave a version to go back to
			$last = $this->db->query("SELECT `date_added` > DATE_SUB(NOW(), INTERVAL 10 MINUTE) AS `recent` FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "' ORDER BY `revision_id` DESC LIMIT 1")->row;

			if (empty($last['recent'])) {
				$this->addRevision($page_id, 'auto', $page_info['draft'], $page_info['lock_name'] ?: $username);
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `draft` = '" . $this->db->escape($document) . "', `version` = `version` + 1, `lock_date` = NOW(), `date_modified` = NOW() WHERE `page_id` = '" . $page_id . "' AND `version` = '" . $version . "' AND `lock_token` = '" . $this->db->escape($token) . "'");

			if ($this->db->countAffected()) {
				return $version + 1;
			}
		}

		// Nobody loses work. The same text is not kept twice, byte for byte: "Sale" and "SALE" are two texts.
		if (!$this->db->query("SELECT `revision_id` FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "' AND CAST(`document` AS BINARY) = CAST('" . $this->db->escape($document) . "' AS BINARY) LIMIT 1")->num_rows) {
			$this->addRevision($page_id, 'kept', $document, $username);
		}

		return 0;
	}

	/**
	 * Lock
	 *
	 * @param int    $page_id
	 * @param string $token
	 * @param string $username
	 * @param bool   $force    take the page over from somebody else
	 *
	 * @return string an empty string when the page is this editor's, or the name of who has it
	 */
	public function lock(int $page_id, string $token, string $username, bool $force = false): string {
		$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `lock_token` = '" . $this->db->escape($token) . "', `lock_name` = '" . $this->db->escape(mb_substr($username, 0, 64, 'UTF-8')) . "', `lock_date` = NOW() WHERE `page_id` = '" . $page_id . "'" . ($force ? "" : " AND (`lock_token` = '' OR `lock_token` = '" . $this->db->escape($token) . "' OR `lock_date` IS NULL OR `lock_date` < DATE_SUB(NOW(), INTERVAL " . self::LOCK . " SECOND))"));

		$page_info = $this->getPage($page_id);

		return !$page_info || $page_info['lock_token'] === $token ? '' : ($page_info['lock_name'] ?: '?');
	}

	/**
	 * Unlock
	 *
	 * @param int    $page_id
	 * @param string $token
	 *
	 * @return void
	 */
	public function unlock(int $page_id, string $token): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `lock_token` = '', `lock_name` = '', `lock_date` = NULL WHERE `page_id` = '" . $page_id . "' AND `lock_token` = '" . $this->db->escape($token) . "'");
	}

	/**
	 * Publish
	 *
	 * @param int    $page_id
	 * @param int    $version  the draft that was looked at
	 * @param string $username
	 * @param string $date     when, as the database writes a date; empty for now
	 * @param string $state    of the template that was looked at, see getState()
	 *
	 * @return bool false when the draft or its products are others by now, and nothing was published
	 */
	public function publish(int $page_id, int $version, string $username, string $date = '', string $state = ''): bool {
		return $this->locked($page_id, function (array $page_info) use ($page_id, $version, $username, $date, $state): bool {
			if ((int)$page_info['version'] !== $version) {
				return false;
			}

			if ($page_info['kind'] === 'product' && $state !== '' && $state !== $this->getState($this->getTemplate('product', (int)$page_info['target_id']))) {
				return false;
			}

			$revision_id = $this->addRevision($page_id, $date ? 'schedule' : 'publish', $page_info['draft'], $username);

			if ($date) {
				$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `scheduled_id` = '" . $revision_id . "', `date_publish` = '" . $this->db->escape($date) . "' WHERE `page_id` = '" . $page_id . "'");
			} else {
				$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `published_id` = '" . $revision_id . "', `scheduled_id` = '0', `date_publish` = NULL, `status` = '1' WHERE `page_id` = '" . $page_id . "'");

				$this->setLanding($page_info, true);

				// New for visitors. A change of a page they see already does not put it before others.
				if ($page_info['kind'] === 'product' && !$page_info['status']) {
					$this->db->query("UPDATE `" . DB_PREFIX . "builder_template` SET `date_live` = NOW() WHERE `template_id` = '" . (int)$page_info['target_id'] . "'");
				}
			}

			$this->prune($page_id);

			return true;
		});
	}

	/**
	 * Nobody else changes the page while this runs: not another editor, and not the task that publishes pages with a date
	 *
	 * @param int      $page_id
	 * @param callable $action  gets the page as it is now
	 *
	 * @throws \Throwable
	 *
	 * @return bool
	 */
	private function locked(int $page_id, callable $action): bool {
		$this->db->query("START TRANSACTION");

		try {
			$page_info = $this->db->query("SELECT * FROM `" . DB_PREFIX . "builder_page` WHERE `page_id` = '" . $page_id . "' FOR UPDATE")->row;

			$done = $page_info && $action($page_info);

			$this->db->query("COMMIT");
		} catch (\Throwable $e) {
			$this->db->query("ROLLBACK");

			throw $e;
		}

		$this->cache->delete('information');

		return $done;
	}

	/**
	 * Unpublish
	 *
	 * The shop shows the page as it was without the Page Builder. The draft and the versions stay.
	 *
	 * @param int $page_id
	 *
	 * @return void
	 */
	public function unpublish(int $page_id): void {
		$this->locked($page_id, function (array $page_info) use ($page_id): bool {
			$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `status` = '0', `scheduled_id` = '0', `date_publish` = NULL WHERE `page_id` = '" . $page_id . "'");

			$this->setLanding($page_info, false);

			return true;
		});
	}

	/**
	 * Cancel Schedule
	 *
	 * @param int $page_id
	 *
	 * @return void
	 */
	public function cancelSchedule(int $page_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "builder_page` SET `scheduled_id` = '0', `date_publish` = NULL WHERE `page_id` = '" . $page_id . "'");
	}

	/**
	 * A campaign page has no other look: without the builder there is no page
	 *
	 * @param array<string, mixed> $page_info
	 * @param bool                 $status
	 *
	 * @return void
	 */
	private function setLanding(array $page_info, bool $status): void {
		if ($page_info['landing'] && $page_info['kind'] === 'information') {
			$this->db->query("UPDATE `" . DB_PREFIX . "information` SET `status` = '" . (int)$status . "' WHERE `information_id` = '" . (int)$page_info['target_id'] . "'");
		}
	}

	/**
	 * Is Used
	 *
	 * @param int $information_id
	 *
	 * @return bool whether a store has this page as its terms or the like
	 */
	public function isUsed(int $information_id): bool {
		return (bool)$this->db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `key` IN ('config_account_id', 'config_checkout_id', 'config_affiliate_id', 'config_return_id', 'config_cookie_id', 'config_gdpr_id') AND `value` = '" . $information_id . "' LIMIT 1")->num_rows;
	}

	/**
	 * Add Revision
	 *
	 * @param int    $page_id
	 * @param string $type
	 * @param string $document
	 * @param string $username
	 *
	 * @return int revision ID
	 */
	public function addRevision(int $page_id, string $type, string $document, string $username): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "builder_revision` SET `page_id` = '" . $page_id . "', `type` = '" . $this->db->escape($type) . "', `username` = '" . $this->db->escape(mb_substr($username, 0, 64, 'UTF-8')) . "', `document` = '" . $this->db->escape($document) . "', `date_added` = NOW()");

		$revision_id = $this->db->getLastId();

		$this->prune($page_id);

		return $revision_id;
	}

	/**
	 * The oldest versions go. What the shop shows, now or from a date on, stays.
	 *
	 * @param int $page_id
	 *
	 * @return void
	 */
	private function prune(int $page_id): void {
		$row = $this->db->query("SELECT `revision_id` FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "' ORDER BY `revision_id` DESC LIMIT " . self::VERSIONS . ",1")->row;

		if ($row) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "' AND `revision_id` <= '" . (int)$row['revision_id'] . "' AND `revision_id` NOT IN (SELECT `published_id` FROM `" . DB_PREFIX . "builder_page` WHERE `page_id` = '" . $page_id . "' UNION SELECT `scheduled_id` FROM `" . DB_PREFIX . "builder_page` WHERE `page_id` = '" . $page_id . "')");
		}
	}

	/**
	 * Get Revisions
	 *
	 * @param int $page_id
	 *
	 * @return array<int, array<string, mixed>> the newest first, without their documents
	 */
	public function getRevisions(int $page_id): array {
		return $this->db->query("SELECT `revision_id`, `type`, `username`, `date_added` FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "' ORDER BY `revision_id` DESC")->rows;
	}

	/**
	 * Get Revision
	 *
	 * @param int $page_id
	 * @param int $revision_id
	 *
	 * @return array<string, mixed>
	 */
	public function getRevision(int $page_id, int $revision_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "builder_revision` WHERE `page_id` = '" . $page_id . "' AND `revision_id` = '" . $revision_id . "'")->row;
	}
}
