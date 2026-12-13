/**
 * JC Rentals front end: explore (search + list + map), quick-book modal,
 * booking widget, availability calendar, gallery lightbox, contact form.
 */
(function () {
	'use strict';

	var C = window.JCR || {};
	var I = C.i18n || {};
	var U = window.JCRCal ? window.JCRCal.util : null;
	var props = {};

	/* Utilities ------------------------------------------------------------ */

	function ic(n) { return (C.icons && C.icons[n]) || ''; }
	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function money(v, cur) {
		v = +v;
		var dec = Math.round(v) === v ? 0 : 2;
		return (cur || C.currency || '') + v.toLocaleString(undefined, { minimumFractionDigits: dec, maximumFractionDigits: dec });
	}
	function fmt(d) { return d ? U.fmtShort.format(U.parse(d)) : ''; }
	function field(form, name) { var el = form.querySelector('[name="' + name + '"]'); return el ? el.value.trim() : ''; }
	function api(path, opts) {
		opts = opts || {};
		var headers = Object.assign({ Accept: 'application/json' }, opts.headers || {});
		// Works with pretty permalinks (/wp-json/...) and without them (?rest_route=...).
		var parts = path.split('?');
		var url = C.rest + parts[0];
		if (parts[1]) { url += (url.indexOf('?') === -1 ? '?' : '&') + parts[1]; }
		return fetch(url, Object.assign({}, opts, { headers: headers, credentials: 'same-origin' })).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { throw j; }
				return j;
			});
		});
	}
	function post(path, data) {
		return api(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) });
	}
	function waLink(p) {
		if (!C.whatsapp) { return ''; }
		return 'https://wa.me/' + C.whatsapp + '?text=' + encodeURIComponent((I.whatsappMsg || "Hi! I'm interested in") + ' ' + p.title + ' ' + p.url);
	}
	function isInquiry(p) { return p.purpose === 'sale' || (p.status && p.status.code === 'rented'); }
	function registerJSON(scope) {
		(scope || document).querySelectorAll('script.jcr-json').forEach(function (s) {
			if (s.__jcrRead) { return; }
			s.__jcrRead = true;
			try {
				var d = JSON.parse(s.textContent);
				s.__jcrData = d;
				(d.props || []).forEach(function (p) { props[p.id] = Object.assign(props[p.id] || {}, p); });
			} catch (e) { /* ignore */ }
		});
	}
	function dataFor(root) {
		var s = root.querySelector('script.jcr-json');
		if (!s) { return null; }
		registerJSON(root);
		return s.__jcrData || null;
	}
	function toast(text) {
		var t = document.createElement('div');
		t.className = 'jcr-toast';
		t.textContent = text;
		document.body.appendChild(t);
		setTimeout(function () { t.classList.add('is-out'); }, 1800);
		setTimeout(function () { t.remove(); }, 2300);
	}

	/* Map ------------------------------------------------------------------- */

	function popupHtml(p) {
		var img = p.images && p.images[0] ? '<a href="' + esc(p.url) + '" class="jcr-pop__img"><img src="' + esc(p.images[0]) + '" alt=""></a>' : '';
		var cta = isInquiry(p) ? I.inquire : I.book;
		return '<div class="jcr-pop">' + img + '<div class="jcr-pop__body">'
			+ '<span class="jcr-chip jcr-chip--inline jcr-chip--' + esc(p.status.code) + '">' + esc(p.status.label) + '</span>'
			+ '<a class="jcr-pop__title" href="' + esc(p.url) + '">' + esc(p.title) + '</a>'
			+ (p.facts ? '<div class="jcr-pop__facts">' + esc(p.facts) + '</div>' : '')
			+ '<div class="jcr-pop__price">' + p.price_html + '</div>'
			+ '<div class="jcr-pop__actions"><a class="jcr-btn jcr-btn--sm jcr-btn--ghost" href="' + esc(p.url) + '">' + esc(I.viewDetails) + '</a>'
			+ '<button type="button" class="jcr-btn jcr-btn--sm jcr-btn--primary" data-jcr-book="' + p.id + '">' + esc(cta) + '</button></div>'
			+ '</div></div>';
	}

	function createMap(el, list, opts) {
		opts = opts || {};
		if (!el || el.__jcrMap) { return el && el.__jcrMap; }
		if (!window.L) { el.classList.add('is-unavailable'); return null; }
		var m = C.map || {};
		var map = window.L.map(el, { scrollWheelZoom: false, zoomControl: true }).setView([m.lat || 17.25, m.lng || -88.77], m.zoom || 14);
		window.L.tileLayer(m.tiles || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: m.attribution || '' }).addTo(map);
		el.addEventListener('click', function () { map.scrollWheelZoom.enable(); });
		el.addEventListener('mouseleave', function () { map.scrollWheelZoom.disable(); });

		var group = window.L.featureGroup().addTo(map);
		var markers = {};
		list.forEach(function (p) {
			if (p.lat == null || p.lng == null) { return; }
			var busy = p.status && (p.status.code === 'rented' || p.status.code === 'booked');
			var priced = p.price !== '' && p.price != null;
			var html = opts.single
				? '<span class="jcr-pin jcr-pin--home">' + ic('home') + '</span>'
				: '<span class="jcr-pin' + (priced ? '' : ' jcr-pin--icon') + (p.reduced ? ' is-deal' : '') + (busy ? ' is-busy' : '') + '">' + (priced ? esc(p.short_price) : ic('home')) + '</span>';
			var icon = window.L.divIcon({ className: 'jcr-pin-wrap', html: html, iconSize: null });
			var mk = window.L.marker([p.lat, p.lng], { icon: icon, riseOnHover: true, title: p.title, keyboard: true });
			if (!opts.single) {
				mk.bindPopup(function () { return popupHtml(props[p.id] || p); }, { maxWidth: 290, minWidth: 260, className: 'jcr-popup', autoPanPadding: [24, 24] });
			}
			mk.addTo(group);
			markers[p.id] = mk;
		});
		var fit = function () {
			if (opts.single) {
				var only = list[0];
				if (only && only.lat != null) { map.setView([only.lat, only.lng], opts.zoom || 15); }
			} else if (group.getLayers().length) {
				map.fitBounds(group.getBounds().pad(0.2), { maxZoom: 17 });
			}
		};
		// When price pins overlap: merge them into an "N properties" pin that zooms in on click.
		// Fully zoomed in (e.g. units on one lot), stack them instead.
		var clusterLayer = window.L.layerGroup().addTo(map);
		var declutter = function () {
			clusterLayer.clearLayers();
			if (opts.single || !el.clientWidth) { return; }
			var pts = [];
			group.eachLayer(function (mk) {
				var node = mk.getElement();
				if (!node) { return; }
				node.classList.remove('is-clustered');
				node.style.setProperty('--jcr-dy', '0px');
				var pt = map.latLngToLayerPoint(mk.getLatLng());
				pts.push({ mk: mk, el: node, x: pt.x, y: pt.y });
			});
			var groups = [];
			pts.forEach(function (pt) {
				var g = null;
				for (var i = 0; i < groups.length; i++) {
					if (Math.abs(groups[i].x - pt.x) < 66 && Math.abs(groups[i].y - pt.y) < 28) { g = groups[i]; break; }
				}
				if (!g) { g = { x: pt.x, y: pt.y, items: [] }; groups.push(g); }
				g.items.push(pt);
			});
			var canZoom = map.getZoom() < 17;
			groups.forEach(function (g) {
				if (g.items.length < 2) { return; }
				if (canZoom) {
					var lat = 0;
					var lng = 0;
					g.items.forEach(function (it) {
						var ll = it.mk.getLatLng();
						it.el.classList.add('is-clustered');
						lat += ll.lat;
						lng += ll.lng;
					});
					var n = g.items.length;
					var cm = window.L.marker([lat / n, lng / n], {
						icon: window.L.divIcon({ className: 'jcr-pin-wrap', html: '<span class="jcr-pin jcr-pin--cluster">' + n + ' ' + esc(I.places) + '</span>', iconSize: null }),
						zIndexOffset: 500,
						title: n + ' ' + I.places
					});
					cm.on('click', function () {
						map.fitBounds(window.L.latLngBounds(g.items.map(function (it) { return it.mk.getLatLng(); })).pad(0.8), { maxZoom: 18 });
					});
					clusterLayer.addLayer(cm);
				} else {
					g.items.sort(function (a, b) { return (a.y - b.y) || (a.x - b.x); });
					g.items.forEach(function (it, k) { it.el.style.setProperty('--jcr-dy', (k * 29) + 'px'); });
				}
			});
		};
		map.on('zoomend viewreset', declutter);
		fit();
		declutter();
		if (window.ResizeObserver) {
			var lastW = el.clientWidth;
			new ResizeObserver(function () {
				map.invalidateSize();
				if (!lastW && el.clientWidth) { fit(); }
				lastW = el.clientWidth;
				declutter();
			}).observe(el);
		}
		var apiObj = {
			map: map,
			show: function (ids) {
				var set = {};
				ids.forEach(function (id) { set[id] = true; });
				Object.keys(markers).forEach(function (id) {
					var mk = markers[id];
					if (set[id]) { if (!group.hasLayer(mk)) { group.addLayer(mk); } } else { group.removeLayer(mk); }
				});
				map.closePopup();
				fit();
				declutter();
			},
			highlight: function (id) {
				Object.keys(markers).forEach(function (k) {
					var on = +k === id;
					var node = markers[k].getElement();
					if (node) { node.classList.toggle('is-active', on); }
					markers[k].setZIndexOffset(on ? 1000 : 0);
				});
			},
			fit: fit,
			invalidate: function () { map.invalidateSize(); }
		};
		el.__jcrMap = apiObj;
		return apiObj;
	}

	function initMapBlock(root) {
		if (root.__jcr) { return; }
		root.__jcr = true;
		var d = dataFor(root) || { props: [] };
		var el = root.querySelector('[data-jcr-map]');
		var go = function () { createMap(el, d.props, { single: !!d.single, zoom: +root.getAttribute('data-zoom') || 0 }); };
		if ('IntersectionObserver' in window) {
			var io = new IntersectionObserver(function (entries) {
				if (entries[0].isIntersecting) { io.disconnect(); go(); }
			}, { rootMargin: '300px' });
			io.observe(root);
		} else {
			go();
		}
	}

	/* Explore (search + list + map) ----------------------------------------- */

	function initExplore(root) {
		if (root.__jcr) { return; }
		root.__jcr = true;
		var data = dataFor(root) || { props: [] };
		var f = data.filters || {};
		var state = {
			area: f.area || '',
			type: f.type || '',
			guests: +f.guests || 0,
			checkin: f.checkin || '',
			checkout: f.checkout || '',
			available: data.available ? data.available.map(Number) : null
		};
		var cards = [].slice.call(root.querySelectorAll('.jcr-card'));
		var countEl = root.querySelector('[data-jcr-count]');
		var countLbl = root.querySelector('[data-jcr-count-label]');
		var datesLbl = root.querySelector('[data-jcr-dates-label]');
		var empty = root.querySelector('.jcr-empty');
		var mapEl = root.querySelector('[data-jcr-map]');
		var map = mapEl ? createMap(mapEl, data.props, {}) : null;

		function has(list, v) { return (' ' + list + ' ').indexOf(' ' + v + ' ') !== -1; }
		function matches(c) {
			var id = +c.getAttribute('data-id');
			if (state.area && !has(c.getAttribute('data-area'), state.area)) { return false; }
			if (state.type && !has(c.getAttribute('data-type'), state.type)) { return false; }
			var g = +c.getAttribute('data-guests');
			if (state.guests && g && g < state.guests) { return false; }
			if (state.available && state.available.indexOf(id) === -1) { return false; }
			return true;
		}
		function syncUrl() {
			if (!window.history || !window.URL) { return; }
			var u = new URL(window.location.href);
			['area', 'type', 'guests', 'checkin', 'checkout'].forEach(function (k) {
				if (state[k]) { u.searchParams.set(k, state[k]); } else { u.searchParams.delete(k); }
			});
			window.history.replaceState(null, '', u.toString());
		}
		function apply(push) {
			var ids = [];
			cards.forEach(function (c) {
				var ok = matches(c);
				c.hidden = !ok;
				if (ok) { ids.push(+c.getAttribute('data-id')); }
			});
			if (countEl) { countEl.textContent = ids.length; }
			if (countLbl) { countLbl.textContent = ids.length === 1 ? I.place : I.places; }
			if (datesLbl) { datesLbl.textContent = state.checkin && state.checkout ? ' · ' + fmt(state.checkin) + ' – ' + fmt(state.checkout) : ''; }
			if (empty) { empty.hidden = ids.length > 0; }
			root.querySelectorAll('[data-jcr-type]').forEach(function (b) {
				b.classList.toggle('is-active', b.getAttribute('data-jcr-type') === state.type);
			});
			if (map) { map.show(ids); }
			if (push) { syncUrl(); }
		}
		var seq = 0;
		root.__jcrSet = function (next) {
			Object.assign(state, next);
			if (state.checkin && state.checkout) {
				var mine = ++seq;
				root.classList.add('is-loading');
				api('search?checkin=' + state.checkin + '&checkout=' + state.checkout).then(function (r) {
					if (mine !== seq) { return; }
					state.available = (r.ids || []).map(Number);
					apply(true);
				}).catch(function () { apply(true); }).then(function () { root.classList.remove('is-loading'); });
			} else {
				state.available = null;
				apply(true);
			}
		};

		root.addEventListener('click', function (e) {
			var chip = e.target.closest('[data-jcr-type]');
			if (chip) {
				state.type = chip.getAttribute('data-jcr-type');
				apply(true);
				return;
			}
			if (e.target.closest('[data-jcr-reset]')) {
				document.querySelectorAll('form.jcr-search').forEach(function (fm) { if (fm.__jcrReset) { fm.__jcrReset(); } });
				state.type = '';
				root.__jcrSet({ area: '', guests: 0, checkin: '', checkout: '' });
				return;
			}
			var toggle = e.target.closest('[data-jcr-toggle]');
			if (toggle) {
				var on = root.classList.toggle('show-map');
				toggle.querySelector('span').textContent = on ? I.showList : I.showMap;
				toggle.innerHTML = (on ? ic('list') : ic('map')) + '<span>' + esc(on ? I.showList : I.showMap) + '</span>';
				if (map) { setTimeout(function () { map.invalidate(); map.fit(); }, 60); }
			}
		});
		cards.forEach(function (c) {
			c.addEventListener('mouseenter', function () { if (map) { map.highlight(+c.getAttribute('data-id')); } });
			c.addEventListener('mouseleave', function () { if (map) { map.highlight(null); } });
		});
		apply(false);
	}

	/* Search forms ---------------------------------------------------------- */

	function initSearch(form) {
		if (form.__jcr) { return; }
		form.__jcr = true;
		var ci = form.querySelector('[name="checkin"]');
		var co = form.querySelector('[name="checkout"]');
		var pop = form.querySelector('.jcr-search__pop');
		var host = form.querySelector('.jcr-search__cal');
		var cal = null;

		function explore() {
			var own = form.closest('[data-jcr-explore]');
			return own || document.querySelector('[data-jcr-explore]');
		}
		function label(k, v) {
			var el = form.querySelector('[data-jcr-label="' + k + '"]');
			if (el) { el.textContent = v ? fmt(v) : I.addDate; }
			var btn = form.querySelector('[data-jcr-open="' + k + '"]');
			if (btn) { btn.classList.toggle('has-value', !!v); }
		}
		function current() {
			return { area: field(form, 'area'), guests: +field(form, 'guests') || 0, checkin: ci.value, checkout: co.value };
		}
		function open(which) {
			pop.hidden = false;
			form.classList.add('is-open');
			form.querySelectorAll('[data-jcr-open]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-jcr-open') === which); });
			if (!cal) {
				cal = new window.JCRCal(host, {
					months: window.innerWidth < 760 ? 1 : 2,
					start: ci.value || null,
					end: co.value || null,
					onChange: function (s, e) {
						ci.value = s || '';
						co.value = e || '';
						label('checkin', s);
						label('checkout', e);
						form.querySelectorAll('[data-jcr-open]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-jcr-open') === (s && !e ? 'checkout' : 'checkin')); });
						// Stay open after both dates: the visitor closes it with Done, Escape or a click outside.
						if (s && e) {
							var ex = explore();
							if (ex && ex.__jcrSet) { ex.__jcrSet(current()); }
						} else if (!s && !e) {
							var ex2 = explore();
							if (ex2 && ex2.__jcrSet) { ex2.__jcrSet(current()); }
						}
					}
				});
			}
		}
		function close() {
			pop.hidden = true;
			form.classList.remove('is-open');
			form.querySelectorAll('[data-jcr-open]').forEach(function (b) { b.classList.remove('is-active'); });
		}
		form.__jcrReset = function () {
			ci.value = '';
			co.value = '';
			label('checkin', '');
			label('checkout', '');
			var a = form.querySelector('[name="area"]');
			var g = form.querySelector('[name="guests"]');
			if (a) { a.value = ''; }
			if (g) { g.value = ''; }
			if (cal) { cal.set(null, null, true); }
		};
		label('checkin', ci.value);
		label('checkout', co.value);

		form.addEventListener('click', function (e) {
			var opener = e.target.closest('[data-jcr-open]');
			if (opener) {
				// Clicking "Check in" or "Check out" opens (or switches to) the calendar; it never closes it.
				e.preventDefault();
				open(opener.getAttribute('data-jcr-open'));
				return;
			}
			if (e.target.closest('[data-jcr-done]')) { e.preventDefault(); close(); }
			if (e.target.closest('[data-jcr-clear]')) { e.preventDefault(); if (cal) { cal.clear(); } else { form.__jcrReset(); } }
		});
		// Close on a click outside. Use the event's original path: picking a day redraws the calendar,
		// so by the time this runs the clicked day is no longer in the page and contains() would say "outside".
		document.addEventListener('click', function (e) {
			if (pop.hidden) { return; }
			var path = e.composedPath ? e.composedPath() : [];
			if (path.indexOf(form) !== -1 || form.contains(e.target) || !document.contains(e.target)) { return; }
			close();
		});
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pop.hidden) { close(); } });

		var area = form.querySelector('[name="area"]');
		if (area) {
			area.addEventListener('change', function () {
				var ex = explore();
				if (ex && ex.__jcrSet) { ex.__jcrSet(current()); }
			});
		}
		form.addEventListener('submit', function (e) {
			var ex = explore();
			if (ex && ex.__jcrSet) {
				e.preventDefault();
				close();
				ex.__jcrSet(current());
				if (!form.closest('[data-jcr-explore]')) {
					ex.scrollIntoView({ behavior: 'smooth', block: 'start' });
				}
				return;
			}
			// Keep the URL clean: don't submit empty fields.
			[].forEach.call(form.elements, function (el) { if (el.name && !el.value) { el.disabled = true; } });
			setTimeout(function () { [].forEach.call(form.elements, function (el) { el.disabled = false; }); }, 50);
		});
	}

	/* Booking widget -------------------------------------------------------- */

	/**
	 * How a property is booked depends on how it is priced:
	 *  - "days"  (per night / per week): pick check-in and check-out on a day calendar.
	 *  - "month" (per month): pick the move-in day, then the number of months.
	 *  - "year"  (per year): pick the move-in month, then the number of years. No individual days.
	 */
	function bookingMode(p) {
		if (p.period === 'year') { return 'year'; }
		if (p.period === 'month') { return 'month'; }
		return 'days';
	}

	function nightBooked(ranges, day) {
		return (ranges || []).some(function (r) { return r[0] <= day && day < r[1]; });
	}

	/** First booked night on or after `start`, or null. */
	function firstBookedFrom(ranges, start) {
		var first = null;
		(ranges || []).forEach(function (r) {
			if (r[1] > start) {
				var s = r[0] < start ? start : r[0];
				if (!first || s < first) { first = s; }
			}
		});
		return first;
	}

	/** How many whole units (months or years) fit from `start` before the next booking, up to `cap`. */
	function maxUnits(ranges, start, monthsPerUnit, cap) {
		if (nightBooked(ranges, start)) { return 0; }
		var stop = firstBookedFrom(ranges, start);
		if (!stop) { return cap; }
		var n = 0;
		while (n < cap && U.addMonthsKeepDay(start, (n + 1) * monthsPerUnit) <= stop) { n++; }
		return n;
	}

	/** Shortest stay in booking units (months or years), from the minimum stay in nights. */
	function minUnitsFor(p, mode) {
		if (mode === 'year') { return Math.max(1, Math.round((p.min_stay || 365) / 365)); }
		if (mode === 'month') { return Math.max(1, Math.round((p.min_stay || 30) / 30)); }
		return 1;
	}

	function unitLabel(mode, n) {
		if (mode === 'year') { return n + ' ' + (n === 1 ? I.year : I.years); }
		return n + ' ' + (n === 1 ? I.month : I.months);
	}

	/** Grid of upcoming months to choose a move-in month (yearly leases). */
	function renderMonthPicker(el, o) {
		var first = U.addMonthsKeepDay(C.today.slice(0, 8) + '01', 1); // Leases start on the 1st, from next month.
		var html = '<div class="jcr-mp" role="group">';
		for (var i = 0; i < 18; i++) {
			var m = U.addMonthsKeepDay(first, i);
			var need = o.minUnits || 1;
			var free = maxUnits(o.ranges, m, 12, need) >= need;
			html += '<button type="button" class="jcr-mp__m' + (m === o.selected ? ' is-selected' : '') + '" data-month="' + m + '"' + (free ? '' : ' disabled') + '>'
				+ '<b>' + esc(U.fmtMonthShort.format(U.parse(m))) + '</b>' + (free ? '' : '<small>' + esc(I.taken) + '</small>') + '</button>';
		}
		html += '</div>' + (o.onDone ? '<div class="jcr-cal__foot"><span class="jcr-cal__hint">' + esc(o.selected ? fmtDate(o.selected) : I.pickMonth) + '</span><span class="jcr-cal__actions"><button type="button" class="jcr-btn jcr-btn--sm jcr-mp__done">' + esc(I.done) + '</button></span></div>' : '');
		el.innerHTML = html;
		el.__jcrMp = o;
		if (!el.__jcrMpBound) {
			el.__jcrMpBound = true;
			el.addEventListener('click', function (e) {
				var cfg = el.__jcrMp;
				if (e.target.closest('.jcr-mp__done')) { e.preventDefault(); if (cfg.onDone) { cfg.onDone(); } return; }
				var b = e.target.closest('[data-month]');
				if (!b || b.disabled) { return; }
				e.preventDefault();
				cfg.selected = b.getAttribute('data-month');
				renderMonthPicker(el, cfg);
				if (cfg.onPick) { cfg.onPick(cfg.selected); }
			});
		}
	}

	function fmtDate(d) { return d ? U.fmtDate.format(U.parse(d)) : ''; }

	function renderBooking(root, p, opts) {
		opts = opts || {};
		var mode = bookingMode(p);
		var nightly = p.period === 'night';
		var inquiry = isInquiry(p);
		var wa = waLink(p);
		var unitMonths = mode === 'year' ? 12 : 1;
		var cap = mode === 'year' ? 5 : 24;
		var minUnits = minUnitsFor(p, mode);
		var box = document.createElement('div');
		box.className = 'jcr-bw jcr-bw--' + mode + (opts.inline ? ' jcr-bw--inline' : '') + (inquiry ? ' jcr-bw--inquiry' : '');

		var dates = '';
		if (!inquiry) {
			if (mode === 'days') {
				dates = '<div class="jcr-bw__dates">'
					+ '<button type="button" class="jcr-bw__date" data-k="start"><small>' + esc(nightly ? I.checkin : I.movein) + '</small><b>' + esc(I.addDate) + '</b></button>'
					+ '<button type="button" class="jcr-bw__date" data-k="end"><small>' + esc(nightly ? I.checkout : I.moveout) + '</small><b>' + esc(I.addDate) + '</b></button>'
					+ '</div>';
			} else {
				var lens = '';
				for (var n = minUnits; n <= cap; n++) { lens += '<option value="' + n + '">' + esc(unitLabel(mode, n)) + '</option>'; }
				dates = '<div class="jcr-bw__dates">'
					+ '<button type="button" class="jcr-bw__date" data-k="start"><small>' + esc(mode === 'year' ? I.moveInMonth : I.movein) + '</small><b>' + esc(mode === 'year' ? I.pickMonth : I.addDate) + '</b></button>'
					+ '<label class="jcr-bw__date jcr-bw__len"><small>' + esc(mode === 'year' ? I.leaseLength : I.stayLength) + '</small><select name="units">' + lens + '</select></label>'
					+ '</div>';
			}
			dates += '<div class="jcr-bw__cal"' + (opts.inline ? '' : ' hidden') + '></div>';
		}

		box.innerHTML =
			'<div class="jcr-bw__price">' + p.price_html + (p.reduced ? ' <span class="jcr-badge jcr-badge--deal">' + ic('tag') + esc(I.reduced) + '</span>' : '') + '</div>'
			+ (inquiry ? '<p class="jcr-bw__notice">' + ic('info') + '<span>' + esc(p.purpose === 'sale' ? I.saleNotice : I.rentedNotice) + '</span></p>' : dates)
			+ '<form class="jcr-bw__form" novalidate>'
			+ (inquiry ? '' : '<label class="jcr-field jcr-field--inline"><span>' + esc(I.guests) + '</span><input type="number" name="guests" min="1" max="' + (p.guests || 50) + '" inputmode="numeric" placeholder="1"></label>')
			+ '<div class="jcr-bw__summary" hidden></div>'
			+ '<div class="jcr-bw__fields"' + (inquiry ? '' : ' hidden') + '>'
			+ '<label class="jcr-field"><span>' + esc(I.name) + '</span><input type="text" name="name" autocomplete="name" required></label>'
			+ '<label class="jcr-field"><span>' + esc(I.email) + '</span><input type="email" name="email" autocomplete="email" required></label>'
			+ '<label class="jcr-field"><span>' + esc(I.phone) + '</span><input type="tel" name="phone" autocomplete="tel"></label>'
			+ '<label class="jcr-field"><span>' + esc(inquiry ? I.messageInq : I.message) + '</span><textarea name="message" rows="3"></textarea></label>'
			+ '</div>'
			+ '<label class="jcr-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
			+ '<button type="submit" class="jcr-btn jcr-btn--primary jcr-btn--block jcr-bw__submit">' + esc(inquiry ? I.sendInquiry : I.requestBook) + '</button>'
			+ '<p class="jcr-form-msg" role="status"></p>'
			+ (C.note && !inquiry ? '<p class="jcr-bw__fine">' + esc(C.note) + '</p>' : '')
			+ '</form>'
			+ (p.viewable && !opts.inline ? '<div class="jcr-bw__viewing"><span>' + esc(I.wantViewing) + '</span><button type="button" class="jcr-btn jcr-btn--ghost jcr-btn--sm" data-jcr-viewing="' + p.id + '">' + esc(I.requestViewing) + '</button></div>' : '')
			+ (wa ? '<a class="jcr-btn jcr-btn--whatsapp jcr-btn--block" href="' + esc(wa) + '" target="_blank" rel="noopener">' + ic('whatsapp') + esc(I.whatsapp) + '</a>' : '');

		var old = root.querySelector('.jcr-bw');
		if (old) { old.replaceWith(box); } else { root.appendChild(box); }

		var st = { start: null, end: null, units: minUnits, t0: Date.now() };
		var form = box.querySelector('form');
		var calEl = box.querySelector('.jcr-bw__cal');
		var unitsEl = box.querySelector('[name="units"]');
		var submit = box.querySelector('.jcr-bw__submit');
		var fields = box.querySelector('.jcr-bw__fields');
		var msg = box.querySelector('.jcr-form-msg');
		var cal = null;
		var ranges = p.availability || null;
		var waiting = [];

		function hideCal() { if (calEl && !opts.inline) { calEl.hidden = true; } }

		function buildPicker() {
			if (mode === 'days') {
				cal = new window.JCRCal(calEl, {
					months: opts.months || 1,
					booked: ranges,
					minStay: p.min_stay || 1,
					start: st.start,
					end: st.end,
					onDone: opts.inline ? null : hideCal,
					onChange: function (s, e) { setDays(s, e, false); }
				});
			} else if (mode === 'month') {
				cal = new window.JCRCal(calEl, {
					months: opts.months || 1,
					booked: ranges,
					single: true,
					start: st.start,
					end: st.end,
					isDisabled: function (d) { return maxUnits(ranges, d, 1, minUnits) < minUnits; },
					onDone: opts.inline ? null : hideCal,
					onChange: function (s) { setStart(s, false); }
				});
			} else {
				cal = {
					refresh: function () {
						renderMonthPicker(calEl, {
							ranges: ranges,
							minUnits: minUnits,
							selected: st.start,
							onDone: opts.inline ? null : hideCal,
							onPick: function (m) { setStart(m, false); }
						});
					}
				};
				cal.refresh();
			}
		}

		function ensureCal(cb) {
			if (!calEl) { return; }
			if (cal) { if (cb) { cb(); } return; }
			if (cb) { waiting.push(cb); }
			if (calEl.__loading) { return; }
			calEl.__loading = true;
			var go = function () { buildPicker(); waiting.splice(0).forEach(function (fn) { fn(); }); };
			if (ranges) {
				go();
			} else {
				calEl.innerHTML = '<div class="jcr-spinner" aria-hidden="true"></div>';
				api('availability/' + p.id).then(function (r) {
					ranges = p.availability = r.booked || [];
					if (r.status) { p.status = r.status; }
					go();
				}).catch(function () { ranges = []; go(); });
			}
		}

		function summary() {
			var el = box.querySelector('.jcr-bw__summary');
			if (!el) { return; }
			if (!(st.start && st.end)) { el.hidden = true; el.innerHTML = ''; return; }
			var priced = p.price !== '' && p.price != null;
			var html = '';
			if (mode === 'days') {
				var n = U.diff(st.start, st.end);
				if (nightly) {
					html = '<div><span>' + (priced ? money(p.price, p.currency) + ' × ' : '') + n + ' ' + esc(n === 1 ? I.night : I.nights) + '</span>'
						+ (priced ? '<span>' + money(p.price * n, p.currency) + '</span>' : '') + '</div>';
					if (priced) { html += '<div class="is-total"><span>' + esc(I.total) + '</span><strong>' + money(p.price * n, p.currency) + '</strong></div>'; }
				} else {
					var w = Math.max(1, Math.round(n / 7));
					html = '<div><span>' + fmt(st.start) + ' – ' + fmt(st.end) + '</span><span>≈ ' + w + ' ' + esc(w === 1 ? I.week : I.weeks) + '</span></div>';
					if (priced) { html += '<div class="is-total"><span>' + esc(I.total) + '</span><strong>' + money(p.price * w, p.currency) + '</strong></div>'; }
				}
			} else {
				html = '<div><span>' + esc(I.movein) + '</span><span>' + esc(fmtDate(st.start)) + '</span></div>'
					+ '<div><span>' + esc(I.moveout) + '</span><span>' + esc(fmtDate(st.end)) + '</span></div>';
				if (priced) {
					html += '<div><span>' + money(p.price, p.currency) + ' × ' + esc(unitLabel(mode, st.units)) + '</span><span>' + money(p.price * st.units, p.currency) + '</span></div>'
						+ '<div class="is-total"><span>' + esc(I.totalRent) + '</span><strong>' + money(p.price * st.units, p.currency) + '</strong></div>';
				}
			}
			el.innerHTML = html;
			el.hidden = false;
		}

		function paintButtons() {
			box.querySelectorAll('.jcr-bw__date[data-k]').forEach(function (b) {
				var k = b.getAttribute('data-k');
				var v = k === 'start' ? st.start : st.end;
				var text = I.addDate;
				if (v) { text = mode === 'year' ? U.fmtMonthShort.format(U.parse(v)) : (mode === 'month' ? fmtDate(v) : fmt(v)); } else if (mode === 'year') { text = I.pickMonth; }
				b.querySelector('b').textContent = text;
				b.classList.toggle('has-value', !!v);
			});
		}

		function broadcast(external) {
			paintButtons();
			summary();
			if (msg && st.start && st.end) { msg.textContent = ''; msg.className = 'jcr-form-msg'; }
			if (!external) {
				document.dispatchEvent(new CustomEvent('jcr:dates', { detail: { id: p.id, start: st.start, end: st.end, source: box } }));
			}
		}

		// Day-calendar homes: both dates come from the calendar.
		function setDays(s, e, external) {
			st.start = s || null;
			st.end = e || null;
			broadcast(external);
		}

		// Month/year homes: the end date follows from the move-in date and the chosen length.
		function setStart(s, external) {
			st.start = s || null;
			var max = st.start ? maxUnits(ranges, st.start, unitMonths, cap) : cap;
			if (unitsEl) {
				[].forEach.call(unitsEl.options, function (o) { o.disabled = +o.value > max; });
				if (st.units > max) { st.units = Math.max(minUnits, max); unitsEl.value = String(st.units); }
			}
			st.end = st.start && max >= minUnits ? U.addMonthsKeepDay(st.start, st.units * unitMonths) : null;
			if (cal && mode === 'month') { cal.set(st.start, st.end, true); }
			if (cal && mode === 'year') { cal.refresh(); }
			broadcast(external);
		}

		if (unitsEl) {
			unitsEl.addEventListener('change', function () {
				st.units = +unitsEl.value || minUnits;
				if (st.start) { setStart(st.start, false); }
			});
		}
		box.querySelectorAll('.jcr-bw__date[data-k]').forEach(function (b) {
			b.addEventListener('click', function () {
				if (calEl) { calEl.hidden = false; }
				ensureCal();
			});
		});
		if (opts.inline) { ensureCal(); }

		document.addEventListener('jcr:dates', function (ev) {
			var d = ev.detail || {};
			if (d.id !== p.id || d.source === box || !box.isConnected) { return; }
			ensureCal(function () {
				if (mode === 'days') {
					if (d.start && d.end && !cal.isFree(d.start, d.end)) { return; }
					cal.set(d.start, d.end, true);
					setDays(d.start, d.end, true);
				} else {
					// The availability calendar only picks the move-in date; this box works out the rest
					// and tells everyone the full stay.
					setStart(d.start, false);
				}
			});
		});
		root.__jcrOpen = function () {
			if (calEl && !st.start) { calEl.hidden = false; ensureCal(); }
		};

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			msg.textContent = '';
			msg.className = 'jcr-form-msg';
			if (!inquiry && !(st.start && st.end)) {
				msg.textContent = mode === 'days' ? I.needDates : I.needMoveIn;
				msg.classList.add('is-error');
				if (calEl) { calEl.hidden = false; ensureCal(); }
				return;
			}
			if (fields.hidden) {
				fields.hidden = false;
				hideCal();
				submit.textContent = I.sendRequest;
				var first = fields.querySelector('input');
				if (first) { first.focus(); }
				return;
			}
			var payload = {
				property_id: p.id,
				checkin: st.start || '',
				checkout: st.end || '',
				guests: field(form, 'guests'),
				name: field(form, 'name'),
				email: field(form, 'email'),
				phone: field(form, 'phone'),
				message: field(form, 'message'),
				website: field(form, 'website'),
				elapsed: Math.round((Date.now() - st.t0) / 1000)
			};
			if (!payload.name || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) {
				msg.textContent = I.needFields;
				msg.classList.add('is-error');
				return;
			}
			submit.disabled = true;
			submit.textContent = I.sending;
			post('request', payload).then(function (r) {
				box.innerHTML = '<div class="jcr-bw__done">' + ic('check') + '<h3>' + esc(I.sent) + '</h3><p>' + esc(r.message || '') + '</p>'
					+ (wa ? '<a class="jcr-btn jcr-btn--whatsapp jcr-btn--block" href="' + esc(wa) + '" target="_blank" rel="noopener">' + ic('whatsapp') + esc(I.whatsapp) + '</a>' : '')
					+ '</div>';
			}).catch(function (err) {
				msg.textContent = (err && err.message) || I.error;
				msg.classList.add('is-error');
				submit.disabled = false;
				submit.textContent = inquiry ? I.sendInquiry : I.sendRequest;
				if (err && err.code === 'jcr_conflict') {
					api('availability/' + p.id).then(function (r) {
						ranges = p.availability = r.booked || [];
						cal = null;
						if (calEl) { calEl.__loading = false; calEl.innerHTML = ''; }
						st.start = st.end = null;
						broadcast(true);
						ensureCal();
					});
				}
			});
		});
		return box;
	}

	function initBooking(root) {
		if (root.__jcr || root.closest('.jcr-modal')) { return; }
		root.__jcr = true;
		dataFor(root);
		var p = props[+root.getAttribute('data-jcr-booking')];
		if (p) { renderBooking(root, p, {}); }
	}

	/** The "Availability" section on a property page, matching the booking box's mode. */
	function initAvailability(root) {
		if (root.__jcr) { return; }
		root.__jcr = true;
		dataFor(root);
		var id = +root.getAttribute('data-jcr-availability');
		var p = props[id];
		var host = root.querySelector('.jcr-availability__cal');
		if (!p || !host) { return; }
		var mode = bookingMode(p);
		var ranges = p.availability || [];
		var tell = function (s, e) {
			document.dispatchEvent(new CustomEvent('jcr:dates', { detail: { id: id, start: s, end: e, source: root } }));
		};
		var cal = null;
		var picked = null;
		if (mode === 'year') {
			var draw = function () { renderMonthPicker(host, { ranges: ranges, minUnits: minUnitsFor(p, mode), selected: picked, onPick: function (m) { picked = m; tell(m, null); } }); };
			draw();
			document.addEventListener('jcr:dates', function (ev) {
				var d = ev.detail || {};
				if (d.id !== id || d.source === root) { return; }
				picked = d.start || null;
				draw();
			});
			return;
		}
		var minUnits = minUnitsFor(p, mode);
		cal = new window.JCRCal(host, {
			months: window.innerWidth < 760 ? 1 : (+root.getAttribute('data-months') || 2),
			booked: ranges,
			minStay: p.min_stay || 1,
			single: mode === 'month',
			isDisabled: mode === 'month' ? function (d) { return maxUnits(ranges, d, 1, minUnits) < minUnits; } : null,
			onChange: function (s, e) { tell(s, mode === 'month' ? null : e); }
		});
		document.addEventListener('jcr:dates', function (ev) {
			var d = ev.detail || {};
			if (d.id !== id || d.source === root) { return; }
			cal.set(d.start, d.end, true);
		});
	}

	/* Quick-book modal ------------------------------------------------------- */

	var modal = null;
	var lastFocus = null;

	function closeModal() {
		if (!modal) { return; }
		modal.remove();
		modal = null;
		document.documentElement.classList.remove('jcr-lock');
		if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
	}

	/** Opens the shared pop-up frame (property header + empty body) and returns the body element. */
	function openModalShell(p, extraClass) {
		closeModal();
		lastFocus = document.activeElement;
		modal = document.createElement('div');
		modal.className = 'jcr-modal' + (extraClass ? ' ' + extraClass : '');
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		modal.setAttribute('aria-label', p.title);
		modal.innerHTML = '<div class="jcr-modal__backdrop" data-jcr-close></div>'
			+ '<div class="jcr-modal__dialog">'
			+ '<button type="button" class="jcr-modal__close" data-jcr-close aria-label="Close">' + ic('close') + '</button>'
			+ '<div class="jcr-modal__head">' + (p.images && p.images[0] ? '<img src="' + esc(p.images[0]) + '" alt="">' : '')
			+ '<div><span class="jcr-chip jcr-chip--inline jcr-chip--' + esc(p.status.code) + '">' + esc(p.status.label) + '</span>'
			+ '<h3>' + esc(p.title) + '</h3><p>' + esc(p.location) + (p.facts ? ' · ' + esc(p.facts) : '') + '</p>'
			+ '<a class="jcr-link" href="' + esc(p.url) + '">' + esc(I.viewDetails) + ' →</a></div></div>'
			+ '<div class="jcr-modal__body"></div>'
			+ '</div>';
		document.body.appendChild(modal);
		document.documentElement.classList.add('jcr-lock');
		modal.addEventListener('click', function (e) { if (e.target.closest('[data-jcr-close]')) { closeModal(); } });
		modal.querySelector('.jcr-modal__close').focus();
		return modal.querySelector('.jcr-modal__body');
	}

	function openBooking(id) {
		var p = props[id];
		if (!p) { return; }
		var body = openModalShell(p);
		body.innerHTML = '<div class="jcr-booking"></div>';
		renderBooking(body.querySelector('.jcr-booking'), p, { inline: !isInquiry(p), months: window.innerWidth > 860 ? 2 : 1 });
	}

	/* Viewing requests --------------------------------------------------------- */

	function openViewing(id) {
		var p = props[id];
		if (!p) { return; }
		var body = openModalShell(p, 'jcr-modal--viewing');
		var wa = waLink(p);
		body.innerHTML = '<form class="jcr-vw" novalidate>'
			+ '<h3 class="jcr-vw__title">' + esc(I.viewingTitle) + '</h3>'
			+ '<p class="jcr-vw__intro">' + esc(I.viewingIntro) + '</p>'
			+ '<div class="jcr-vw__pick"><div class="jcr-vw__cal"><div class="jcr-spinner" aria-hidden="true"></div></div>'
			+ '<div class="jcr-vw__times"><p class="jcr-vw__label">' + esc(I.viewingTime) + '</p><div class="jcr-vw__slots"><p class="jcr-muted">' + esc(I.pickDayFirst) + '</p></div></div></div>'
			+ '<div class="jcr-vw__row">'
			+ '<label class="jcr-field"><span>' + esc(I.name) + '</span><input type="text" name="name" autocomplete="name" required></label>'
			+ '<label class="jcr-field"><span>' + esc(I.phone) + '</span><input type="tel" name="phone" autocomplete="tel"></label>'
			+ '</div>'
			+ '<label class="jcr-field"><span>' + esc(I.email) + '</span><input type="email" name="email" autocomplete="email" required></label>'
			+ '<label class="jcr-field"><span>' + esc(I.message) + '</span><textarea name="message" rows="2"></textarea></label>'
			+ '<label class="jcr-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
			+ '<p class="jcr-form-msg" role="status"></p>'
			+ '<button type="submit" class="jcr-btn jcr-btn--primary jcr-btn--block">' + esc(I.sendViewing) + '</button>'
			+ (wa ? '<a class="jcr-btn jcr-btn--whatsapp jcr-btn--block" href="' + esc(wa) + '" target="_blank" rel="noopener">' + ic('whatsapp') + esc(I.whatsapp) + '</a>' : '')
			+ '</form>';
		var form = body.querySelector('form');
		var msg = form.querySelector('.jcr-form-msg');
		var submit = form.querySelector('button[type="submit"]');
		var calHost = form.querySelector('.jcr-vw__cal');
		var slotsEl = form.querySelector('.jcr-vw__slots');
		var t0 = Date.now();
		var days = {};
		var chosen = { date: null, time: null };

		function fail(text) {
			msg.textContent = text;
			msg.className = 'jcr-form-msg is-error';
		}
		function showTimes(date) {
			chosen.date = date;
			chosen.time = null;
			var list = days[date] || [];
			if (!date || !list.length) {
				slotsEl.innerHTML = '<p class="jcr-muted">' + esc(I.pickDayFirst) + '</p>';
				return;
			}
			slotsEl.innerHTML = '<p class="jcr-vw__day">' + esc(U.fmtLong.format(U.parse(date))) + '</p>'
				+ list.map(function (s) { return '<button type="button" class="jcr-slot" data-t="' + esc(s.t) + '">' + esc(s.label) + '</button>'; }).join('');
		}
		slotsEl.addEventListener('click', function (e) {
			var b = e.target.closest('.jcr-slot');
			if (!b) { return; }
			slotsEl.querySelectorAll('.jcr-slot').forEach(function (x) { x.classList.toggle('is-selected', x === b); });
			chosen.time = b.getAttribute('data-t');
			msg.textContent = '';
			msg.className = 'jcr-form-msg';
		});

		function load() {
			return api('viewing-slots/' + p.id).then(function (r) {
				days = r.days || {};
				var dates = Object.keys(days).sort();
				if (!dates.length) {
					calHost.innerHTML = '<p class="jcr-bw__notice">' + ic('info') + '<span>' + esc(I.noViewingTimes) + '</span></p>';
					form.querySelector('.jcr-vw__times').hidden = true;
					submit.hidden = true;
					return;
				}
				calHost.innerHTML = '';
				var cal = new window.JCRCal(calHost, {
					months: 1,
					single: true,
					horizon: (r.horizon || 60) + 1,
					start: chosen.date && days[chosen.date] ? chosen.date : null,
					isDisabled: function (d) { return !days[d]; },
					onChange: function (s) { showTimes(s); }
				});
				if (!cal.start) { cal.set(dates[0], null, true); }
				showTimes(cal.start || dates[0]);
			});
		}
		load().catch(function () { calHost.innerHTML = '<p class="jcr-form-msg is-error">' + esc(I.error) + '</p>'; });

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var payload = {
				property_id: p.id,
				date: chosen.date,
				time: chosen.time,
				name: field(form, 'name'),
				email: field(form, 'email'),
				phone: field(form, 'phone'),
				message: field(form, 'message'),
				website: field(form, 'website'),
				elapsed: Math.round((Date.now() - t0) / 1000)
			};
			if (!payload.date || !payload.time) { fail(I.needTime); return; }
			if (!payload.name || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) { fail(I.needFields); return; }
			submit.disabled = true;
			submit.textContent = I.sending;
			post('viewing', payload).then(function (r) {
				body.innerHTML = '<div class="jcr-bw__done">' + ic('check') + '<h3>' + esc(I.viewingSent) + '</h3>'
					+ '<p><strong>' + esc(U.fmtLong.format(U.parse(payload.date))) + ' · ' + esc((days[payload.date] || []).filter(function (s) { return s.t === payload.time; }).map(function (s) { return s.label; })[0] || payload.time) + '</strong></p>'
					+ '<p>' + esc(r.message || '') + '</p>'
					+ (wa ? '<a class="jcr-btn jcr-btn--whatsapp jcr-btn--block" href="' + esc(wa) + '" target="_blank" rel="noopener">' + ic('whatsapp') + esc(I.whatsapp) + '</a>' : '')
					+ '</div>';
			}).catch(function (err) {
				fail((err && err.message) || I.error);
				submit.disabled = false;
				submit.textContent = I.sendViewing;
				// Someone else may have just taken the time: refresh what's open.
				if (err && (err.code === 'jcr_slot' || err.code === 'jcr_conflict')) { load(); }
			});
		});
	}

	/* Gallery lightbox ------------------------------------------------------ */

	function openLightbox(list, start) {
		var i = start || 0;
		var lb = document.createElement('div');
		lb.className = 'jcr-lightbox';
		lb.setAttribute('role', 'dialog');
		lb.setAttribute('aria-modal', 'true');
		lb.innerHTML = '<div class="jcr-lightbox__top"><span class="jcr-lightbox__count"></span><button type="button" class="jcr-lightbox__close" data-act="close" aria-label="Close">' + ic('close') + '</button></div>'
			+ '<button type="button" class="jcr-lightbox__nav is-prev" data-act="prev" aria-label="Previous">' + ic('left') + '</button>'
			+ '<figure class="jcr-lightbox__stage"><img alt=""></figure>'
			+ '<button type="button" class="jcr-lightbox__nav is-next" data-act="next" aria-label="Next">' + ic('right') + '</button>';
		document.body.appendChild(lb);
		document.documentElement.classList.add('jcr-lock');
		var img = lb.querySelector('img');
		var count = lb.querySelector('.jcr-lightbox__count');
		function show(n) {
			i = (n + list.length) % list.length;
			img.classList.remove('is-ready');
			img.onload = function () { img.classList.add('is-ready'); };
			img.src = list[i].src;
			img.alt = list[i].alt || '';
			count.textContent = (i + 1) + ' / ' + list.length;
			[i + 1, i - 1].forEach(function (k) { var pre = new Image(); pre.src = list[(k + list.length) % list.length].src; });
		}
		function close() {
			lb.remove();
			document.documentElement.classList.remove('jcr-lock');
			document.removeEventListener('keydown', onKey);
		}
		function onKey(e) {
			if (e.key === 'Escape') { close(); }
			if (e.key === 'ArrowRight') { show(i + 1); }
			if (e.key === 'ArrowLeft') { show(i - 1); }
		}
		lb.addEventListener('click', function (e) {
			var b = e.target.closest('[data-act]');
			if (b) {
				var act = b.getAttribute('data-act');
				if (act === 'close') { close(); } else { show(i + (act === 'next' ? 1 : -1)); }
			} else if (e.target === lb || e.target.classList.contains('jcr-lightbox__stage')) {
				close();
			}
		});
		var x0 = null;
		lb.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		lb.addEventListener('touchend', function (e) {
			if (x0 === null) { return; }
			var dx = e.changedTouches[0].clientX - x0;
			if (Math.abs(dx) > 40) { show(i + (dx < 0 ? 1 : -1)); }
			x0 = null;
		});
		document.addEventListener('keydown', onKey);
		show(i);
		lb.querySelector('.jcr-lightbox__close').focus();
	}

	function initGallery(root) {
		if (root.__jcr) { return; }
		root.__jcr = true;
		var s = root.querySelector('.jcr-gallery-json');
		var list = [];
		try { list = JSON.parse(s.textContent); } catch (e) { return; }
		root.addEventListener('click', function (e) {
			var b = e.target.closest('[data-index]');
			if (b) { openLightbox(list, +b.getAttribute('data-index')); }
		});
	}

	/* Sticky booking box ------------------------------------------------------ */

	/**
	 * Plain position:sticky pins the booking box to the top of the screen, so when the box is
	 * taller than the screen (calendar or contact fields open) its bottom can't be reached
	 * until the end of the listing. Instead: while it fits, pin it to the top; when it's taller,
	 * let it move with the page until its bottom (scrolling down) or top (scrolling up) is
	 * visible, then pin it there.
	 */
	function initStickyBox(el) {
		if (el.__jcr) { return; }
		el.__jcr = true;
		var base = 0;
		var min = 0;
		var top = null;
		var lastY = window.scrollY;
		var queued = false;

		function measure() {
			el.style.top = '';
			var cs = window.getComputedStyle(el);
			if (cs.position !== 'sticky') { top = null; return; } // Phones/tablets: box is not sticky.
			base = parseFloat(cs.top) || 0;
			min = Math.min(base, window.innerHeight - el.offsetHeight - 16);
			top = top === null ? base : Math.max(min, Math.min(base, top));
			el.style.top = top + 'px';
		}
		function onScroll() {
			queued = false;
			var y = window.scrollY;
			var delta = y - lastY;
			lastY = y;
			if (top === null || min >= base) { return; } // Not sticky, or the box fits.
			top = Math.max(min, Math.min(base, top - delta));
			el.style.top = top + 'px';
		}
		window.addEventListener('scroll', function () {
			if (!queued) { queued = true; window.requestAnimationFrame(onScroll); }
		}, { passive: true });
		window.addEventListener('resize', measure);
		if (window.ResizeObserver) { new ResizeObserver(measure).observe(el); }
		measure();
	}

	/* Misc ------------------------------------------------------------------ */

	function initCollapsible(el) {
		if (el.__jcr) { return; }
		el.__jcr = true;
		if (el.scrollHeight < 520) { return; }
		el.classList.add('is-collapsed');
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'jcr-link jcr-more-btn';
		btn.textContent = 'Show more';
		btn.addEventListener('click', function () {
			var c = el.classList.toggle('is-collapsed');
			btn.textContent = c ? 'Show more' : 'Show less';
		});
		el.after(btn);
	}

	function initContact(form) {
		if (form.__jcr) { return; }
		form.__jcr = true;
		var t0 = Date.now();
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var msg = form.querySelector('.jcr-form-msg');
			var btn = form.querySelector('button[type="submit"]');
			var data = {
				name: field(form, 'name'),
				email: field(form, 'email'),
				phone: field(form, 'phone'),
				topic: field(form, 'topic'),
				message: field(form, 'message'),
				website: field(form, 'website'),
				elapsed: Math.round((Date.now() - t0) / 1000)
			};
			msg.className = 'jcr-form-msg';
			if (!data.name || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email) || !data.message) {
				msg.textContent = I.needFields;
				msg.classList.add('is-error');
				return;
			}
			var label = btn.textContent;
			btn.disabled = true;
			btn.textContent = I.sending;
			post('contact', data).then(function (r) {
				form.reset();
				msg.textContent = r.message || I.sent;
				msg.classList.add('is-ok');
			}).catch(function (err) {
				msg.textContent = (err && err.message) || I.error;
				msg.classList.add('is-error');
			}).then(function () {
				btn.disabled = false;
				btn.textContent = label;
			});
		});
	}

	/* Global delegated events ----------------------------------------------- */

	// Card photos after the first are loaded on first interaction with that card.
	function hydrateCard(card) {
		if (!card || card.__jcrHydrated) { return; }
		card.__jcrHydrated = true;
		card.querySelectorAll('img[data-src]').forEach(function (img) {
			if (img.getAttribute('data-srcset')) { img.setAttribute('srcset', img.getAttribute('data-srcset')); }
			img.setAttribute('src', img.getAttribute('data-src'));
			img.removeAttribute('data-src');
			img.removeAttribute('data-srcset');
		});
	}
	['mouseover', 'touchstart', 'focusin'].forEach(function (type) {
		document.addEventListener(type, function (e) {
			var card = e.target.closest && e.target.closest('.jcr-card');
			if (card) { hydrateCard(card); }
		}, { passive: true });
	});

	document.addEventListener('click', function (e) {
		var nav = e.target.closest('.jcr-card__nav');
		if (nav) {
			e.preventDefault();
			hydrateCard(nav.closest('.jcr-card'));
			var slides = nav.parentNode.querySelector('.jcr-card__slides');
			var w = slides.clientWidth;
			var max = slides.scrollWidth - w - 2;
			var next = nav.classList.contains('is-next');
			var target = slides.scrollLeft + (next ? w : -w);
			if (next && slides.scrollLeft >= max) { target = 0; }
			if (!next && slides.scrollLeft <= 2) { target = slides.scrollWidth; }
			slides.scrollTo({ left: target, behavior: 'smooth' });
			return;
		}
		var book = e.target.closest('[data-jcr-book]');
		if (book) {
			e.preventDefault();
			openBooking(+book.getAttribute('data-jcr-book'));
			return;
		}
		var viewing = e.target.closest('[data-jcr-viewing]');
		if (viewing) {
			e.preventDefault();
			openViewing(+viewing.getAttribute('data-jcr-viewing'));
			return;
		}
		var share = e.target.closest('[data-jcr-share]');
		if (share) {
			e.preventDefault();
			if (navigator.share) {
				navigator.share({ title: document.title, url: window.location.href }).catch(function () {});
			} else if (navigator.clipboard) {
				navigator.clipboard.writeText(window.location.href).then(function () { toast(I.copied); });
			}
			return;
		}
		var jump = e.target.closest('[data-jcr-jump]');
		if (jump) {
			var target2 = document.querySelector(jump.getAttribute('href'));
			if (target2) {
				e.preventDefault();
				target2.scrollIntoView({ behavior: 'smooth', block: 'start' });
				var bw = target2.querySelector('[data-jcr-booking]');
				if (bw && bw.__jcrOpen) { bw.__jcrOpen(); }
			}
		}
	});

	document.addEventListener('scroll', function (e) {
		var s = e.target;
		if (!s.classList || !s.classList.contains('jcr-card__slides')) { return; }
		var idx = Math.round(s.scrollLeft / Math.max(1, s.clientWidth));
		var dots = s.parentNode.querySelectorAll('.jcr-card__dots i');
		dots.forEach(function (d, k) { d.classList.toggle('is-on', k === idx); });
	}, true);

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && modal) { closeModal(); }
	});

	// Coming back with the browser's Back button can restore the page exactly as it was left
	// (e.g. with the booking pop-up or photo viewer open). Start clean instead.
	window.addEventListener('pageshow', function (e) {
		if (!e.persisted) { return; }
		closeModal();
		document.querySelectorAll('.jcr-lightbox').forEach(function (lb) { lb.remove(); });
		document.documentElement.classList.remove('jcr-lock');
	});

	/* Boot ------------------------------------------------------------------ */

	function initAll(scope) {
		scope = scope || document;
		if (!U) { return; }
		registerJSON(scope);
		scope.querySelectorAll('[data-jcr-explore]').forEach(initExplore);
		scope.querySelectorAll('form.jcr-search').forEach(initSearch);
		scope.querySelectorAll('[data-jcr-booking]').forEach(initBooking);
		scope.querySelectorAll('[data-jcr-availability]').forEach(initAvailability);
		scope.querySelectorAll('[data-jcr-mapblock]').forEach(initMapBlock);
		scope.querySelectorAll('[data-jcr-gallery]').forEach(initGallery);
		scope.querySelectorAll('[data-jcr-collapsible]').forEach(initCollapsible);
		scope.querySelectorAll('[data-jcr-contact]').forEach(initContact);
		scope.querySelectorAll('.jcr-sticky').forEach(initStickyBox);
		scope.querySelectorAll('.jcr-card__dots').forEach(function (d) {
			var first = d.querySelector('i');
			if (first && !d.querySelector('.is-on')) { first.classList.add('is-on'); }
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { initAll(document); });
	} else {
		initAll(document);
	}

	// Elementor editor preview / popups.
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (window.elementorFrontend && window.elementorFrontend.hooks) {
				window.elementorFrontend.hooks.addAction('frontend/element_ready/global', function ($scope) {
					initAll($scope[0]);
				});
			}
		});
	}

	window.JCRFront = { init: initAll, openBooking: openBooking, openViewing: openViewing, props: props };
})();
