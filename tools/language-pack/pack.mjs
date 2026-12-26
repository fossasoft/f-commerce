// Language packs: languages/<folder>/ holds a pack's translations, this tool turns them into <folder>.fcmod.zip.
//
//   node tools/language-pack/pack.mjs build [folder ...]    zips packs into dist/ (all packs when none is named)
//   node tools/language-pack/pack.mjs check [folder ...]    lists files and texts the pack lacks, compared with English
//   node tools/language-pack/pack.mjs new <folder> <code> <name> [locale]
//                                                           starts a pack from the English files, to translate
//
// A pack that lives in its own repository is named by its path, such as ../f-commerce-french/french
//
// A pack folder:
//   install.json                       name, description, and "language": { code, name, locale }
//   admin/language/<code>/...          the admin, as admin/language/en-gb/ in the core
//   admin/language/<code>/extension/fcommerce/...   the built-in extension's admin texts
//   catalog/language/<code>/...        the shop, with <code>.svg (the flag) and extension/fcommerce/...
//   data/<code>.json                   optional: translations of the shop's data (statuses, countries, zones...)
//
// f-commerce itself is English only, so a pack brings everything else its language needs. The build adds:
//   admin/controller/language/<code>.php      installs the language, and its name for the Extensions > Languages list
//   admin/language/<code>/ckeditor/...        the words of the text editor, from ckeditor/ here, in the language that
//                                             $_['ckeditor'] in admin/language/<code>/default.php names
//   catalog/language/<code>/guarantee.webp    the official EU notice about the legal guarantee, from guarantee/ here
// A pack folder that has one of these files itself keeps its own. The version is set to the f-commerce version.
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const upload = path.join(root, 'upload');
const languages = path.join(root, 'languages');
const dist = path.join(root, 'dist');
const editor = path.join(here, 'ckeditor');
const guarantee = path.join(here, 'guarantee');

function version() {
	const match = fs.readFileSync(path.join(upload, 'index.php'), 'utf8').match(/define\('VERSION', '([^']+)'\)/);

	return match[1];
}

function files(dir, base = dir) {
	if (!fs.existsSync(dir)) {
		return [];
	}

	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name);

		return entry.isDirectory() ? files(full, base) : [path.relative(base, full)];
	}).sort();
}

// Where a pack is: languages/<folder>, or a path to a pack outside this repository
function home(pack) {
	return pack.includes('/') ? path.resolve(pack) : path.join(languages, pack);
}

function folders(list) {
	const all = fs.readdirSync(languages, { withFileTypes: true }).filter((e) => e.isDirectory()).map((e) => e.name).sort();

	for (const name of list) {
		if (!fs.existsSync(path.join(home(name), 'install.json'))) {
			throw new Error('No pack ' + (name.includes('/') ? name : 'languages/' + name));
		}
	}

	return list.length ? list : all;
}

function info(folder) {
	const data = JSON.parse(fs.readFileSync(path.join(home(folder), 'install.json'), 'utf8'));
	const language = data.language || {};

	if (!/^[a-z0-9_]+$/.test(path.basename(home(folder)))) {
		throw new Error(folder + ': use small letters, numbers and _ for the folder name');
	}

	if (!/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/.test(language.code || '')) {
		throw new Error(folder + ': install.json needs "language": { "code": "xx-yy", ... }');
	}

	if (!language.name) {
		throw new Error(folder + ': install.json needs language.name');
	}

	return data;
}

// The English files a pack translates: [path in the pack, path in the core]
function english(code) {
	const map = [
		['admin/language/en-gb', 'admin/language/' + code],
		['catalog/language/en-gb', 'catalog/language/' + code],
		['extension/fcommerce/admin/language/en-gb', 'admin/language/' + code + '/extension/fcommerce'],
		['extension/fcommerce/catalog/language/en-gb', 'catalog/language/' + code + '/extension/fcommerce']
	];

	const list = [];

	for (const [from, to] of map) {
		for (const file of files(path.join(upload, from))) {
			if (file.endsWith('.php')) {
				list.push([to + '/' + file, from + '/' + file]);
			}
		}
	}

	return list;
}

function keys(file) {
	const text = fs.readFileSync(file, 'utf8');

	return new Set([...text.matchAll(/\$_\['([^']+)'\]\s*=/g)].map((m) => m[1]));
}

// The language of the text editor that a pack asks for in admin/language/<code>/default.php, such as el
function editorCode(folder, code) {
	const file = path.join(home(folder), 'admin/language', code, 'default.php');
	const match = fs.existsSync(file) && fs.readFileSync(file, 'utf8').match(/^\$_\['ckeditor'\]\s*=\s*'([a-z-]+)'/m);

	return match ? match[1] : '';
}

// What every pack brings besides its texts: [path in the pack, file here]
function extras(folder, code) {
	const list = files(editor).filter((file) => path.basename(file) == editorCode(folder, code) + '.js').map((file) => ['admin/language/' + code + '/ckeditor/' + file, path.join(editor, file)]);
	const notice = path.join(guarantee, code.split('-')[0] + '.webp');

	if (fs.existsSync(notice)) {
		list.push(['catalog/language/' + code + '/guarantee.webp', notice]);
	}

	return list;
}

function php(value) {
	return "'" + String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
}

function className(code) {
	return code.split(/[-_]/).map((p) => p.charAt(0).toUpperCase() + p.slice(1)).join('');
}

function namespace(folder) {
	return folder.split('_').map((p) => p.charAt(0).toUpperCase() + p.slice(1)).join('');
}

function controller(folder, data) {
	const language = data.language;
	const file = language.code.replace(/-/g, '_');

	return `<?php
namespace Fcommerce\\Admin\\Controller\\Extension\\${namespace(folder)}\\Language;
/**
 * Language pack: ${language.name} (${language.code})
 *
 * Made by tools/language-pack/pack.mjs. Installing it in Extensions > Extensions > Languages adds the language to
 * the shop, with this pack's texts, and translates the shop's data that still has its English text. A shop that
 * already has the language keeps it: the pack only takes over its texts.
 *
 * @package Fcommerce\\Admin\\Controller\\Extension\\${namespace(folder)}\\Language
 */
class ${className(language.code)} extends \\Fcommerce\\System\\Engine\\Controller {
	private const EXTENSION = ${php(folder)};

	private const LANGUAGE = [
		'code'       => ${php(language.code)},
		'name'       => ${php(language.name)},
		'locale'     => ${php(language.locale || language.code)},
		'sort_order' => ${parseInt(language.sort_order || 2, 10)}
	];

	/**
	 * The languages page of Localisation, where the language can be set up
	 *
	 * @return void
	 */
	public function index(): void {
		$this->response->redirect($this->url->link('localisation/language', 'user_token=' . $this->session->data['user_token']));
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/language')) {
			return;
		}

		$this->load->model('localisation/language');

		$language_info = $this->model_localisation_language->getLanguageByCode(self::LANGUAGE['code']);

		if ($language_info) {
			$this->db->query("UPDATE \`" . DB_PREFIX . "language\` SET \`extension\` = '" . $this->db->escape(self::EXTENSION) . "', \`status\` = '1' WHERE \`language_id\` = '" . (int)$language_info['language_id'] . "'");

			$this->cache->delete('language');
		} else {
			$language_id = $this->model_localisation_language->addLanguage(self::LANGUAGE + ['extension' => self::EXTENSION, 'status' => 1]);

			$this->translate($language_id);
		}

		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('language_${file}', ['language_${file}_status' => 1]);
	}

	/**
	 * Uninstall
	 *
	 * The language and its texts in the database stay: only the pack's files go, and the language is turned off.
	 * Delete it in Localisation > Languages to remove it for good.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/language')) {
			return;
		}

		$this->load->model('localisation/language');

		$language_info = $this->model_localisation_language->getLanguageByCode(self::LANGUAGE['code']);

		if ($language_info && $language_info['extension'] == self::EXTENSION) {
			$this->db->query("UPDATE \`" . DB_PREFIX . "language\` SET \`extension\` = '', \`status\` = '0' WHERE \`language_id\` = '" . (int)$language_info['language_id'] . "'");

			$this->cache->delete('language');
		}

		$this->load->model('setting/setting');

		$this->model_setting_setting->deleteSetting('language_${file}');
	}

	/**
	 * Translates the new language's rows that still have the English text of a fresh shop
	 *
	 * @param int $language_id
	 *
	 * @return void
	 */
	private function translate(int $language_id): void {
		$file = DIR_EXTENSION . self::EXTENSION . '/data/' . self::LANGUAGE['code'] . '.json';

		if (!is_file($file)) {
			return;
		}

		$data = json_decode((string)file_get_contents($file), true);

		if (!is_array($data)) {
			return;
		}

		foreach ($data as $table => $rows) {
			if (!preg_match('/^[a-z_]+$/', (string)$table) || !is_array($rows)) {
				continue;
			}

			$query = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . $table) . "'");

			if (!$query->num_rows) {
				continue;
			}

			$columns = array_column($this->db->query("SHOW COLUMNS FROM \`" . DB_PREFIX . $table . "\`")->rows, 'Field');

			if (!in_array('language_id', $columns)) {
				continue;
			}

			foreach ($rows as $row) {
				$set = [];
				$where = ["\`language_id\` = '" . (int)$language_id . "'"];

				foreach ((array)($row['where'] ?? []) as $column => $value) {
					if (in_array($column, $columns, true)) {
						$where[] = "\`" . $column . "\` = '" . $this->db->escape((string)$value) . "'";
					} else {
						continue 2;
					}
				}

				foreach ((array)($row['set'] ?? []) as $column => $pair) {
					if (in_array($column, $columns, true) && is_array($pair) && count($pair) == 2) {
						// Only text nobody has changed since the install
						$where[] = "\`" . $column . "\` = '" . $this->db->escape((string)$pair[0]) . "'";
						$set[] = "\`" . $column . "\` = '" . $this->db->escape((string)$pair[1]) . "'";
					}
				}

				if ($set) {
					$this->db->query("UPDATE \`" . DB_PREFIX . $table . "\` SET " . implode(', ', $set) . " WHERE " . implode(' AND ', $where));
				}
			}
		}
	}
}
`;
}

function build(pack) {
	const data = info(pack);
	const source = home(pack);
	const folder = path.basename(source);
	const code = data.language.code;
	const file = code.replace(/-/g, '_');
	const stage = fs.mkdtempSync(path.join(dist, '.pack-'));

	try {
		fs.cpSync(source, stage, { recursive: true });
		fs.rmSync(path.join(stage, 'README.md'), { force: true });

		data.code = folder;
		data.version = version();

		fs.writeFileSync(path.join(stage, 'install.json'), JSON.stringify(data, null, 2) + '\n');

		const write = (relative, text) => {
			fs.mkdirSync(path.dirname(path.join(stage, relative)), { recursive: true });
			fs.writeFileSync(path.join(stage, relative), text);
		};

		write('admin/controller/language/' + file + '.php', controller(folder, data));

		for (const [target, from] of extras(pack, code)) {
			if (!fs.existsSync(path.join(stage, target))) {
				fs.mkdirSync(path.dirname(path.join(stage, target)), { recursive: true });
				fs.copyFileSync(from, path.join(stage, target));
			}
		}

		// The pack's name in Extensions > Languages, in English and in its own language
		const title = data.language.name + (data.language.english && data.language.english != data.language.name ? ' (' + data.language.english + ')' : '');

		for (const dir of ['en-gb', code]) {
			write('admin/language/' + dir + '/language/' + file + '.php', "<?php\n$_['heading_title'] = " + php(title) + ";\n");
		}

		const out = path.join(dist, folder + '.fcmod.zip');

		fs.rmSync(out, { force: true });
		execFileSync('zip', ['-qrX', out, '.'], { cwd: stage });

		const sha = crypto.createHash('sha256').update(fs.readFileSync(out)).digest('hex');

		fs.writeFileSync(out + '.sha256', sha + '  ' + path.basename(out) + '\n');

		console.log(path.relative(root, out) + '  ' + code + '  ' + Math.round(fs.statSync(out).size / 1024) + ' KB');
	} finally {
		fs.rmSync(stage, { recursive: true, force: true });
	}
}

function check(folder) {
	const data = info(folder);
	const code = data.language.code;
	const source = home(folder);
	let missingFiles = 0;
	let missingKeys = 0;
	const report = [];

	for (const [target, from] of english(code)) {
		const file = path.join(source, target);

		if (!fs.existsSync(file)) {
			missingFiles++;
			report.push('missing file  ' + target);
			continue;
		}

		const have = keys(file);
		const lack = [...keys(path.join(upload, from))].filter((k) => !have.has(k));

		if (lack.length) {
			missingKeys += lack.length;
			report.push('missing texts ' + target + ': ' + lack.join(', '));
		}
	}

	if (!fs.existsSync(path.join(source, 'catalog/language', code, code + '.svg')) && !fs.existsSync(path.join(source, 'catalog/language', code, code + '.png'))) {
		report.push('missing flag  catalog/language/' + code + '/' + code + '.svg');
	}

	const extra = extras(folder, code).map(([target]) => target);

	if (!extra.includes('admin/language/' + code + '/ckeditor/lang/' + editorCode(folder, code) + '.js') && !fs.existsSync(path.join(source, 'admin/language', code, 'ckeditor/lang'))) {
		report.push("English editor: no words for $_['ckeditor'] = '" + editorCode(folder, code) + "'. The languages are in tools/language-pack/ckeditor/lang/");
	}

	if (!extra.includes('catalog/language/' + code + '/guarantee.webp') && !fs.existsSync(path.join(source, 'catalog/language', code, 'guarantee.webp'))) {
		report.push('English notice about the legal guarantee: the EU has none in this language');
	}

	console.log(folder + ' (' + code + '): ' + (missingFiles || missingKeys ? missingFiles + ' files and ' + missingKeys + ' texts missing. English shows where a text is missing.' : 'complete'));

	for (const line of report) {
		console.log('  ' + line);
	}
}

function create(folder, code, name, locale) {
	const target = path.join(languages, folder);

	if (!folder || !code || !name) {
		throw new Error('Use: new <folder> <code> <name> [locale], for example: new german de-de Deutsch de_DE.UTF-8,de_DE,de-de,de,german');
	}

	if (fs.existsSync(target)) {
		throw new Error('languages/' + folder + ' exists already');
	}

	for (const [to, from] of english(code)) {
		fs.mkdirSync(path.dirname(path.join(target, to)), { recursive: true });
		fs.copyFileSync(path.join(upload, from), path.join(target, to));
	}

	// The editor in the same language, when it has it
	const words = [code, code.split('-')[0]].find((item) => fs.existsSync(path.join(editor, 'lang', item + '.js')));

	if (words) {
		const file = path.join(target, 'admin/language', code, 'default.php');

		fs.writeFileSync(file, fs.readFileSync(file, 'utf8').replace(/^(\$_\['ckeditor'\]\s*=\s*)'[a-z-]+'/m, "$1'" + words + "'"));
	}

	fs.writeFileSync(path.join(target, 'install.json'), JSON.stringify({
		name: name + ' language pack',
		code: folder,
		version: version(),
		author: '',
		link: '',
		description: name + ' for the shop and the admin.',
		language: { code, name, english: '', locale: locale || code }
	}, null, 2) + '\n');

	fs.writeFileSync(path.join(target, 'catalog/language', code, '.add-the-flag-here'), 'Put the flag here as ' + code + '.svg (or .png), and delete this file.\n');

	console.log('Made languages/' + folder + ' from the English files. Translate the texts, add the flag, then: node tools/language-pack/pack.mjs check ' + folder);
}

const [command, ...args] = process.argv.slice(2);

fs.mkdirSync(dist, { recursive: true });

try {
	if (command == 'build') {
		folders(args).forEach(build);
	} else if (command == 'check') {
		folders(args).forEach(check);
	} else if (command == 'new') {
		create(...args);
	} else {
		console.log('Use: build [folder ...] | check [folder ...] | new <folder> <code> <name> [locale]');
		process.exitCode = 1;
	}
} catch (error) {
	console.error(error.message);
	process.exitCode = 1;
}
