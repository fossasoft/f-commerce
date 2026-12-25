/*
 * Pages of the Page Builder: tabs, the pictures of a product and its bar on phones. Loaded only where a page has them.
 * Without this script everything is still there to read and to buy.
 */
(function() {
'use strict';

const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;

/* A link to something in a closed tab, or behind a closed title, opens it first */

function reveal(id) {
	const target = id ? document.getElementById(id) : null;

	for (let node = target; node; node = node.parentElement) {
		if (node.matches('.tab-pane:not(.active)')) {
			const label = document.querySelector('[data-bs-toggle="tab"][data-bs-target="#' + node.id + '"]');

			if (label) {
				label.click();
			}
		} else if (node.matches('details:not([open])')) {
			node.open = true;
		}
	}

	return target;
}

const named = (hash) => {
	try {
		return decodeURIComponent(hash.slice(1));
	} catch (error) {
		return '';
	}
};

document.addEventListener('click', (event) => {
	const link = event.target.closest('a[href*="#"]');

	if (link && link.origin === location.origin && link.pathname === location.pathname && link.search === location.search) {
		reveal(named(link.hash));
	}
});

// The browser was here before the tab was open
const arrive = () => {
	const target = location.hash.length > 1 ? document.getElementById(named(location.hash)) : null;

	if (target && target.closest('.tab-pane:not(.active),details:not([open])')) {
		reveal(target.id);
		target.scrollIntoView();
	}
};

addEventListener('load', arrive);
addEventListener('hashchange', arrive);

/* A tab can be hidden on some screens. The open one is always one that is there. */

const present = () => document.querySelectorAll('.fcb-tabs-bar').forEach((bar) => {
	const labels = Array.from(bar.querySelectorAll('[data-bs-toggle="tab"]'));
	const open = labels.find((label) => label.classList.contains('active'));

	if (!open || !open.offsetParent) {
		const next = labels.find((label) => label.offsetParent);

		// In a tab that is closed itself nothing can be seen yet
		if (next) {
			next.click();
		}
	}
});

['(max-width:767.98px)', '(min-width:1024px)'].forEach((width) => matchMedia(width).addEventListener('change', present));
document.addEventListener('shown.bs.tab', present);
present();

/* Pictures: the small ones and the dots move the row */

document.addEventListener('click', (event) => {
	const small = event.target.closest('[data-fc-shot]');

	if (small) {
		const row = small.closest('.fcb-gallery').querySelector('.fcb-shots');
		const shot = row.children[Number(small.dataset.fcShot)];

		row.scrollTo({left: shot.offsetLeft, behavior: calm ? 'auto' : 'smooth'});
	}
});

document.querySelectorAll('.fcb-gallery').forEach((gallery) => {
	const row = gallery.querySelector('.fcb-shots');
	const buttons = Array.from(gallery.querySelectorAll('[data-fc-shot]'));

	if (buttons.length) {
		row.addEventListener('scroll', () => {
			const now = Math.round(Math.abs(row.scrollLeft) / row.clientWidth);

			buttons.forEach((button, i) => i === now ? button.setAttribute('aria-current', 'true') : button.removeAttribute('aria-current'));
		}, {passive: true});
	}

	if (gallery.matches('[data-fc-zoom]') && window.jQuery && jQuery.fn.magnificPopup) {
		jQuery(row).magnificPopup({type: 'image', delegate: 'a', gallery: {enabled: true}});
	}
});

/* A subscription says what it costs */

document.addEventListener('change', (event) => {
	if (event.target.matches('[data-fc-plans]')) {
		event.target.parentNode.querySelectorAll('[data-fc-plan]').forEach((plan) => { plan.hidden = plan.dataset.fcPlan !== event.target.value; });
	}
});

/* A long description is folded. It has no height yet while its tab is closed. */

document.querySelectorAll('[data-fc-fold]').forEach((text) => {
	const button = text.parentNode.querySelector('[data-fc-unfold]');

	const watch = new ResizeObserver(() => {
		if (text.scrollHeight) {
			watch.disconnect();

			if (text.scrollHeight > 400) {
				text.classList.add('is-folded');
				button.hidden = false;
			}
		}
	});

	watch.observe(text);

	const open = () => { text.classList.remove('is-folded'); button.hidden = true; };

	button.addEventListener('click', () => { open(); text.tabIndex = -1; text.focus({preventScroll: true}); });
	text.addEventListener('focusin', open);
});

/* The bar on phones is there while the button to buy is not */

const bar = document.querySelector('[data-fc-bar]');
const buy = document.getElementById('button-cart');

if (bar && buy) {
	new IntersectionObserver((entries) => {
		const entry = entries[entries.length - 1];

		bar.hidden = entry.isIntersecting;
		document.body.style.paddingBottom = !bar.hidden && bar.offsetHeight ? bar.offsetHeight + 'px' : '';
	}).observe(buy);
}
})();
