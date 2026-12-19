/* Wesley Brown theme admin: gallery photo board and the media library favourite toggle. */
(function ($) {
	'use strict';

	var D = window.wbgData || {};
	var t = D.i18n || {};

	function setFavourite(id, on) {
		return $.post(D.ajaxUrl, { action: 'wbg_toggle_favourite', nonce: D.nonce, id: id, on: on ? '1' : '0' });
	}

	/* ---------- Media library: favourite toggle (list view) ---------- */

	$(document).on('change', '.wbg-fav-toggle', function () {
		var $box = $(this);
		var on = $box.is(':checked');
		$box.prop('disabled', true);
		setFavourite($box.data('id'), on)
			.fail(function () {
				$box.prop('checked', !on);
				window.alert(t.error);
			})
			.always(function () {
				$box.prop('disabled', false);
			});
	});

	/* ---------- Media library: gallery tick boxes (list view) ---------- */

	$(document).on('change', '.wbg-gallery-toggle', function () {
		var $box = $(this);
		var on = $box.is(':checked');
		var $label = $box.closest('label');
		$box.prop('disabled', true);
		$.post(D.ajaxUrl, { action: 'wbg_toggle_gallery', nonce: D.nonce, id: $box.data('id'), gallery: $box.data('gallery'), on: on ? '1' : '0' })
			.done(function (res) {
				if (!res || !res.success) {
					$box.prop('checked', !on);
					window.alert(res && res.data && res.data.message ? res.data.message : t.error);
					return;
				}
				$label.addClass('is-saved');
				setTimeout(function () { $label.removeClass('is-saved'); }, 900);
			})
			.fail(function () {
				$box.prop('checked', !on);
				window.alert(t.error);
			})
			.always(function () {
				$box.prop('disabled', false);
			});
	});

	/* ---------- Gallery photo board ---------- */

	var $thumbs = $('#wbg-thumbs');
	var $field = $('#wbg-images-field');
	if (!$thumbs.length || !$field.length) {
		return;
	}

	function sync() {
		var ids = $thumbs.children('li').map(function () {
			return $(this).data('id');
		}).get();
		$field.val(ids.join(','));
		$('.wbg-count').text(ids.length + ' ' + t.images);
		$('.wbg-empty-note').toggle(ids.length === 0);
	}

	function has(id) {
		return $thumbs.children('li[data-id="' + id + '"]').length > 0;
	}

	function thumbUrl(a) {
		if (a.sizes && a.sizes.medium) {
			return a.sizes.medium.url;
		}
		if (a.sizes && a.sizes.thumbnail) {
			return a.sizes.thumbnail.url;
		}
		return a.url;
	}

	function tile(a) {
		return $('<li></li>')
			.attr('data-id', a.id)
			.attr('data-date', a.date ? new Date(a.date).getTime() : Date.now())
			.append($('<img alt="" />').attr('src', thumbUrl(a)))
			.append($('<button type="button" class="wbg-star" aria-pressed="false"></button>').attr('aria-label', t.star))
			.append($('<button type="button" class="wbg-remove">&times;</button>').attr('aria-label', t.remove));
	}

	$('.wbg-add').on('click', function () {
		var where = $(this).data('where');
		var frame = wp.media({
			title: t.choose,
			button: { text: t.add },
			library: { type: 'image' },
			multiple: 'add'
		});

		frame.on('select', function () {
			var $new = $();
			$.each(frame.state().get('selection').toJSON(), function (i, a) {
				if (!has(a.id)) {
					$new = $new.add(tile(a));
				}
			});
			if (where === 'start') {
				$thumbs.prepend($new);
			} else {
				$thumbs.append($new);
			}
			sync();
		});

		frame.open();
	});

	$thumbs.on('click', '.wbg-remove', function () {
		$(this).closest('li').remove();
		sync();
	});

	// The star saves straight away; it is a property of the photo, not the gallery.
	$thumbs.on('click', '.wbg-star', function () {
		var $btn = $(this);
		var $li = $btn.closest('li');
		var on = !$li.hasClass('is-fav');
		$li.toggleClass('is-fav', on);
		$btn.attr('aria-pressed', on ? 'true' : 'false');
		setFavourite($li.data('id'), on).fail(function () {
			$li.toggleClass('is-fav', !on);
			$btn.attr('aria-pressed', on ? 'false' : 'true');
			window.alert(t.error);
		});
	});

	$('.wbg-reverse').on('click', function () {
		$thumbs.append($thumbs.children('li').get().reverse());
		sync();
	});

	$('.wbg-newest').on('click', function () {
		var items = $thumbs.children('li').get();
		items.sort(function (a, b) {
			return (parseInt(b.getAttribute('data-date'), 10) || 0) - (parseInt(a.getAttribute('data-date'), 10) || 0);
		});
		$thumbs.append(items);
		sync();
	});

	if ($.fn.sortable) {
		$thumbs.sortable({
			items: '> li',
			tolerance: 'pointer',
			placeholder: 'wbg-placeholder',
			forcePlaceholderSize: true,
			update: sync
		});
	}

	sync();
})(jQuery);
