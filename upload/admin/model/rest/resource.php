<?php
namespace Fcommerce\Admin\Model\Rest;
use Fcommerce\System\Library\Rest\Problem;
/**
 * Class Resource
 *
 * Shared helpers for the REST API resources in this folder.
 *
 * @package Fcommerce\Admin\Model\Rest
 */
abstract class Resource extends \Fcommerce\System\Engine\Model {
	/**
	 * @var array<string, int>|null language code => language_id
	 */
	private ?array $language_codes = null;

	/**
	 * Languages of the shop
	 *
	 * @return array<string, int> code => language_id
	 */
	protected function languages(): array {
		if ($this->language_codes === null) {
			$this->language_codes = [];

			foreach ($this->db->query("SELECT `language_id`, `code` FROM `" . DB_PREFIX . "language` ORDER BY `sort_order`, `language_id`")->rows as $row) {
				$this->language_codes[$row['code']] = (int)$row['language_id'];
			}
		}

		return $this->language_codes;
	}

	/**
	 * Language code of a language_id
	 */
	protected function code(int $language_id): string {
		return (string)array_search($language_id, $this->languages(), true);
	}

	/**
	 * The default (admin) language code
	 */
	protected function defaultCode(): string {
		return $this->code((int)$this->config->get('config_language_id')) ?: (string)array_key_first($this->languages());
	}

	/**
	 * Page and limit from the query string
	 *
	 * @param array<string, mixed> $query
	 *
	 * @return array{0: int, 1: int, 2: int} page, limit, start
	 */
	protected function paging(array $query): array {
		$page = max(1, (int)($query['page'] ?? 1));
		$limit = (int)($query['limit'] ?? 20);
		$limit = $limit < 1 ? 20 : min($limit, 100);

		return [$page, $limit, ($page - 1) * $limit];
	}

	/**
	 * A list answer
	 *
	 * @param array<int, mixed> $data
	 *
	 * @return array<string, mixed>
	 */
	protected function listing(array $data, int $total, int $page, int $limit): array {
		return ['data' => $data, 'meta' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'pages' => (int)ceil($total / $limit)]];
	}

	/**
	 * Stop with an error
	 *
	 * @param array<string, string> $fields
	 */
	protected function fail(int $status, string $error, string $message, array $fields = []): never {
		throw new Problem($status, $error, $message, $fields);
	}

	/**
	 * Stop with 404
	 */
	protected function notFound(string $what): never {
		$this->fail(404, 'not_found', $what . ' not found.');
	}

	/**
	 * Text that the shop stores escaped, like the admin forms do
	 */
	protected function text(mixed $value): string {
		return htmlspecialchars(trim((string)$value), ENT_COMPAT, 'UTF-8');
	}

	/**
	 * Text from the database, as plain text again
	 */
	protected function plain(?string $value): string {
		return html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Descriptions from the request, keyed by language code, checked
	 *
	 * @param mixed                $input   {"en-gb": {"name": "..."}}
	 * @param array<int, string>   $fields  allowed fields
	 * @param bool                 $create  every language needs a name (copied from the default language when missing)
	 * @param array<int, array<string, string>> $current language_id => current row
	 *
	 * @return array<int, array<string, string>> language_id => row
	 */
	protected function descriptions(mixed $input, array $fields, bool $create, array $current = []): array {
		if (!is_array($input)) {
			$this->fail(422, 'invalid', 'descriptions must be an object keyed by language code, such as {"en-gb": {"name": "..."}}.', ['descriptions' => 'invalid']);
		}

		$languages = $this->languages();
		$errors = [];
		$rows = [];

		foreach ($input as $code => $values) {
			if (!isset($languages[$code])) {
				$errors['descriptions.' . $code] = 'unknown language, use one of: ' . implode(', ', array_keys($languages));
				continue;
			}

			if (!is_array($values)) {
				$errors['descriptions.' . $code] = 'must be an object';
				continue;
			}

			$language_id = $languages[$code];
			$row = $current[$language_id] ?? array_fill_keys($fields, '');

			foreach ($fields as $field) {
				if (array_key_exists($field, $values)) {
					$row[$field] = $this->text($values[$field]);
				}
			}

			if (!fc_validate_length($this->plain($row['name']), 1, 255)) {
				$errors['descriptions.' . $code . '.name'] = 'needs 1 to 255 characters';
			}

			if (in_array('meta_title', $fields) && $row['meta_title'] === '') {
				$row['meta_title'] = $row['name'];
			}

			$rows[$language_id] = $row;
		}

		if ($errors) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', $errors);
		}

		if ($create) {
			if (!$rows) {
				$this->fail(422, 'invalid', 'A name is required.', ['descriptions' => 'give at least the ' . $this->defaultCode() . ' name']);
			}

			$first = reset($rows);

			foreach ($languages as $language_id) {
				$rows[$language_id] ??= $first;
			}
		}

		return $rows;
	}

	/**
	 * A SEO keyword made from a name, not used by anything else yet
	 */
	protected function slug(string $name, int $store_id, int $language_id, string $key = '', string $value = ''): string {
		$slug = mb_strtolower(trim(preg_replace('/[^\p{Latin}\p{Cyrillic}\p{Greek}0-9]+/u', '-', $this->plain($name)), '-'));
		$slug = mb_substr($slug !== '' ? $slug : 'item', 0, 56);

		$this->load->model('design/seo_url');

		for ($i = 1, $try = $slug; $i < 100; $try = $slug . '-' . ++$i) {
			$info = $this->model_design_seo_url->getSeoUrlByKeyword($try, $store_id);

			if (!$info || ($key && $info['key'] == $key && $info['value'] == $value)) {
				return $try;
			}
		}

		return $slug . '-' . bin2hex(random_bytes(3));
	}

	/**
	 * Check a keyword the client sent
	 */
	protected function keyword(string $keyword, int $store_id, string $field, string $key = '', string $value = ''): string {
		$keyword = trim($keyword);

		if (!fc_validate_length($keyword, 1, 64) || !fc_validate_path($keyword)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => 'use 1 to 64 letters, numbers, - or _']);
		}

		$this->load->model('design/seo_url');

		$info = $this->model_design_seo_url->getSeoUrlByKeyword($keyword, $store_id);

		if ($info && !($key && $info['key'] == $key && $info['value'] == $value)) {
			$this->fail(409, 'conflict', 'This SEO keyword is already used.', [$field => 'already used']);
		}

		return $keyword;
	}

	/**
	 * A list of whole numbers from the request
	 *
	 * @return array<int, int>
	 */
	protected function ids(mixed $value, string $field): array {
		if (!is_array($value)) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => 'must be a list of ids']);
		}

		return array_values(array_unique(array_map('intval', $value)));
	}

	/**
	 * The id of a safety contact that exists, or 0
	 */
	protected function contact(mixed $value, string $field): int {
		$safety_contact_id = is_numeric($value) ? (int)$value : -1;

		if ($safety_contact_id && !$this->db->query("SELECT `safety_contact_id` FROM `" . DB_PREFIX . "safety_contact` WHERE `safety_contact_id` = '" . $safety_contact_id . "'")->num_rows) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => 'unknown safety contact, see /v1/safety-contacts']);
		}

		return $safety_contact_id;
	}

	/**
	 * Date and time as ISO 8601, or null
	 */
	protected function date(?string $value): ?string {
		if (!$value || str_starts_with($value, '0000')) {
			return null;
		}

		return date('c', strtotime($value));
	}
}
