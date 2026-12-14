/**
 * Booking timeline for the admin: one row per property, one column per day.
 * Drag across empty days to add a block/booking; click a bar to edit it.
 */
(function () {
	'use strict';

	var A = window.JCRAdmin || {};
	var T = A.i18n || {};
	var apiFetch = window.wp && window.wp.apiFetch;

	var pad = function (n) { return (n < 10 ? '0' : '') + n; };
	function ymd(d) { return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()); }
	function parse(s) { var p = s.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
	function addDays(s, n) { var d = parse(s); d.setUTCDate(d.getUTCDate() + n); return ymd(d); }
	function diff(a, b) { return Math.round((parse(b) - parse(a)) / 86400000); }
	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	var lang = (document.documentElement.lang || 'en').replace('_', '-');
	function F(o) { try { return new Intl.DateTimeFormat(lang, Object.assign({ timeZone: 'UTC' }, o)); } catch (e) { return new Intl.DateTimeFormat('en', Object.assign({ timeZone: 'UTC' }, o)); } }
	var fDow = F({ weekday: 'short' });
	var fMonth = F({ month: 'long', year: 'numeric' });
	var fShort = F({ month: 'short', day: 'numeric' });
	var fLong = F({ weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });

	var STATUS_LABEL = { blocked: 'Blocked', confirmed: 'Booked', pending: 'Request' };

	function Timeline(el) {
		this.el = el;
		this.property = +el.getAttribute('data-property') || 0;
		this.days = +el.getAttribute('data-days') || 35;
		if (this.property) { el.classList.add('is-single'); }
		this.start = addDays(A.today, -2);
		this.data = null;
		this.drag = null;
		this.build();
		this.load();
		var self = this;
		document.addEventListener('jcr:timeline-refresh', function () { self.load(); });
	}

	Timeline.prototype.build = function () {
		var opts = [14, 35, 60, 90, 180].map(function (n) { return '<option value="' + n + '">' + n + ' ' + (T.days || 'days') + '</option>'; }).join('');
		this.el.innerHTML = '<div class="jcr-tl__toolbar">'
			+ '<div class="jcr-tl__navs"><button type="button" class="button" data-act="prev" aria-label="Back">&lsaquo;</button>'
			+ '<button type="button" class="button" data-act="today">' + esc(T.today || 'Today') + '</button>'
			+ '<button type="button" class="button" data-act="next" aria-label="Forward">&rsaquo;</button>'
			+ '<strong class="jcr-tl__range"></strong></div>'
			+ '<div class="jcr-tl__tools"><label>' + esc(T.showing || 'Show') + ' <select data-act="days">' + opts + '</select></label>'
			+ '<button type="button" class="button button-primary" data-act="add">' + esc(T.add || 'Add') + '</button></div>'
			+ '</div>'
			+ '<div class="jcr-tl__legend"><span class="is-confirmed">' + esc(A.statuses ? A.statuses.confirmed : 'Confirmed') + '</span><span class="is-blocked">' + esc(A.statuses ? A.statuses.blocked : 'Blocked') + '</span><span class="is-pending">' + esc(A.statuses ? A.statuses.pending : 'Request') + '</span><em>' + esc(T.blockHint || '') + '</em></div>'
			+ '<div class="jcr-tl__scroll"><div class="jcr-tl__body"><div class="jcr-tl__loading"></div></div></div>';
		var sel = this.el.querySelector('[data-act="days"]');
		sel.value = String(this.days);
		var self = this;
		this.el.querySelector('.jcr-tl__toolbar').addEventListener('click', function (e) {
			var b = e.target.closest('button[data-act]');
			if (!b) { return; }
			var act = b.getAttribute('data-act');
			var step = Math.max(7, Math.round(self.days / 2));
			if (act === 'prev') { self.start = addDays(self.start, -step); self.load(); }
			if (act === 'next') { self.start = addDays(self.start, step); self.load(); }
			if (act === 'today') { self.start = addDays(A.today, -2); self.load(); }
			if (act === 'add') { self.openModal(null, { property_id: self.property || '', start_date: A.today, end_date: addDays(A.today, 1), status: 'blocked' }); }
		});
		sel.addEventListener('change', function () { self.days = +sel.value; self.load(); });
		this.body = this.el.querySelector('.jcr-tl__body');
		this.body.addEventListener('pointerdown', function (e) { self.onDown(e); });
		this.body.addEventListener('click', function (e) {
			var bar = e.target.closest('.jcr-tl__bar');
			if (bar) { self.openModal(self.findBooking(+bar.getAttribute('data-id'))); }
		});
	};

	Timeline.prototype.end = function () { return addDays(this.start, this.days); };

	Timeline.prototype.load = function () {
		var self = this;
		var path = '/jcr/v1/admin/calendar?from=' + this.start + '&to=' + this.end() + (this.property ? '&property=' + this.property : '');
		this.el.classList.add('is-loading');
		apiFetch({ path: path }).then(function (d) {
			self.data = d;
			self.render();
		}).catch(function (err) {
			self.body.innerHTML = '<p class="jcr-tl__error">' + esc((err && err.message) || T.error) + '</p>';
		}).then(function () { self.el.classList.remove('is-loading'); });
	};

	Timeline.prototype.findBooking = function (id) {
		var list = (this.data && this.data.bookings) || [];
		for (var i = 0; i < list.length; i++) { if (list[i].id === id) { return list[i]; } }
		return null;
	};

	Timeline.prototype.render = function () {
		var d = this.data;
		var days = this.days;
		var start = this.start;
		var end = this.end();
		this.el.querySelector('.jcr-tl__range').textContent = fShort.format(parse(start)) + ' – ' + fLong.format(parse(addDays(end, -1)));
		if (!d.properties.length) {
			this.body.innerHTML = '<p class="jcr-tl__error">' + esc(T.noProps) + '</p>';
			return;
		}
		var cols = [];
		for (var i = 0; i < days; i++) { cols.push(addDays(start, i)); }

		var html = '<div class="jcr-tl" style="--days:' + days + '">';
		// Month row + day row.
		html += '<div class="jcr-tl__row jcr-tl__row--head"><div class="jcr-tl__name jcr-tl__corner"></div><div class="jcr-tl__cells">';
		cols.forEach(function (c, idx) {
			var dt = parse(c);
			var dow = dt.getUTCDay();
			var cls = 'jcr-tl__day' + (c === A.today ? ' is-today' : '') + (dow === 0 || dow === 6 ? ' is-weekend' : '') + (dt.getUTCDate() === 1 ? ' is-month' : '');
			var month = (idx === 0 || dt.getUTCDate() === 1) ? '<span class="jcr-tl__month">' + esc(fMonth.format(dt)) + '</span>' : '';
			html += '<div class="' + cls + '">' + month + '<small>' + esc(fDow.format(dt)) + '</small><b>' + dt.getUTCDate() + '</b></div>';
		});
		html += '</div></div>';

		var bookings = d.bookings || [];
		d.properties.forEach(function (p) {
			var tag = p.hidden ? '<em>' + esc(T.hidden) + '</em>' : (p.status !== 'publish' ? '<em>' + esc(T.draft) + '</em>' : '');
			html += '<div class="jcr-tl__row' + (p.hidden ? ' is-hidden' : '') + '" data-pid="' + p.id + '">'
				+ '<div class="jcr-tl__name">' + (p.thumb ? '<img src="' + esc(p.thumb) + '" alt="">' : '<span class="jcr-tl__noimg"></span>')
				+ '<a href="' + esc(p.edit) + '" title="' + esc(p.title) + '">' + esc(p.title) + '</a>' + tag + '</div>'
				+ '<div class="jcr-tl__cells" data-pid="' + p.id + '">';
			cols.forEach(function (c) {
				var dt = parse(c);
				var dow = dt.getUTCDay();
				html += '<div class="jcr-tl__cell' + (c === A.today ? ' is-today' : '') + (dow === 0 || dow === 6 ? ' is-weekend' : '') + (c < A.today ? ' is-past' : '') + '" data-date="' + c + '"></div>';
			});
			bookings.filter(function (b) { return b.property_id === p.id; }).forEach(function (b) {
				var s = b.start_date < start ? start : b.start_date;
				var e = b.end_date > end ? end : b.end_date;
				if (e <= s) { return; }
				var left = b.start_date < start ? 0 : (diff(start, b.start_date) + 0.5) / days;
				var right = b.end_date > end ? 1 : (diff(start, b.end_date) + 0.5) / days;
				var nights = b.open_end ? '' : diff(b.start_date, b.end_date) + ' ' + (T.nights || 'nights');
				var label = b.guest_name || STATUS_LABEL[b.status] || b.status;
				var title = label + ' · ' + fShort.format(parse(b.start_date)) + ' → ' + (b.open_end ? (T.furtherNote || 'until further notice') : fShort.format(parse(b.end_date))) + (nights ? ' (' + nights + ')' : '');
				html += '<button type="button" class="jcr-tl__bar is-' + esc(b.status) + (b.open_end ? ' is-open' : '') + (b.source === 'ical' ? ' is-ical' : '') + '" data-id="' + b.id + '" style="left:' + (left * 100) + '%;width:' + ((right - left) * 100) + '%" title="' + esc(title) + '">'
					+ '<span>' + esc(label) + '</span>' + (nights ? '<small>' + esc(nights) + '</small>' : '') + '</button>';
			});
			html += '<div class="jcr-tl__sel" hidden></div></div></div>';
		});
		html += '</div>';
		this.body.innerHTML = html;
		var todayCell = this.body.querySelector('.jcr-tl__day.is-today');
		if (todayCell && this.days > 40) {
			var scroller = this.el.querySelector('.jcr-tl__scroll');
			scroller.scrollLeft = Math.max(0, todayCell.offsetLeft - 260);
		}
	};

	/* Drag to select ---------------------------------------------------------- */

	Timeline.prototype.onDown = function (e) {
		if (e.button !== 0) { return; }
		var cell = e.target.closest('.jcr-tl__cell');
		if (!cell || e.target.closest('.jcr-tl__bar')) { return; }
		e.preventDefault();
		var row = cell.parentNode;
		var cells = [].slice.call(row.querySelectorAll('.jcr-tl__cell'));
		var self = this;
		this.drag = { row: row, cells: cells, a: cells.indexOf(cell), b: cells.indexOf(cell), pid: +row.getAttribute('data-pid') };
		var sel = row.querySelector('.jcr-tl__sel');
		function paint() {
			var lo = Math.min(self.drag.a, self.drag.b);
			var hi = Math.max(self.drag.a, self.drag.b);
			sel.hidden = false;
			sel.style.left = (lo / self.days * 100) + '%';
			sel.style.width = ((hi - lo + 1) / self.days * 100) + '%';
		}
		function move(ev) {
			var r = row.getBoundingClientRect();
			var idx = Math.floor((ev.clientX - r.left) / (r.width / self.days));
			self.drag.b = Math.max(0, Math.min(self.days - 1, idx));
			paint();
		}
		function up() {
			document.removeEventListener('pointermove', move);
			document.removeEventListener('pointerup', up);
			var lo = Math.min(self.drag.a, self.drag.b);
			var hi = Math.max(self.drag.a, self.drag.b);
			var startDate = cells[lo].getAttribute('data-date');
			var endDate = addDays(cells[hi].getAttribute('data-date'), 1);
			var pid = self.drag.pid;
			self.drag = null;
			sel.hidden = true;
			self.openModal(null, { property_id: pid, start_date: startDate, end_date: endDate, status: 'blocked' });
		}
		paint();
		document.addEventListener('pointermove', move);
		document.addEventListener('pointerup', up);
	};

	/* Modal ----------------------------------------------------------------------- */

	Timeline.prototype.openModal = function (booking, defaults) {
		var self = this;
		var b = booking || Object.assign({ id: 0, status: 'blocked', guest_name: '', guest_email: '', guest_phone: '', guests: 0, message: '', admin_note: '', open_end: false }, defaults || {});
		var props = (this.data && this.data.properties) || [];
		var options = props.map(function (p) { return '<option value="' + p.id + '"' + (+b.property_id === p.id ? ' selected' : '') + '>' + esc(p.title) + '</option>'; }).join('');
		var end = b.open_end ? addDays(b.start_date, 1) : b.end_date;
		var st = A.statuses || {};
		var wrap = document.createElement('div');
		wrap.className = 'jcr-amodal';
		wrap.innerHTML = '<div class="jcr-amodal__backdrop" data-close></div><form class="jcr-amodal__box" novalidate>'
			+ '<h2>' + esc(b.id ? T.editBooking : T.newBooking) + '</h2>'
			+ '<label class="jcr-af"><span>' + esc(T.property) + '</span><select name="property_id" required' + (this.property ? ' disabled' : '') + '>' + options + '</select></label>'
			+ '<div class="jcr-af-row"><label class="jcr-af"><span>' + esc(T.from) + '</span><input type="date" name="start_date" value="' + esc(b.start_date) + '" required></label>'
			+ '<label class="jcr-af"><span>' + esc(T.to) + '</span><input type="date" name="end_date" value="' + esc(end) + '"' + (b.open_end ? ' disabled' : '') + '></label></div>'
			+ '<label class="jcr-af-check"><input type="checkbox" name="open_end"' + (b.open_end ? ' checked' : '') + '> ' + esc(T.openEnd) + '</label>'
			+ '<div class="jcr-af"><span>' + esc(T.type) + '</span><div class="jcr-af-seg">'
			+ ['blocked', 'confirmed', 'pending'].map(function (k) {
				return '<label class="is-' + k + '"><input type="radio" name="status" value="' + k + '"' + (b.status === k ? ' checked' : '') + '><span>' + esc(st[k] || k) + '</span></label>';
			}).join('') + '</div></div>'
			+ '<div class="jcr-af-guest">'
			+ '<div class="jcr-af-row"><label class="jcr-af"><span>' + esc(T.guestName) + '</span><input type="text" name="guest_name" value="' + esc(b.guest_name) + '"></label>'
			+ '<label class="jcr-af jcr-af--sm"><span>' + esc(T.guests) + '</span><input type="number" min="0" name="guests" value="' + (b.guests || '') + '"></label></div>'
			+ '<div class="jcr-af-row"><label class="jcr-af"><span>' + esc(T.email) + '</span><input type="email" name="guest_email" value="' + esc(b.guest_email) + '"></label>'
			+ '<label class="jcr-af"><span>' + esc(T.phone) + '</span><input type="text" name="guest_phone" value="' + esc(b.guest_phone) + '"></label></div>'
			+ (b.message ? '<div class="jcr-af"><span>' + esc(T.message) + '</span><blockquote>' + esc(b.message) + '</blockquote></div>' : '')
			+ '</div>'
			+ '<div class="jcr-af-rent"><div class="jcr-af-row">'
			+ '<label class="jcr-af jcr-af--sm"><span>' + esc(T.rentDay) + '</span><input type="number" min="0" max="31" name="rent_day" value="' + (b.rent_day ? b.rent_day : '') + '" placeholder="—"></label>'
			+ '<label class="jcr-af"><span>' + esc(T.rentAmount) + '</span><input type="number" min="0" step="any" name="rent_amount" value="' + esc(b.rent_amount || '') + '"></label>'
			+ '</div><p class="jcr-af-help">' + esc(T.rentHelp) + '</p></div>'
			+ '<label class="jcr-af"><span>' + esc(T.note) + '</span><textarea name="admin_note" rows="2">' + esc(b.admin_note || '') + '</textarea></label>'
			+ '<p class="jcr-amodal__err" role="alert"></p>'
			+ '<div class="jcr-amodal__actions">'
			+ (b.id ? '<button type="button" class="button-link button-link-delete" data-do="delete">' + esc(T.delete) + '</button>' : '<span></span>')
			+ '<div>'
			+ (b.id && b.status === 'pending' ? '<button type="button" class="button" data-do="decline">' + esc(T.decline) + '</button> <button type="button" class="button button-primary" data-do="approve">' + esc(T.approve) + '</button> ' : '')
			+ '<button type="button" class="button" data-close>' + esc(T.cancel) + '</button> '
			+ '<button type="submit" class="button button-primary">' + esc(T.save) + '</button>'
			+ '</div></div></form>';
		document.body.appendChild(wrap);
		var form = wrap.querySelector('form');
		var err = wrap.querySelector('.jcr-amodal__err');
		var endInput = form.querySelector('[name="end_date"]');
		var openEnd = form.querySelector('[name="open_end"]');
		var guestBox = wrap.querySelector('.jcr-af-guest');
		function syncType() {
			var v = (form.querySelector('[name="status"]:checked') || {}).value;
			guestBox.classList.toggle('is-muted', v === 'blocked');
			wrap.querySelector('.jcr-af-rent').hidden = v === 'pending';
		}
		form.addEventListener('change', function (e) {
			if (e.target === openEnd) { endInput.disabled = openEnd.checked; }
			if (e.target.name === 'status') { syncType(); }
			if (e.target.name === 'start_date' && endInput.value && endInput.value <= e.target.value) { endInput.value = addDays(e.target.value, 1); }
		});
		syncType();
		function close() { wrap.remove(); document.removeEventListener('keydown', onKey); }
		function onKey(e) { if (e.key === 'Escape') { close(); } }
		document.addEventListener('keydown', onKey);
		function payload(extra) {
			var data = {
				property_id: self.property || +form.querySelector('[name="property_id"]').value,
				start_date: form.querySelector('[name="start_date"]').value,
				end_date: endInput.value,
				open_end: openEnd.checked,
				status: (form.querySelector('[name="status"]:checked') || {}).value || 'blocked',
				guest_name: form.querySelector('[name="guest_name"]').value,
				guest_email: form.querySelector('[name="guest_email"]').value,
				guest_phone: form.querySelector('[name="guest_phone"]').value,
				guests: form.querySelector('[name="guests"]').value,
				admin_note: form.querySelector('[name="admin_note"]').value,
				rent_day: form.querySelector('[name="rent_day"]').value || 0,
				rent_amount: form.querySelector('[name="rent_amount"]').value
			};
			return Object.assign(data, extra || {});
		}
		function send(req) {
			err.textContent = '';
			wrap.classList.add('is-busy');
			return req.then(function () { close(); self.load(); }).catch(function (e) {
				err.textContent = (e && e.message) || T.error;
			}).then(function () { wrap.classList.remove('is-busy'); });
		}
		wrap.addEventListener('click', function (e) {
			if (e.target.closest('[data-close]')) { close(); return; }
			var btn = e.target.closest('[data-do]');
			if (!btn) { return; }
			var act = btn.getAttribute('data-do');
			if (act === 'delete') {
				if (window.confirm(T.confirmDel)) {
					send(apiFetch({ path: '/jcr/v1/admin/bookings/' + b.id, method: 'DELETE' }));
				}
			} else if (act === 'approve' || act === 'decline') {
				send(apiFetch({ path: '/jcr/v1/admin/bookings/' + b.id, method: 'POST', data: payload({ status: act === 'approve' ? 'confirmed' : 'declined' }) }));
			}
		});
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var data = payload();
			if (!data.start_date || (!data.open_end && !data.end_date)) { err.textContent = T.error; return; }
			send(apiFetch({ path: '/jcr/v1/admin/bookings' + (b.id ? '/' + b.id : ''), method: 'POST', data: data }));
		});
		var first = form.querySelector('[name="start_date"]');
		if (first) { first.focus(); }
	};

	function boot() {
		if (!apiFetch) { return; }
		document.querySelectorAll('[data-jcr-timeline]').forEach(function (el) {
			if (!el.__jcr) { el.__jcr = new Timeline(el); }
		});
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
