/* JC Rentals admin: list toggles, gallery manager, map pin picker, details repeater, importer, iCal sync. */
(function ($) {
	'use strict';

	var A = window.JCRAdmin || {};
	var T = A.i18n || {};
	var apiFetch = window.wp && window.wp.apiFetch;

	/* One-click toggles in the property list ---------------------------------- */
	$(document).on('click', '.jcr-toggle', function (e) {
		e.preventDefault();
		var $b = $(this);
		var field = $b.data('jcr-toggle');
		var on = !$b.hasClass('is-on');
		// "On website" switch shows visibility, which is the opposite of the stored "hidden" flag.
		var value = field === 'hidden' ? !on : on;
		$b.toggleClass('is-on', on).attr('aria-pressed', on ? 'true' : 'false').addClass('is-busy');
		apiFetch({ path: '/jcr/v1/admin/toggle/' + $b.data('id'), method: 'POST', data: { field: field, value: value } })
			.then(function () { $b.removeClass('is-busy'); })
			.catch(function () {
				$b.removeClass('is-busy').toggleClass('is-on', !on).attr('aria-pressed', !on ? 'true' : 'false');
				window.alert(T.error);
			});
	});

	/* Old price field follows the "Price reduced" checkbox --------------------- */
	$('[data-jcr-toggle-target]').each(function () {
		var $c = $(this);
		var $t = $($c.data('jcr-toggle-target'));
		var sync = function () { $t.toggle($c.is(':checked')); };
		$c.on('change', sync);
		sync();
	});

	/* Gallery ------------------------------------------------------------------- */
	$('[data-jcr-gallery-mb]').each(function () {
		var $box = $(this);
		var $input = $box.find('input[type=hidden]');
		var $list = $box.find('.jcr-gallery-mb__list');
		var frame;

		function save() {
			$input.val($list.children('li').map(function () { return $(this).data('id'); }).get().join(','));
		}
		$list.sortable({ items: 'li', cursor: 'move', tolerance: 'pointer', update: save });
		$list.on('click', '.jcr-gallery-mb__remove', function (e) {
			e.preventDefault();
			$(this).closest('li').remove();
			save();
		});
		$box.on('click', '.jcr-gallery-mb__add', function (e) {
			e.preventDefault();
			if (!frame) {
				frame = wp.media({ title: T.pickPhotos, button: { text: T.usePhotos }, library: { type: 'image' }, multiple: 'add' });
				frame.on('select', function () {
					var existing = $input.val() ? $input.val().split(',') : [];
					frame.state().get('selection').each(function (att) {
						var a = att.toJSON();
						if (existing.indexOf(String(a.id)) !== -1) { return; }
						var src = (a.sizes && (a.sizes.thumbnail || a.sizes.medium) || a).url;
						$list.append('<li data-id="' + a.id + '"><img src="' + src + '" alt=""><button type="button" class="jcr-gallery-mb__remove" aria-label="Remove">&times;</button></li>');
					});
					save();
				});
			}
			frame.open();
		});
	});

	/* Map pin picker ------------------------------------------------------------ */
	function initPicker($wrap) {
		if (!window.L) { return; }
		var $lat = $wrap.find('[data-jcr-lat]');
		var $lng = $wrap.find('[data-jcr-lng]');
		var el = $wrap.find('.jcr-locpicker__map')[0];
		var m = A.map || {};
		var has = $lat.val() !== '' && $lng.val() !== '';
		var center = has ? [parseFloat($lat.val()), parseFloat($lng.val())] : [parseFloat($wrap.data('default-lat')) || m.lat, parseFloat($wrap.data('default-lng')) || m.lng];
		var map = L.map(el).setView(center, has ? 16 : (m.zoom || 14));
		L.tileLayer(m.tiles || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
		var marker = null;
		function place(lat, lng, pan) {
			lat = Math.round(lat * 1e6) / 1e6;
			lng = Math.round(lng * 1e6) / 1e6;
			$lat.val(lat);
			$lng.val(lng);
			if (!marker) {
				marker = L.marker([lat, lng], { draggable: true }).addTo(map);
				marker.on('dragend', function () { var p = marker.getLatLng(); place(p.lat, p.lng, false); });
			} else {
				marker.setLatLng([lat, lng]);
			}
			if (pan) { map.setView([lat, lng], Math.max(map.getZoom(), 16)); }
		}
		if (has) { place(center[0], center[1], false); }
		map.on('click', function (e) { place(e.latlng.lat, e.latlng.lng, false); });
		$lat.add($lng).on('change', function () {
			var a = parseFloat($lat.val());
			var b = parseFloat($lng.val());
			if (!isNaN(a) && !isNaN(b)) { place(a, b, true); }
		});
		$wrap.find('.jcr-locpicker__clear').on('click', function () {
			if (marker) { map.removeLayer(marker); marker = null; }
			$lat.val('');
			$lng.val('');
		});
		function search() {
			var q = $wrap.find('.jcr-locpicker__search input').val();
			if (!q) { return; }
			var url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=bz&q=' + encodeURIComponent(q);
			fetch(url, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (res) {
				if (res && res[0]) { place(parseFloat(res[0].lat), parseFloat(res[0].lon), true); } else { window.alert(T.notFound); }
			}).catch(function () { window.alert(T.notFound); });
		}
		$wrap.find('.jcr-locpicker__search button').on('click', search);
		$wrap.find('.jcr-locpicker__search input').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });
		// Meta boxes can start collapsed or resize; keep the map sized correctly.
		if (window.ResizeObserver) { new ResizeObserver(function () { map.invalidateSize(); }).observe(el); }
	}
	$(window).on('load', function () { $('[data-jcr-locpicker]').each(function () { initPicker($(this)); }); });

	/* Extra details repeater ----------------------------------------------------- */
	$('[data-jcr-repeater]').each(function () {
		var $r = $(this);
		var $list = $r.find('.jcr-repeater__list');
		var tpl = $r.find('template')[0];
		function renumber() {
			$list.children('li').each(function (i) {
				$(this).find('input').each(function () {
					var key = $(this).attr('data-name') || ($(this).attr('name') || '').replace(/.*\[(label|value)\]$/, '$1');
					$(this).attr('data-name', key).attr('name', 'jcr[details][' + i + '][' + key + ']');
				});
			});
		}
		$list.sortable({ handle: '.jcr-repeater__handle', update: renumber });
		$r.on('click', '.jcr-repeater__add', function (e) {
			e.preventDefault();
			$list.append(document.importNode(tpl.content, true));
			renumber();
			$list.children('li').last().find('input').first().trigger('focus');
		});
		$r.on('click', '.jcr-repeater__remove', function (e) {
			e.preventDefault();
			$(this).closest('li').remove();
			renumber();
		});
		renumber();
	});

	/* Legacy importer ---------------------------------------------------------- */
	$('[data-jcr-import]').each(function () {
		var $w = $(this);
		var $btn = $w.find('button');
		var $bar = $w.find('.jcr-import__bar');
		var $fill = $bar.find('span');
		var $status = $w.find('.jcr-import__status');
		function step(cursor) {
			apiFetch({ path: '/jcr/v1/admin/import', method: 'POST', data: { cursor: cursor } }).then(function (r) {
				$fill.css('width', Math.round((r.progress || 0) * 100) + '%');
				$status.text(r.message || '');
				if (r.done) {
					$btn.prop('disabled', false);
					$status.html('<strong>' + (r.message || '') + '</strong> <a href="edit.php?post_type=jc_property">View properties &rarr;</a>');
				} else {
					step(r.cursor);
				}
			}).catch(function (err) {
				$btn.prop('disabled', false);
				$status.text((err && err.message) || T.error);
			});
		}
		$btn.on('click', function () {
			$btn.prop('disabled', true);
			$bar.prop('hidden', false);
			$status.text(T.importing);
			step('');
		});
	});

	/* Schedule → Viewing hours ---------------------------------------------------- */
	$('[data-jcr-day-open]').on('change', function () {
		$(this).closest('tr').toggleClass('is-closed', !this.checked);
	});
	var blockedIndex = 1000;
	$(document).on('click', '[data-jcr-blocked-add]', function (e) {
		e.preventDefault();
		var tpl = document.querySelector('[data-jcr-blocked-tpl]');
		var html = tpl.innerHTML.replace(/__i__/g, String(blockedIndex++));
		$('[data-jcr-blocked] tbody').append(html);
		$('[data-jcr-blocked] tbody tr').last().find('input[type="date"]').trigger('focus');
	});
	$(document).on('click', '[data-jcr-blocked-remove]', function (e) {
		e.preventDefault();
		$(this).closest('tr').remove();
	});

	/* iCal sync now -------------------------------------------------------------- */
	$(document).on('click', '[data-jcr-ical-sync]', function () {
		var $b = $(this);
		var $s = $b.siblings('.jcr-ical-status');
		$b.prop('disabled', true);
		$s.text(T.syncing);
		apiFetch({ path: '/jcr/v1/admin/ical-sync/' + $b.data('jcr-ical-sync'), method: 'POST' }).then(function (r) {
			$s.text(r.message || T.saved);
			document.dispatchEvent(new CustomEvent('jcr:timeline-refresh'));
		}).catch(function (err) {
			$s.text((err && err.message) || T.error);
		}).then(function () { $b.prop('disabled', false); });
	});
})(jQuery);
