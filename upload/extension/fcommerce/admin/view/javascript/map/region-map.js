/**
 * Region map of the dashboard: the chosen countries, split into their regions (states, prefectures, provinces),
 * coloured by orders or sales. Plain SVG, no library.
 *
 * Shapes: regions/<ISO>.json, made by tools/map-data/build.mjs. Each region has the zone code of the shop's zone
 * list, and its outline as rings of whole numbers of 1/1000 degree, each point given as the change from the last.
 */
(function () {
	'use strict';

	var SVG = 'http://www.w3.org/2000/svg';
	var files = {};

	function load(asset, version, iso) {
		if (!files[iso]) {
			files[iso] = fetch(asset + 'regions/' + encodeURIComponent(iso) + '.json?v=' + encodeURIComponent(version), { credentials: 'same-origin' }).then(function (response) {
				if (!response.ok) {
					throw new Error(response.status);
				}

				return response.json();
			}).catch(function () {
				delete files[iso];

				return null;
			});
		}

		return files[iso];
	}

	// Mercator, in degrees so the numbers stay readable
	function project(lon, lat) {
		lat = Math.max(-85, Math.min(85, lat));

		return [lon, -180 / Math.PI * Math.log(Math.tan(Math.PI / 4 + lat * Math.PI / 360))];
	}

	function decode(ring) {
		var points = [];
		var x = 0;
		var y = 0;

		for (var i = 0; i + 1 < ring.length; i += 2) {
			x += ring[i];
			y += ring[i + 1];

			points.push(project(x / 1000, y / 1000));
		}

		return points;
	}

	function element(name, attributes) {
		var node = document.createElementNS(SVG, name);

		for (var key in attributes) {
			node.setAttribute(key, attributes[key]);
		}

		return node;
	}

	function html(name, className, text) {
		var node = document.createElement(name);

		if (className) {
			node.className = className;
		}

		if (text !== undefined) {
			node.textContent = text;
		}

		return node;
	}

	function plain(text) {
		return String(text || '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '');
	}

	/**
	 * @param {HTMLElement} root
	 * @param {Object}      options asset, version, text, metric ('total' or 'value'), data (from map.map)
	 */
	function RegionMap(root, options) {
		this.root = root;
		this.options = options;
		this.view = null;
	}

	RegionMap.prototype.render = function () {
		var self = this;
		var options = this.options;
		var data = options.data || { countries: [], zones: {} };
		var countries = data.countries || [];

		return Promise.all(countries.map(function (country) {
			return country.map ? load(options.asset, options.version, country.iso) : Promise.resolve(null);
		})).then(function (shapes) {
			self.draw(countries, shapes, data.zones || {});
		});
	};

	RegionMap.prototype.draw = function (countries, shapes, zones) {
		var self = this;
		var text = this.options.text;
		var metric = this.options.metric == 'value' ? 'value' : 'total';
		var root = this.root;

		root.textContent = '';

		// Orders by zone code, and by zone name for a shop whose codes differ from the map's
		var regions = [];
		var rows = [];
		var max = 0;

		countries.forEach(function (country, index) {
			var list = zones[country.iso] || [];
			var shape = shapes[index];
			var byCode = {};
			var byName = {};

			list.forEach(function (row) {
				row.country = country.name;
				row.drawn = false;
				rows.push(row);

				if (row.code) {
					byCode[row.code] = row;
				}

				if (row.name) {
					byName[plain(row.name)] = row;
				}
			});

			if (!shape) {
				return;
			}

			shape.regions.forEach(function (region) {
				var row = (region.code && byCode[region.code]) || byName[plain(region.name)] || null;

				if (row) {
					row.drawn = true;
					max = Math.max(max, row[metric]);
				}

				regions.push({ country: country, region: region, row: row, rings: region.shape.map(decode) });
			});
		});

		var wrap = html('div', 'fc-region-map');
		var stage = html('div', 'fc-region-map-stage');

		wrap.appendChild(stage);
		root.appendChild(wrap);

		if (!regions.length) {
			stage.appendChild(html('div', 'fc-region-map-empty', text.no_map));
		} else {
			this.drawMap(stage, regions, max, metric);
		}

		// Top regions, then orders the map cannot show (no zone, or a zone without a shape)
		var side = html('div', 'fc-region-map-side');
		var drawn = rows.filter(function (row) { return row.drawn; }).sort(function (a, b) { return b[metric] - a[metric]; });
		var other = rows.filter(function (row) { return !row.drawn; });

		if (!rows.length) {
			side.appendChild(html('p', 'text-muted small mb-0', text.no_orders));
		}

		if (drawn.length) {
			side.appendChild(html('div', 'fc-region-map-title', text.top));
			side.appendChild(this.table(drawn.slice(0, 6), countries.length > 1));
		}

		if (other.length) {
			side.appendChild(html('div', 'fc-region-map-title', text.not_on_map));

			other.forEach(function (row) {
				if (!row.name) {
					row.name = text.no_region;
				}
			});

			side.appendChild(this.table(other, countries.length > 1));
		}

		countries.forEach(function (country, index) {
			if (!shapes[index]) {
				side.appendChild(html('p', 'text-muted small mb-1', text.no_map_for.replace('%s', country.name)));
			}
		});

		var sources = {};

		shapes.forEach(function (shape) {
			if (shape && shape.source) {
				sources[shape.source] = true;
			}
		});

		if (Object.keys(sources).length) {
			side.appendChild(html('div', 'fc-region-map-source', text.source.replace('%s', Object.keys(sources).join('; '))));
		}

		wrap.appendChild(side);
	};

	RegionMap.prototype.table = function (rows, withCountry) {
		var text = this.options.text;
		var table = html('table', 'table table-sm small mb-2');
		var head = html('tr');

		[text.region, text.order, text.sale].forEach(function (label, i) {
			var th = html('th', i ? 'text-end' : '', label);

			head.appendChild(th);
		});

		var thead = html('thead');

		thead.appendChild(head);
		table.appendChild(thead);

		var tbody = html('tbody');

		rows.forEach(function (row) {
			var tr = html('tr');
			var name = html('td', '', row.name);

			if (withCountry) {
				name.appendChild(html('span', 'text-muted', ' · ' + row.country));
			}

			tr.appendChild(name);
			tr.appendChild(html('td', 'text-end', String(row.total)));
			tr.appendChild(html('td', 'text-end text-nowrap', row.amount));
			tbody.appendChild(tr);
		});

		table.appendChild(tbody);

		return table;
	};

	RegionMap.prototype.drawMap = function (stage, regions, max, metric) {
		var self = this;
		var text = this.options.text;

		// Bounds of everything drawn
		var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;

		regions.forEach(function (item) {
			item.rings.forEach(function (ring) {
				ring.forEach(function (p) {
					if (p[0] < minX) minX = p[0];
					if (p[0] > maxX) maxX = p[0];
					if (p[1] < minY) minY = p[1];
					if (p[1] > maxY) maxY = p[1];
				});
			});
		});

		var width = Math.max(maxX - minX, 0.01);
		var height = Math.max(maxY - minY, 0.01);
		var pad = Math.max(width, height) * 0.03;

		// Drawn 1000 units wide, so paths need few decimals
		var scale = 1000 / (width + pad * 2);
		var W = 1000;
		var H = Math.round((height + pad * 2) * scale);

		var box = { x: 0, y: 0, w: W, h: H };
		var full = { x: 0, y: 0, w: W, h: H };

		var svg = element('svg', { viewBox: '0 0 ' + W + ' ' + H, preserveAspectRatio: 'xMidYMid meet', role: 'img', 'aria-label': text.title });

		svg.classList.add('fc-region-map-svg');

		// Taller for tall countries, within limits
		var ratio = H / W;

		stage.style.height = Math.round(Math.max(260, Math.min(480, stage.clientWidth * ratio))) + 'px';

		var group = element('g', {});

		regions.forEach(function (item) {
			var d = '';

			item.rings.forEach(function (ring) {
				ring.forEach(function (p, i) {
					d += (i ? 'L' : 'M') + ((p[0] - minX + pad) * scale).toFixed(1) + ' ' + ((p[1] - minY + pad) * scale).toFixed(1);
				});

				d += 'Z';
			});

			var path = element('path', { d: d, 'fill-rule': 'evenodd' });

			path.classList.add('fc-region');

			if (item.row && max > 0) {
				// Square root, so small regions still show colour next to a big one
				var share = Math.round(15 + 85 * Math.sqrt(item.row[metric] / max));

				path.style.fill = 'color-mix(in oklab, var(--chart-1) ' + share + '%, var(--chart-2))';
				path.classList.add('fc-region-active');
			}

			path.addEventListener('pointerenter', function (event) {
				self.tip(event, item);
			});

			path.addEventListener('pointermove', function (event) {
				self.move(event);
			});

			path.addEventListener('pointerleave', function () {
				self.hide();
			});

			group.appendChild(path);
		});

		svg.appendChild(group);
		stage.appendChild(svg);

		// Tooltip
		this.tooltip = html('div', 'fc-region-map-tip');
		stage.appendChild(this.tooltip);

		// Zoom with the buttons, move by dragging
		var tools = html('div', 'fc-region-map-tools btn-group-vertical');

		function apply() {
			svg.setAttribute('viewBox', box.x + ' ' + box.y + ' ' + box.w + ' ' + box.h);
		}

		function zoom(factor, cx, cy) {
			var w = Math.min(full.w, Math.max(full.w / 16, box.w * factor));
			var h = w * full.h / full.w;

			cx = cx === undefined ? box.x + box.w / 2 : cx;
			cy = cy === undefined ? box.y + box.h / 2 : cy;

			box.x = cx - (cx - box.x) * w / box.w;
			box.y = cy - (cy - box.y) * h / box.h;
			box.w = w;
			box.h = h;

			clamp();
			apply();
		}

		function clamp() {
			box.x = Math.min(Math.max(box.x, full.x - box.w * 0.25), full.x + full.w - box.w * 0.75);
			box.y = Math.min(Math.max(box.y, full.y - box.h * 0.25), full.y + full.h - box.h * 0.75);
		}

		[['fa-plus', text.zoom_in, function () { zoom(0.6); }], ['fa-minus', text.zoom_out, function () { zoom(1 / 0.6); }], ['fa-expand', text.reset, function () { box = { x: 0, y: 0, w: W, h: H }; apply(); }]].forEach(function (tool) {
			var button = html('button', 'btn btn-light btn-sm');

			button.type = 'button';
			button.title = tool[1];
			button.setAttribute('aria-label', tool[1]);
			button.appendChild(html('i', 'fa-solid ' + tool[0]));
			button.addEventListener('click', tool[2]);
			tools.appendChild(button);
		});

		stage.appendChild(tools);

		var drag = null;

		svg.addEventListener('pointerdown', function (event) {
			drag = { x: event.clientX, y: event.clientY, bx: box.x, by: box.y, moved: false };
			svg.setPointerCapture(event.pointerId);
		});

		svg.addEventListener('pointermove', function (event) {
			if (!drag) {
				return;
			}

			var rect = svg.getBoundingClientRect();
			var unit = Math.max(box.w / rect.width, box.h / rect.height);

			if (Math.abs(event.clientX - drag.x) + Math.abs(event.clientY - drag.y) > 3) {
				drag.moved = true;
				svg.classList.add('fc-dragging');
				self.hide();
			}

			box.x = drag.bx - (event.clientX - drag.x) * unit;
			box.y = drag.by - (event.clientY - drag.y) * unit;

			clamp();
			apply();
		});

		['pointerup', 'pointercancel'].forEach(function (name) {
			svg.addEventListener(name, function () {
				drag = null;
				svg.classList.remove('fc-dragging');
			});
		});

		svg.addEventListener('dblclick', function (event) {
			var rect = svg.getBoundingClientRect();
			var unit = Math.max(box.w / rect.width, box.h / rect.height);
			var offsetX = (rect.width - box.w / unit) / 2;
			var offsetY = (rect.height - box.h / unit) / 2;

			zoom(0.5, box.x + (event.clientX - rect.left - offsetX) * unit, box.y + (event.clientY - rect.top - offsetY) * unit);
		});
	};

	RegionMap.prototype.tip = function (event, item) {
		var text = this.options.text;
		var tip = this.tooltip;

		tip.textContent = '';
		tip.appendChild(html('strong', '', item.row ? item.row.name : item.region.name));

		if (this.options.data.countries.length > 1) {
			tip.appendChild(html('span', 'text-muted', ' · ' + item.country.name));
		}

		tip.appendChild(html('div', '', text.order + ' ' + (item.row ? item.row.total : 0)));

		if (item.row) {
			tip.appendChild(html('div', '', text.sale + ' ' + item.row.amount));
		}

		tip.style.display = 'block';

		this.move(event);
	};

	RegionMap.prototype.move = function (event) {
		var tip = this.tooltip;

		if (!tip || tip.style.display != 'block') {
			return;
		}

		var rect = tip.parentNode.getBoundingClientRect();
		var x = event.clientX - rect.left + 12;
		var y = event.clientY - rect.top + 12;

		if (x + tip.offsetWidth > rect.width) {
			x = event.clientX - rect.left - tip.offsetWidth - 12;
		}

		if (y + tip.offsetHeight > rect.height) {
			y = event.clientY - rect.top - tip.offsetHeight - 12;
		}

		tip.style.left = Math.max(0, x) + 'px';
		tip.style.top = Math.max(0, y) + 'px';
	};

	RegionMap.prototype.hide = function () {
		if (this.tooltip) {
			this.tooltip.style.display = 'none';
		}
	};

	window.FcRegionMap = RegionMap;
})();
