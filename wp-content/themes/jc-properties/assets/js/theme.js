/* JC Properties theme: sticky header shadow + mobile menu. */
(function () {
	'use strict';
	var header = document.querySelector('[data-jct-header]');
	var burger = document.querySelector('[data-jct-burger]');
	var nav = document.querySelector('[data-jct-nav]');

	if (header) {
		var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 4); };
		window.addEventListener('scroll', onScroll, { passive: true });
		onScroll();
	}
	if (burger && nav) {
		var set = function (open) {
			if (open && header) {
				// Open the panel right under the header, wherever the header currently sits.
				var bottom = Math.max(0, Math.round(header.getBoundingClientRect().bottom));
				nav.style.top = bottom + 'px';
				nav.style.height = (window.innerHeight - bottom) + 'px';
			}
			burger.setAttribute('aria-expanded', open ? 'true' : 'false');
			nav.classList.toggle('is-open', open);
			document.documentElement.style.overflow = open ? 'hidden' : '';
		};
		burger.addEventListener('click', function () { set(burger.getAttribute('aria-expanded') !== 'true'); });
		nav.addEventListener('click', function (e) { if (e.target.closest('a')) { set(false); } });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { set(false); } });
		// Back button can restore the page with the menu still open; close it.
		window.addEventListener('pageshow', function (e) { if (e.persisted) { set(false); } });
		window.addEventListener('resize', function () {
			if (window.innerWidth > 960) {
				set(false);
				nav.style.top = '';
				nav.style.height = '';
			}
		});
	}
})();
