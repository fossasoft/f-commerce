<?php
namespace Fcommerce\System\Library;
/**
 * Class Setting Form
 *
 * Settings pages from a list of fields, for the core and for extensions. The list is grouped by tab:
 *
 *   $tabs = [
 *       'general' => [
 *           'analytics_acme_status' => ['type' => 'switch'],
 *           'analytics_acme_id'     => ['type' => 'text', 'required' => true],
 *           'analytics_acme_secret' => ['type' => 'secret'],
 *           'analytics_acme_mode'   => ['type' => 'select', 'options' => ['test' => 'Test', 'live' => 'Live']]
 *       ]
 *   ];
 *
 * Types: text, number, date, color, textarea, switch, select, checkboxes, products, image, secret, note, languages.
 *
 * products: a list the admin searches in. "options" has the names of the chosen ones by id, for the page.
 *
 * languages: a text for each language, saved as a list by language_id. "languages" has the languages of the shop, "rows" the
 * height: without it the text has one line.
 *
 * Texts come from the language file: tab_general, then entry_id and help_id for a field "analytics_acme_id" when the prefix is
 * "analytics_acme_". Show it with {% include '@application/common/setting_form.twig' %}.
 */
class SettingForm {
	/**
	 * Tabs with everything the template needs
	 *
	 * @param object                                          $language the language library
	 * @param array<string, array<string, array<string, mixed>>> $tabs
	 * @param array<string, mixed>                            $values
	 * @param string                                          $prefix   what to leave out of a field's name to find its texts
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function build(object $language, array $tabs, array $values, string $prefix): array {
		$text = static function (string $key) use ($language): string {
			$value = (string)$language->get($key);

			return $value === $key ? '' : $value;
		};

		$data = [];

		foreach ($tabs as $tab => $fields) {
			$rows = [];

			foreach ($fields as $name => $field) {
				$short = str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
				$value = $values[$name] ?? ($field['default'] ?? '');

				if ($field['type'] == 'secret') {
					// Never sent back to the browser
					$field['saved'] = $value !== '' && $value !== null;
					$value = '';
				}

				$rows[] = $field + [
					'name'     => $name,
					'id'       => str_replace('_', '-', $name),
					'value'    => $value,
					'label'    => $text('entry_' . $short),
					'help'     => $text('help_' . $short),
					'required' => false,
					'options'  => [],
					'rows'     => $field['type'] == 'languages' ? 0 : 4,
					'thumb'    => ''
				];
			}

			$data[] = [
				'id'     => $tab,
				'name'   => $text('tab_' . $tab),
				'help'   => $text('text_' . $tab . '_help'),
				'fields' => $rows
			];
		}

		return $data;
	}

	/**
	 * The posted settings, checked against the list. Anything else in the form is left out.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $tabs
	 * @param array<string, mixed>                               $post
	 * @param array<string, mixed>                               $saved the current settings, for secrets that were left empty
	 *
	 * @return array<string, mixed>
	 */
	public static function values(array $tabs, array $post, array $saved = []): array {
		$values = [];

		foreach ($tabs as $fields) {
			foreach ($fields as $name => $field) {
				$value = $post[$name] ?? null;

				switch ($field['type']) {
					case 'note':
						break;
					case 'switch':
						$values[$name] = $value ? 1 : 0;
						break;
					case 'checkboxes':
						$values[$name] = array_values(array_intersect(array_map('strval', (array)$value), array_map('strval', array_keys($field['options'] ?? []))));
						break;
					case 'products':
						$values[$name] = array_values(array_unique(array_filter(array_map('intval', (array)$value))));
						break;
					case 'languages':
						$values[$name] = [];

						foreach (array_column($field['languages'] ?? [], 'language_id') as $language_id) {
							$text = is_array($value) && is_string($value[$language_id] ?? null) ? trim($value[$language_id]) : '';

							if ($text !== '') {
								$values[$name][(int)$language_id] = $text;
							}
						}
						break;
					case 'color':
						$values[$name] = preg_match('/^#[0-9a-f]{6}$/i', (string)$value) ? strtolower((string)$value) : '';
						break;
					case 'date':
						$values[$name] = preg_match('/^\d{4}-\d\d-\d\d$/', (string)$value) ? (string)$value : '';
						break;
					case 'select':
						$options = array_map('strval', array_keys($field['options'] ?? []));
						$values[$name] = in_array((string)$value, $options, true) ? (string)$value : (string)($field['default'] ?? ($options[0] ?? ''));
						break;
					case 'number':
						$value = str_replace(',', '.', trim((string)$value));
						$values[$name] = is_numeric($value) ? $value : ($field['default'] ?? '');
						break;
					case 'secret':
						$values[$name] = (string)$value !== '' ? (string)$value : ($saved[$name] ?? '');
						break;
					default:
						$values[$name] = trim((string)$value);
				}
			}
		}

		return $values;
	}

	/**
	 * Required fields that are empty
	 *
	 * @param array<string, array<string, array<string, mixed>>> $tabs
	 * @param array<string, mixed>                               $values
	 *
	 * @return array<int, string>
	 */
	public static function missing(array $tabs, array $values): array {
		$missing = [];

		foreach ($tabs as $fields) {
			foreach ($fields as $name => $field) {
				if (!empty($field['required']) && in_array($values[$name] ?? '', ['', []], true)) {
					$missing[] = $name;
				}
			}
		}

		return $missing;
	}
}
