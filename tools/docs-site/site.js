(function () {
	var root = document.documentElement;
	var t = document.querySelector('[data-theme]');
	if (t) t.addEventListener('click', function () {
		var next = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
		root.dataset.bsTheme = next;
		try { localStorage.setItem('fc-theme', next); } catch (e) {}
	});

	var m = document.querySelector('[data-menu]'), side = document.querySelector('.side');
	if (m && side) m.addEventListener('click', function () {
		var open = side.classList.toggle('open');
		m.setAttribute('aria-expanded', open ? 'true' : 'false');
	});

	document.querySelectorAll('.prose pre').forEach(function (pre) {
		var b = document.createElement('button');
		b.type = 'button'; b.className = 'copy'; b.textContent = 'Copy';
		b.addEventListener('click', function () {
			navigator.clipboard.writeText(pre.innerText.replace(/\nCopy$/, '')).then(function () {
				b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
			});
		});
		pre.appendChild(b);
	});

	document.querySelectorAll('[data-filter]').forEach(function (input) {
		var table = document.getElementById(input.dataset.filter);
		if (!table) return;
		input.addEventListener('input', function () {
			var q = input.value.trim().toLowerCase();
			var d = table.closest('details'); if (d && q) d.open = true;
			table.querySelectorAll('tbody tr').forEach(function (tr) {
				tr.hidden = q && tr.textContent.toLowerCase().indexOf(q) < 0;
			});
		});
	});

	var links = document.querySelectorAll('.toc a[href^="#"]');
	if (links.length && 'IntersectionObserver' in window) {
		var map = {};
		links.forEach(function (a) { map[a.getAttribute('href').slice(1)] = a; });
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (e) {
				if (e.isIntersecting && map[e.target.id]) {
					links.forEach(function (a) { a.classList.remove('active'); });
					map[e.target.id].classList.add('active');
				}
			});
		}, { rootMargin: '0px 0px -75% 0px' });
		Object.keys(map).forEach(function (id) { var el = document.getElementById(id); if (el) io.observe(el); });
	}
})();
