// Language packs live outside this repository, each in its own. This tool turns the folder of one into <folder>.fcmod.zip.
//
//   node tools/language-pack/pack.mjs build <path> ...      zips packs into dist/
//   node tools/language-pack/pack.mjs check <path> ...      lists files and texts the pack lacks, compared with English
//   node tools/language-pack/pack.mjs new <path> <code> <name> [locale]
//                                                           starts a pack from the English files, to translate
//
// The path is the pack's folder, such as ../f-commerce-greek/greek. The name of that folder is the code of the pack.
//
// A pack folder:
//   install.json                       name, description, and "language": { code, name, locale }
//   admin/language/<code>/...          the admin, as admin/language/en-gb/ in the core
//   admin/language/<code>/extension/fcommerce/...   the built-in extension's admin texts
//   admin/language/<code>/ckeditor/... the words of the text editor, in the language that $_['ckeditor'] in
//                                      admin/language/<code>/default.php names
//   catalog/language/<code>/...        the shop, with <code>.svg (the flag) and extension/fcommerce/...
//   catalog/language/<code>/guarantee.webp          the official EU notice about the legal guarantee
//   data/<code>.json                   optional: translations of the shop's data (statuses, countries, zones...)
//
// The build adds admin/controller/language/<code>.php, which installs the language, and its name for the
// Extensions > Languages list. The version is set to the f-commerce version, which is also the one the pack needs.
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const upload = path.join(root, 'upload');
const dist = path.join(root, 'dist');

// f-commerce 3.4.2 was the last one with the words of the editor in 66 languages and the EU notice in 23. A new pack gets its own from there.
const library = 'https://raw.githubusercontent.com/fossasoft/f-commerce/v3.4.2/tools/language-pack/';
const editor = ['lang', 'plugins/a11yhelp/dialogs/lang', 'plugins/codemirror/lang', 'plugins/specialchar/dialogs/lang', 'plugins/youtube/lang'];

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

function folders(list) {
	if (!list.length) {
		throw new Error('Name the folder of a pack, such as ../f-commerce-greek/greek');
	}

	for (const pack of list) {
		if (!fs.existsSync(path.join(pack, 'install.json'))) {
			throw new Error('No pack in ' + pack);
		}
	}

	return list.map((pack) => path.resolve(pack));
}

function info(source) {
	const folder = path.basename(source);
	const data = JSON.parse(fs.readFileSync(path.join(source, 'install.json'), 'utf8'));
	const language = data.language || {};

	if (!/^[a-z0-9_]+$/.test(folder)) {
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
function editorCode(source, code) {
	const file = path.join(source, 'admin/language', code, 'default.php');
	const match = fs.existsSync(file) && fs.readFileSync(file, 'utf8').match(/^\$_\['ckeditor'\]\s*=\s*'([a-z-]+)'/m);

	return match ? match[1] : '';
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

function build(source) {
	const data = info(source);
	const folder = path.basename(source);
	const code = data.language.code;
	const file = code.replace(/-/g, '_');
	const stage = fs.mkdtempSync(path.join(dist, '.pack-'));

	try {
		fs.cpSync(source, stage, { recursive: true });
		fs.rmSync(path.join(stage, 'README.md'), { force: true });

		data.code = folder;
		data.version = version();
		// A text can have other numbers and names in it than an older shop gives, so a pack is not for older ones
		data.fcommerce = { min: data.version.replace(/\.\d+$/, '.0'), tested: data.version };

		fs.writeFileSync(path.join(stage, 'install.json'), JSON.stringify(data, null, 2) + '\n');

		const write = (relative, text) => {
			fs.mkdirSync(path.dirname(path.join(stage, relative)), { recursive: true });
			fs.writeFileSync(path.join(stage, relative), text);
		};

		write('admin/controller/language/' + file + '.php', controller(folder, data));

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

function check(source) {
	const data = info(source);
	const folder = path.basename(source);
	const code = data.language.code;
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

	if (!fs.existsSync(path.join(source, 'admin/language', code, 'ckeditor/lang', editorCode(source, code) + '.js'))) {
		report.push('English editor: no words in admin/language/' + code + "/ckeditor/lang/ for $_['ckeditor'] = '" + editorCode(source, code) + "'");
	}

	if (!fs.existsSync(path.join(source, 'catalog/language', code, 'guarantee.webp'))) {
		report.push('English notice about the legal guarantee: no catalog/language/' + code + '/guarantee.webp');
	}

	console.log(folder + ' (' + code + '): ' + (missingFiles || missingKeys ? missingFiles + ' files and ' + missingKeys + ' texts missing. English shows where a text is missing.' : 'complete'));

	for (const line of report) {
		console.log('  ' + line);
	}
}

// Saves a file of the library in the pack. False when the library does not have it.
async function download(from, to) {
	const response = await fetch(library + from);

	if (response.status == 404) {
		return false;
	}

	if (!response.ok) {
		throw new Error(library + from + ': ' + response.status);
	}

	fs.mkdirSync(path.dirname(to), { recursive: true });
	fs.writeFileSync(to, Buffer.from(await response.arrayBuffer()));

	return true;
}

async function create(pack, code, name, locale) {
	if (!pack || !code || !name) {
		throw new Error('Use: new <path> <code> <name> [locale], for example: new ../f-commerce-german/german de-de Deutsch de_DE.UTF-8,de_DE,de-de,de,german');
	}

	const target = path.resolve(pack);
	const folder = path.basename(target);

	if (fs.existsSync(target)) {
		throw new Error(pack + ' exists already');
	}

	for (const [to, from] of english(code)) {
		fs.mkdirSync(path.dirname(path.join(target, to)), { recursive: true });
		fs.copyFileSync(path.join(upload, from), path.join(target, to));
	}

	// The editor in the same language, when it has it
	let words = '';

	for (const item of new Set([code, code.split('-')[0]])) {
		for (const dir of words ? [] : editor) {
			const found = await download('ckeditor/' + dir + '/' + item + '.js', path.join(target, 'admin/language', code, 'ckeditor', dir, item + '.js'));

			if (dir == 'lang' && !found) {
				break;
			}

			words = item;
		}
	}

	await download('guarantee/' + code.split('-')[0] + '.webp', path.join(target, 'catalog/language', code, 'guarantee.webp'));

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

	console.log('Made ' + pack + ' from the English files. Translate the texts, add the flag, then: node tools/language-pack/pack.mjs check ' + pack);
}

const [command, ...args] = process.argv.slice(2);

fs.mkdirSync(dist, { recursive: true });

try {
	if (command == 'build') {
		folders(args).forEach(build);
	} else if (command == 'check') {
		folders(args).forEach(check);
	} else if (command == 'new') {
		await create(...args);
	} else {
		console.log('Use: build <path> ... | check <path> ... | new <path> <code> <name> [locale]');
		process.exitCode = 1;
	}
} catch (error) {
	console.error(error.message);
	process.exitCode = 1;
}
