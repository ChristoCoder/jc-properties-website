/**
 * JCRCal: dependency-free date range calendar.
 * Booked ranges are [start, end) pairs of YYYY-MM-DD strings (end = check-out day).
 * A night is unavailable if it is inside a booked range. A guest may check out on the
 * first day of someone else's booking.
 */
(function () {
	'use strict';

	var pad = function (n) { return (n < 10 ? '0' : '') + n; };
	function ymd(d) { return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()); }
	function parse(s) { var p = s.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
	function addDays(s, n) { var d = parse(s); d.setUTCDate(d.getUTCDate() + n); return ymd(d); }
	function addMonths(s, n) { var d = parse(s); d.setUTCDate(1); d.setUTCMonth(d.getUTCMonth() + n); return ymd(d); }
	function diff(a, b) { return Math.round((parse(b) - parse(a)) / 86400000); }
	function monthStart(s) { return s.slice(0, 8) + '01'; }

	var lang = (document.documentElement.lang || 'en').replace('_', '-');
	function dtf(o) {
		try { return new Intl.DateTimeFormat(lang, Object.assign({ timeZone: 'UTC' }, o)); } catch (e) { return new Intl.DateTimeFormat('en', Object.assign({ timeZone: 'UTC' }, o)); }
	}
	var fmtMonth = dtf({ month: 'long', year: 'numeric' });
	var fmtMonthShort = dtf({ month: 'short', year: 'numeric' });
	var fmtShort = dtf({ month: 'short', day: 'numeric' });
	var fmtDate = dtf({ month: 'short', day: 'numeric', year: 'numeric' });
	var fmtLong = dtf({ weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
	var weekdays = (function () {
		var f;
		try { f = new Intl.DateTimeFormat(lang, { weekday: 'narrow', timeZone: 'UTC' }); } catch (e) { f = new Intl.DateTimeFormat('en', { weekday: 'narrow', timeZone: 'UTC' }); }
		var out = [];
		for (var i = 0; i < 7; i++) { out.push(f.format(new Date(Date.UTC(2023, 0, 1 + i)))); } // 2023-01-01 is a Sunday
		return out;
	})();

	function JCRCal(el, opts) {
		var cfg = window.JCR || {};
		this.el = el;
		this.o = Object.assign({
			months: 2,
			today: cfg.today || ymd(new Date()),
			booked: [],
			start: null,
			end: null,
			minStay: 1,
			horizon: 730,
			onChange: null,
			// single: pick one day (e.g. a move-in date); the end date is set from outside.
			single: false,
			// isDisabled(day): extra rule for days that can't be picked as a start.
			isDisabled: null,
			// onDone: when set, a "Done" button is shown (used to close a pop-out calendar).
			onDone: null,
			i18n: (cfg.i18n || {})
		}, opts || {});
		this.start = this.o.start || null;
		this.end = this.o.end || null;
		this.hover = null;
		this.maxDate = addDays(this.o.today, this.o.horizon);
		this.view = monthStart(this.start || this.o.today);
		this.setBooked(this.o.booked, true);
		el.classList.add('jcr-cal');
		var self = this;
		el.addEventListener('click', function (e) { self.onClick(e); });
		el.addEventListener('mouseover', function (e) { self.onHover(e); });
		el.addEventListener('mouseleave', function () { if (self.hover) { self.hover = null; self.paint(); } });
		this.render();
	}

	JCRCal.prototype.setBooked = function (ranges, silent) {
		this.nights = Object.create(null);
		var floor = addDays(this.o.today, -40);
		var cap = addDays(this.maxDate, 1);
		(ranges || []).forEach(function (r) {
			var d = r[0] < floor ? floor : r[0];
			var end = r[1] > cap ? cap : r[1];
			var guard = 0;
			while (d < end && guard++ < 1200) { this.nights[d] = true; d = addDays(d, 1); }
		}, this);
		if (!silent) { this.render(); }
	};

	JCRCal.prototype.isBooked = function (d) { return !!this.nights[d]; };
	JCRCal.prototype.canStart = function (d) {
		return d >= this.o.today && d < this.maxDate && !this.isBooked(d) && !(this.o.isDisabled && this.o.isDisabled(d));
	};

	/** Latest possible end date for a stay starting on `start` (first booked night after it). */
	JCRCal.prototype.maxEndFor = function (start) {
		var d = start;
		for (var i = 0; i < this.o.horizon + 2; i++) {
			d = addDays(d, 1);
			if (this.isBooked(d) || d >= this.maxDate) { return d; }
		}
		return d;
	};

	JCRCal.prototype.picking = function () { return !this.o.single && !!(this.start && !this.end); };

	JCRCal.prototype.state = function (d, maxEnd) {
		var cls = [];
		var disabled = false;
		var picking = this.picking();
		if (d < this.o.today || d >= this.maxDate) { cls.push('is-past'); disabled = true; }
		else if (this.o.single) {
			if (this.isBooked(d)) { cls.push('is-booked'); disabled = true; }
			else if (!this.canStart(d)) { cls.push('is-unreachable'); disabled = true; }
		}
		else if (this.isBooked(d)) {
			cls.push('is-booked');
			// The first booked day can still be a check-out day.
			disabled = !(picking && d > this.start && d <= maxEnd && diff(this.start, d) >= this.o.minStay);
			if (!disabled) { cls.push('is-checkout-only'); }
		}
		if (picking && !disabled) {
			if (d > maxEnd) { cls.push('is-unreachable'); }
			else if (d > this.start && diff(this.start, d) < this.o.minStay) { cls.push('is-short'); }
		}
		var previewing = picking && this.hover && this.hover > this.start && this.hover <= maxEnd;
		if (d === this.start) { cls.push('is-start'); if (this.end || previewing) { cls.push('has-span'); } }
		if (d === this.end) { cls.push('is-end'); }
		if (this.start && this.end && d > this.start && d < this.end) { cls.push('is-range'); }
		if (previewing && d > this.start && d <= this.hover) { cls.push(d === this.hover ? 'is-preview-end' : 'is-preview'); }
		if (d === this.o.today) { cls.push('is-today'); }
		return { cls: cls, disabled: disabled };
	};

	JCRCal.prototype.render = function () {
		var i18n = this.o.i18n;
		var maxEnd = this.picking() ? this.maxEndFor(this.start) : null;
		var html = '<div class="jcr-cal__head">'
			+ '<button type="button" class="jcr-cal__nav" data-nav="-1" aria-label="Previous month"' + (this.view <= monthStart(this.o.today) ? ' disabled' : '') + '>' + icon('left') + '</button>'
			+ '<button type="button" class="jcr-cal__nav" data-nav="1" aria-label="Next month"' + (addMonths(this.view, this.o.months) > this.maxDate ? ' disabled' : '') + '>' + icon('right') + '</button>'
			+ '</div><div class="jcr-cal__months">';
		for (var m = 0; m < this.o.months; m++) {
			var first = addMonths(this.view, m);
			var fd = parse(first);
			var offset = fd.getUTCDay();
			var days = new Date(Date.UTC(fd.getUTCFullYear(), fd.getUTCMonth() + 1, 0)).getUTCDate();
			html += '<div class="jcr-cal__month"><div class="jcr-cal__title">' + fmtMonth.format(fd) + '</div><div class="jcr-cal__grid" role="grid">';
			weekdays.forEach(function (w) { html += '<span class="jcr-cal__dow">' + w + '</span>'; });
			for (var b = 0; b < offset; b++) { html += '<span class="jcr-cal__blank"></span>'; }
			for (var day = 1; day <= days; day++) {
				var d = first.slice(0, 8) + pad(day);
				var st = this.state(d, maxEnd);
				html += '<button type="button" class="jcr-cal__day ' + st.cls.join(' ') + '" data-date="' + d + '"' + (st.disabled ? ' disabled' : '') + ' aria-label="' + fmtLong.format(parse(d)) + (this.isBooked(d) ? ' – ' + (i18n.unavailable || 'Unavailable') : '') + '"><span>' + day + '</span></button>';
			}
			html += '</div></div>';
		}
		html += '</div><div class="jcr-cal__foot"><span class="jcr-cal__hint" aria-live="polite">' + this.hint() + '</span>'
			+ '<span class="jcr-cal__actions">'
			+ '<button type="button" class="jcr-link jcr-cal__clear"' + (this.start ? '' : ' hidden') + '>' + (i18n.clear || 'Clear dates') + '</button>'
			+ (this.o.onDone ? '<button type="button" class="jcr-btn jcr-btn--sm jcr-cal__done">' + (i18n.done || 'Done') + '</button>' : '')
			+ '</span></div>';
		this.el.innerHTML = html;
	};

	/** Update classes without rebuilding (used for hover previews). */
	JCRCal.prototype.paint = function () {
		var self = this;
		var maxEnd = this.picking() ? this.maxEndFor(this.start) : null;
		this.el.querySelectorAll('.jcr-cal__day').forEach(function (btn) {
			var st = self.state(btn.getAttribute('data-date'), maxEnd);
			btn.className = 'jcr-cal__day ' + st.cls.join(' ');
			btn.disabled = st.disabled;
		});
	};

	JCRCal.prototype.hint = function () {
		var i = this.o.i18n;
		if (this.o.single) {
			if (this.start && this.end) { return fmtDate.format(parse(this.start)) + ' → ' + fmtDate.format(parse(this.end)); }
			return this.start ? fmtDate.format(parse(this.start)) : (i.selectMoveIn || 'Select a move-in date');
		}
		if (this.start && this.end) {
			var n = diff(this.start, this.end);
			return fmtShort.format(parse(this.start)) + ' – ' + fmtShort.format(parse(this.end)) + ' · ' + n + ' ' + (n === 1 ? (i.night || 'night') : (i.nights || 'nights'));
		}
		if (this.start) {
			var s = i.selectCheckout || 'Select an end date';
			if (this.o.minStay > 1) { s += ' · ' + (i.minStay || 'Minimum stay: %d nights').replace('%d', this.o.minStay); }
			return s;
		}
		return i.selectCheckin || 'Select a start date';
	};

	JCRCal.prototype.onHover = function (e) {
		if (!this.picking()) { return; }
		var btn = e.target.closest('.jcr-cal__day');
		var d = btn ? btn.getAttribute('data-date') : null;
		if (d !== this.hover) { this.hover = d; this.paint(); }
	};

	JCRCal.prototype.onClick = function (e) {
		var nav = e.target.closest('.jcr-cal__nav');
		if (nav) {
			e.preventDefault();
			this.view = addMonths(this.view, +nav.getAttribute('data-nav'));
			this.render();
			return;
		}
		if (e.target.closest('.jcr-cal__clear')) {
			e.preventDefault();
			this.clear();
			return;
		}
		if (e.target.closest('.jcr-cal__done')) {
			e.preventDefault();
			if (typeof this.o.onDone === 'function') { this.o.onDone(); }
			return;
		}
		var btn = e.target.closest('.jcr-cal__day');
		if (!btn || btn.disabled) { return; }
		e.preventDefault();
		var d = btn.getAttribute('data-date');
		if (this.o.single) {
			if (this.canStart(d)) { this.start = d; this.end = null; }
		} else if (!this.start || this.end) {
			if (this.canStart(d)) { this.start = d; this.end = null; }
		} else if (d <= this.start) {
			if (this.canStart(d)) { this.start = d; }
		} else if (d <= this.maxEndFor(this.start)) {
			if (diff(this.start, d) >= this.o.minStay) { this.end = d; }
		} else if (this.canStart(d)) {
			this.start = d;
		}
		this.hover = null;
		this.render();
		this.emit();
	};

	JCRCal.prototype.set = function (start, end, silent) {
		this.start = start || null;
		this.end = (start && end && end > start) ? end : null;
		if (this.start && (this.start < monthStart(this.view) || this.start >= addMonths(this.view, this.o.months))) {
			this.view = monthStart(this.start);
		}
		this.render();
		if (!silent) { this.emit(); }
	};

	JCRCal.prototype.clear = function () { this.set(null, null); };

	/** True if the whole stay is free (used to validate dates coming from elsewhere). */
	JCRCal.prototype.isFree = function (start, end) {
		if (!start || !end || end <= start || start < this.o.today) { return false; }
		for (var d = start; d < end; d = addDays(d, 1)) { if (this.isBooked(d)) { return false; } }
		return true;
	};

	JCRCal.prototype.emit = function () {
		if (typeof this.o.onChange === 'function') { this.o.onChange(this.start, this.end); }
	};

	function icon(name) {
		var icons = (window.JCR && window.JCR.icons) || {};
		return icons[name] || (name === 'left' ? '&lsaquo;' : '&rsaquo;');
	}

	/** Same day n months later, clamped to the end of shorter months (Jan 31 + 1 → Feb 28). */
	function addMonthsKeepDay(s, n) {
		var p = s.split('-');
		var y = +p[0];
		var m = +p[1] - 1;
		var last = new Date(Date.UTC(y, m + n + 1, 0)).getUTCDate();
		return ymd(new Date(Date.UTC(y, m + n, Math.min(+p[2], last))));
	}

	JCRCal.util = {
		ymd: ymd, parse: parse, addDays: addDays, addMonths: addMonths, addMonthsKeepDay: addMonthsKeepDay, diff: diff,
		fmtShort: fmtShort, fmtLong: fmtLong, fmtDate: fmtDate, fmtMonth: fmtMonth, fmtMonthShort: fmtMonthShort
	};
	window.JCRCal = JCRCal;
})();
