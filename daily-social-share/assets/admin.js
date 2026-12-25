/* Daily Social Share: schedule screen, settings test button, media list tick box. */
(function ($) {
	'use strict';

	var D = window.dssData || {};
	var t = D.i18n || {};

	function call(action, data) {
		var d = $.Deferred();
		$.post(D.ajaxUrl, $.extend({}, data, { action: action, nonce: D.nonce }))
			.done(function (res) {
				if (res && res.success) {
					d.resolve(res.data || {});
				} else {
					d.reject(res && res.data && res.data.message ? res.data.message : t.error);
				}
			})
			.fail(function (xhr) {
				var res = xhr && xhr.responseJSON;
				d.reject(res && res.data && res.data.message ? res.data.message : t.error);
			});
		return d.promise();
	}

	/* ---------- Media library (list view) ---------- */

	$(document).on('change', '.dss-media-toggle', function () {
		var $box = $(this);
		var on = $box.is(':checked');
		$box.prop('disabled', true);
		call('dss_toggle_media', { id: $box.data('id'), on: on ? '1' : '0' })
			.fail(function (message) {
				$box.prop('checked', !on);
				window.alert(message);
			})
			.always(function () {
				$box.prop('disabled', false);
			});
	});

	/* ---------- Settings ---------- */

	$('#dss-check-connection').on('click', function () {
		var $btn = $(this);
		var $out = $('#dss-check-result');
		$btn.prop('disabled', true);
		$out.removeClass('is-error is-ok').text(t.checking);
		call('dss_check_connection', {})
			.done(function (r) {
				$out.addClass(r.warn ? 'is-error' : 'is-ok').text(r.message);
				if (r.ig_id) {
					$('#dss-ig-id').val(r.ig_id);
				}
			})
			.fail(function (message) {
				$out.addClass('is-error').text(message);
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	$('#dss-make-permanent').on('click', function () {
		var $btn = $(this);
		var $out = $('#dss-permanent-result');
		$btn.prop('disabled', true);
		$out.removeClass('is-error is-ok').text(t.working);
		call('dss_make_permanent', {})
			.done(function (r) {
				$out.addClass(r.warn ? 'is-error' : 'is-ok').text(r.message);
			})
			.fail(function (message) {
				$out.addClass('is-error').text(message);
			})
			.always(function () {
				$btn.prop('disabled', false);
			});
	});

	/* ---------- Schedule ---------- */

	var $list = $('#dss-list');
	if (!$list.length) {
		return;
	}

	function card(el) {
		return $(el).closest('.dss-card');
	}

	function say($c, text, isError) {
		$c.find('.dss-msg').text(text || '').toggleClass('is-error', !!isError);
	}

	function busy($c, on) {
		$c.toggleClass('is-busy', on).find('button, textarea, input').prop('disabled', on);
	}

	function setStatus($c, status, label) {
		$c.removeClass('status-draft status-approved status-failed').addClass('status-' + status).attr('data-status', status);
		$c.find('.dss-badge').text(label);
		$c.find('.dss-approve').text(status === 'approved' ? t.unapprove : t.approve);
		if (status !== 'failed') {
			$c.find('.dss-error').remove();
		}
	}

	function saveCaption($c) {
		var $ta = $c.find('.dss-caption');
		var val = $ta.val();
		if (val === $ta.data('saved')) {
			return $.Deferred().resolve().promise();
		}
		say($c, t.saving);
		return call('dss_save_caption', { id: $c.data('id'), caption: val })
			.done(function () {
				$ta.data('saved', val);
				say($c, t.saved);
			})
			.fail(function (message) {
				say($c, message, true);
			});
	}

	function generate($c) {
		busy($c, true);
		say($c, t.writing);
		return call('dss_generate', { id: $c.data('id'), notes: $c.find('.dss-notes').val() || '' })
			.done(function (r) {
				$c.find('.dss-caption').val(r.caption).data('saved', r.caption);
				// The place is known now: the red flag goes, and the photograph
				// shows its new name if it was given one.
				$c.removeClass('needs-info').find('.dss-warning').filter(function () { return /^NEEDS YOU/.test($(this).text()); }).remove();
				if (r.title) {
					$c.find('.dss-title strong').text(r.title);
				}
				$c.attr('data-needs-caption', '0');
				setStatus($c, r.status, r.label);
				say($c, '');
			})
			.fail(function (message) {
				say($c, message, true);
			})
			.always(function () {
				busy($c, false);
			});
	}

	// Write any missing posts one at a time when the page opens.
	function autoGenerate() {
		if (!D.hasKey) {
			return;
		}
		var $next = $list.find('.dss-card[data-needs-caption="1"]').first();
		if (!$next.length) {
			return;
		}
		$next.attr('data-needs-caption', '0');
		generate($next).done(autoGenerate);
	}

	function sortByDate() {
		var cards = $list.children('.dss-card').get();
		cards.sort(function (a, b) {
			var da = a.getAttribute('data-date');
			var db = b.getAttribute('data-date');
			return da < db ? -1 : da > db ? 1 : 0;
		});
		$.each(cards, function (i, el) {
			$list.append(el);
		});
	}

	function sendOrder() {
		var ids = $list.find('.dss-card.is-editable').map(function () {
			return $(this).data('id');
		}).get();

		call('dss_reorder', { ids: ids })
			.done(function (r) {
				$.each(r.dates || {}, function (id, info) {
					var $c = $list.find('.dss-card[data-id="' + id + '"]');
					$c.attr('data-date', info.date);
					$c.find('.dss-date').val(info.date);
					$c.find('.dss-day').text(info.label);
				});
				sortByDate();
			})
			.fail(function (message) {
				window.alert(message);
				window.location.reload();
			});
	}

	$list.find('.dss-caption').each(function () {
		$(this).data('saved', $(this).val());
	});

	$list.on('change', '.dss-caption', function () {
		saveCaption(card(this));
	});

	$list.on('click', '.dss-approve', function () {
		var $c = card(this);
		var approving = $c.attr('data-status') !== 'approved';
		saveCaption($c).done(function () {
			busy($c, true);
			call('dss_set_status', { id: $c.data('id'), status: approving ? 'approved' : 'draft' })
				.done(function (r) {
					setStatus($c, r.status, r.label);
					say($c, '');
				})
				.fail(function (message) {
					say($c, message, true);
				})
				.always(function () {
					busy($c, false);
				});
		});
	});

	$list.on('click', '.dss-regenerate', function () {
		generate(card(this));
	});

	$list.on('click', '.dss-skip', function () {
		var $c = card(this);
		if (!window.confirm(t.confirmSkip)) {
			return;
		}
		busy($c, true);
		call('dss_skip', { id: $c.data('id') })
			.done(function () {
				window.location.reload();
			})
			.fail(function (message) {
				busy($c, false);
				say($c, message, true);
			});
	});

	$list.on('click', '.dss-post-now', function () {
		var $c = card(this);
		if (!window.confirm($c.attr('data-status') === 'draft' ? t.confirmPostDraft : t.confirmPost)) {
			return;
		}
		saveCaption($c).done(function () {
			busy($c, true);
			call('dss_post_now', { id: $c.data('id') })
				.fail(function (message) {
					window.alert(message);
				})
				.always(function () {
					window.location.reload();
				});
		});
	});

	$list.on('change', '.dss-date', function () {
		var $c = card(this);
		var value = $(this).val();
		if (!value) {
			$(this).val($c.attr('data-date'));
			return;
		}
		busy($c, true);
		call('dss_set_date', { id: $c.data('id'), date: value })
			.fail(function (message) {
				window.alert(message);
			})
			.always(function () {
				window.location.reload();
			});
	});

	$list.on('click', '.dss-up, .dss-down', function () {
		var $c = card(this);
		var up = $(this).hasClass('dss-up');
		var $target = up ? $c.prevAll('.is-editable').first() : $c.nextAll('.is-editable').first();
		if (!$target.length) {
			return;
		}
		if (up) {
			$c.insertBefore($target);
		} else {
			$c.insertAfter($target);
		}
		sendOrder();
	});

	$('#dss-approve-all').on('click', function () {
		if (!window.confirm(t.confirmAll)) {
			return;
		}
		$(this).prop('disabled', true);
		call('dss_approve_all', {})
			.fail(function (message) {
				window.alert(message);
			})
			.always(function () {
				window.location.reload();
			});
	});

	if ($.fn.sortable) {
		$list.sortable({
			items: '.dss-card.is-editable',
			handle: '.dss-handle',
			axis: 'y',
			placeholder: 'dss-placeholder',
			forcePlaceholderSize: true,
			update: sendOrder
		});
	}

	autoGenerate();
})(jQuery);
