// Builds the region shapes of the dashboard map:
// upload/extension/fcommerce/admin/view/javascript/map/regions/<ISO>.json, one file for each country, and index.json.
//
// Shapes come from Natural Earth (public domain), and for Cyprus from geoBoundaries (OpenStreetMap, ODbL), because
// Natural Earth has no Kyrenia district. Each shape is matched to a zone of the installer's zone list
// (install/fcommerce-en-gb.sql), so orders find their region by zone code.
//
//   cd tools/map-data && npm install && node build.mjs
//
// Downloads go to sources/ (not committed). A report of zones without a shape is written to sources/report.txt.
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import mapshaper from 'mapshaper';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '../..');
const out = path.join(root, 'upload/extension/fcommerce/admin/view/javascript/map/regions');
const sources = path.join(here, 'sources');

const SOURCES = {
	ne: {
		file: 'ne_10m_admin_1_states_provinces.geojson',
		url: 'https://raw.githubusercontent.com/nvkelso/natural-earth-vector/v5.1.2/geojson/ne_10m_admin_1_states_provinces.geojson'
	},
	cy: {
		file: 'geoBoundaries-CYP-ADM1.geojson',
		url: 'https://www.geoboundaries.org/data/snapshots/1c423398df24ddf6e730b116567d2181c9782778d0459c3f3b76ca2f9f12b6bc/gbOpen/CYP/ADM1/geoBoundaries-CYP-ADM1.geojson'
	}
};

const ATTRIBUTION = {
	ne: 'Natural Earth',
	cy: 'geoBoundaries, © OpenStreetMap contributors (ODbL)'
};

// Coordinates are stored as whole numbers of 1/SCALE degree
const SCALE = 1000;

async function source(key) {
	const file = path.join(sources, SOURCES[key].file);

	if (!fs.existsSync(file)) {
		fs.mkdirSync(sources, { recursive: true });

		console.log('Downloading ' + SOURCES[key].url);

		const response = await fetch(SOURCES[key].url);

		if (!response.ok) {
			throw new Error('Download failed: ' + response.status);
		}

		fs.writeFileSync(file, Buffer.from(await response.arrayBuffer()));
	}

	return JSON.parse(fs.readFileSync(file, 'utf8'));
}

// The zone list of the installer: { GR: [{ code, name }] }
function zones() {
	const sql = fs.readFileSync(path.join(root, 'upload/install/fcommerce-en-gb.sql'), 'utf8');

	const rows = (table) => {
		const list = [];
		const re = new RegExp('INSERT INTO `fc_' + table + '` \\(([^)]*)\\)\\s*VALUES\\s*([\\s\\S]*?\\));\\s*$', 'gm');

		for (const m of sql.matchAll(re)) {
			const columns = m[1].split(',').map((c) => c.trim().replace(/`/g, ''));
			const tuple = /\(((?:'(?:[^'\\]|\\.|'')*'|[^)'])*)\)/g;

			for (const t of m[2].matchAll(tuple)) {
				const values = [...t[1].matchAll(/'((?:[^'\\]|\\.|'')*)'|(-?[\d.]+|NULL)/g)].map((v) => v[1] !== undefined ? v[1].replace(/\\'|''/g, "'").replace(/\\\\/g, '\\') : v[2]);
				const row = {};

				columns.forEach((c, i) => { row[c] = values[i]; });
				list.push(row);
			}
		}

		return list;
	};

	const iso = {};

	for (const c of rows('country')) {
		iso[c.country_id] = c.iso_code_2;
	}

	const name = {};

	for (const d of rows('zone_description')) {
		if (d.language_id == '1') {
			name[d.zone_id] = decode(d.name);
		}
	}

	const list = {};

	for (const z of rows('zone')) {
		const country = iso[z.country_id];

		if (country) {
			(list[country] ||= []).push({ code: z.code, name: name[z.zone_id] || z.code });
		}
	}

	return list;
}

function decode(text) {
	return String(text).replace(/&#39;/g, "'").replace(/&quot;/g, '"').replace(/&amp;/g, '&');
}

const WORDS = /\b(the|of|region|regione|province|provincia|provinz|state|estado|district|county|prefecture|department|departement|governorate|muhafazah|oblast|kray|krai|republic|municipality|municipio|voivodeship|canton|autonomous|community|comunidad|parish|division|territory|capital|federal|metropolitan|city|zone)\b/g;

function norm(text) {
	return decode(text || '')
		.normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
		.toLowerCase()
		.replace(/&/g, ' and ')
		.replace(/[-_'’.,()/]/g, ' ')
		.replace(WORDS, ' ')
		.replace(/[^a-z0-9]/g, '');
}

// A name without accents, spaces or signs, but with every word
function plain(text) {
	return decode(text || '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '');
}

// Names and codes a shape is known by
function keys(p) {
	// Its own names, then names from other sources, which are sometimes those of the wider region
	const names = new Set();
	const other = new Set();

	for (const [set, fields] of [[names, ['name', 'name_en', 'name_local', 'name_alt', 'shapeName']], [other, ['woe_name', 'gn_name', 'gns_name', 'name_de', 'name_fr', 'name_it', 'name_es', 'name_pt']]]) {
		for (const field of fields) {
			for (const part of String(p[field] || '').split('|')) {
				const n = norm(part);

				if (n.length > 1 && !names.has(n)) {
					set.add(n);
				}
			}
		}
	}

	const exact = new Set(['name', 'name_en', 'name_local', 'name_alt', 'shapeName'].flatMap((field) => String(p[field] || '').split('|').map(plain)).filter((n) => n.length > 1));

	const iso = new Set();
	const code = String(p.iso_3166_2 || p.shapeISO || '').toUpperCase();

	if (/^[A-Z]{2}-[A-Z0-9]{1,3}$/.test(code)) {
		iso.add(code);
		iso.add(code.slice(3));
	}

	const codes = new Set();

	for (const field of ['postal', 'code_hasc', 'abbrev']) {
		const value = String(p[field] || '').toUpperCase().replace(/^[A-Z]{2}\./, '').replace(/\.$/, '');

		if (/^[A-Z0-9]{1,4}$/.test(value)) {
			codes.add(value);
		}
	}

	return { names, other, exact, iso, codes };
}

// Gives each shape the zone it stands for. Every pair of shape and zone gets a score: the same name counts most,
// then the ISO 3166-2 code (most of the zone list uses it), then a postal or HASC code, then one name inside the
// other. The best pairs are taken first, each shape and each zone once. Two shapes may share a zone only when
// both carry its exact name (a region Natural Earth draws in two parts).
function match(features, list) {
	const zoneNames = list.map((z) => norm(z.name));
	const zonePlain = list.map((z) => plain(z.name));
	const info = features.map((f) => keys(f.properties));
	const pairs = [];

	info.forEach((k, i) => {
		list.forEach((z, j) => {
			const code = String(z.code).toUpperCase();
			const name = k.names.has(zoneNames[j]) || k.other.has(zoneNames[j]);
			let score = 0;

			if (k.names.has(zoneNames[j])) {
				score += 8;
			} else if (name) {
				score += 6;
			}

			// The whole name, word for word: Maputo before Maputo (city)
			const exact = k.exact.has(zonePlain[j]);

			if (exact) {
				score += 1;
			}

			if (k.iso.has(code)) {
				score += 4;
			}

			if (k.codes.has(code)) {
				score += 2;
			}

			if (!name && zoneNames[j].length >= 5 && [...k.names, ...k.other].some((n) => n.length >= 5 && (n.includes(zoneNames[j]) || zoneNames[j].includes(n)))) {
				score += 1;
			}

			if (score) {
				pairs.push({ i, j, score, exact });
			}
		});
	});

	pairs.sort((a, b) => b.score - a.score);

	const result = new Array(features.length).fill(null);
	const owner = new Map();

	// Repeated until nothing changes: a tie can settle once the other zone has found its own shape
	for (let changed = true; changed;) {
		changed = false;

		for (const pair of pairs) {
			if (result[pair.i]) {
				continue;
			}

			const taken = owner.has(pair.j);

			// Another free zone with the same score: a tie, so the shape waits rather than guess. A taken zone also
			// gives way to a free one with the same score.
			if (pairs.some((q) => q.i == pair.i && q.j != pair.j && q.score == pair.score && !owner.has(q.j))) {
				continue;
			}

			// A zone already taken is shared only by shapes with its exact name (one region drawn in two parts)
			if (taken && !(pair.exact && owner.get(pair.j).exact)) {
				continue;
			}

			// A higher score for this shape that is still open waits for its turn
			if (pairs.some((q) => q.i == pair.i && q.score > pair.score && (!owner.has(q.j) || (q.exact && owner.get(q.j).exact)))) {
				continue;
			}

			result[pair.i] = list[pair.j];
			changed = true;

			if (!owner.has(pair.j)) {
				owner.set(pair.j, pair);
			}
		}
	}

	return result;
}

// Keeps a country that crosses the 180° line in one piece (Russia, Fiji, the Aleutians)
function dateline(rings) {
	const width = (list) => {
		let min = Infinity;
		let max = -Infinity;

		for (const ring of list) {
			for (const [x] of ring) {
				min = Math.min(min, x);
				max = Math.max(max, x);
			}
		}

		return max - min;
	};

	if (width(rings.map((r) => r.ring)) <= 180) {
		return;
	}

	for (const shift of [360, -360]) {
		const moved = rings.map((r) => {
			const mean = r.ring.reduce((s, [x]) => s + x, 0) / r.ring.length;

			return (shift > 0 ? mean < 0 : mean > 0) ? r.ring.map(([x, y]) => [x + shift, y]) : r.ring;
		});

		if (width(moved) < 180) {
			rings.forEach((r, i) => { r.ring.splice(0, r.ring.length, ...moved[i]); });

			return;
		}
	}
}

// [x0, y0, dx1, dy1, ...] in 1/SCALE degrees
function encode(ring) {
	const list = [];
	let px = 0;
	let py = 0;

	ring.forEach(([lon, lat], i) => {
		const x = Math.round(lon * SCALE);
		const y = Math.round(lat * SCALE);

		if (i && x == px && y == py) {
			return;
		}

		list.push(x - px, y - py);
		px = x;
		py = y;
	});

	return list;
}

async function simplify(collection) {
	const output = await mapshaper.applyCommands('-i in.json -simplify visvalingam weighted resolution=1200x1200 keep-shapes -o out.json precision=0.0001 format=geojson', { 'in.json': collection });

	return JSON.parse(output['out.json']);
}

const ne = await source('ne');
const cy = await source('cy');
const list = zones();

const byCountry = {};

for (const f of ne.features) {
	// The country of the ISO 3166-2 code, where the map's country differs (Crimea and Sevastopol are Ukraine's)
	const code = String(f.properties.iso_3166_2 || '');
	const iso = /^[A-Z]{2}-/.test(code) ? code.slice(0, 2) : String(f.properties.iso_a2 || '');

	if (/^[A-Z]{2}$/.test(iso) && f.geometry) {
		(byCountry[iso] ||= { source: 'ne', features: [] }).features.push(f);
	}
}

byCountry.CY = { source: 'cy', features: cy.features };

fs.mkdirSync(out, { recursive: true });

for (const file of fs.readdirSync(out)) {
	if (file.endsWith('.json')) {
		fs.unlinkSync(path.join(out, file));
	}
}

const index = {};
const report = [];

for (const iso of Object.keys(byCountry).sort()) {
	const country = byCountry[iso];
	const simple = await simplify({ type: 'FeatureCollection', features: country.features });
	const features = simple.features.filter((f) => f.geometry);
	const zoneList = list[iso] || [];
	const matched = match(features, zoneList);

	const regions = [];
	const rings = [];

	features.forEach((f, i) => {
		const polygons = f.geometry.type == 'Polygon' ? [f.geometry.coordinates] : f.geometry.type == 'MultiPolygon' ? f.geometry.coordinates : [];
		const shape = [];

		for (const polygon of polygons) {
			for (const ring of polygon) {
				if (ring.length >= 4) {
					const item = { ring: ring.map(([x, y]) => [x, y]) };

					rings.push(item);
					shape.push(item);
				}
			}
		}

		if (!shape.length) {
			return;
		}

		const p = f.properties;
		const zone = matched[i];

		regions.push({ zone, name: zone ? zone.name : decode(p.name_en || p.name || p.shapeName || ''), shape });
	});

	dateline(rings);

	const data = {
		iso,
		source: ATTRIBUTION[country.source],
		regions: regions.map((r) => ({ code: r.zone ? r.zone.code : null, name: r.name, shape: r.shape.map((item) => encode(item.ring)) }))
	};

	fs.writeFileSync(path.join(out, iso + '.json'), JSON.stringify(data));

	const zonesMatched = new Set(regions.filter((r) => r.zone).map((r) => r.zone));

	index[iso] = { regions: regions.length, zones: zonesMatched.size };

	const missing = zoneList.filter((z) => !zonesMatched.has(z));
	const loose = regions.filter((r) => !r.zone).map((r) => r.name);

	report.push(iso + ': ' + regions.length + ' shapes, ' + zonesMatched.size + ' of ' + zoneList.length + ' zones' + (missing.length ? '\n  zones without a shape: ' + missing.map((z) => z.code + ' ' + z.name).join(', ') : '') + (loose.length ? '\n  shapes without a zone: ' + loose.join(', ') : ''));
}

fs.writeFileSync(path.join(out, 'index.json'), JSON.stringify(index));
fs.writeFileSync(path.join(sources, 'report.txt'), report.join('\n') + '\n');

const size = fs.readdirSync(out).reduce((s, f) => s + fs.statSync(path.join(out, f)).size, 0);

console.log(Object.keys(index).length + ' countries, ' + Math.round(size / 1024) + ' KB. Report: ' + path.relative(process.cwd(), path.join(sources, 'report.txt')));
