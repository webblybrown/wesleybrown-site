/* Quick Rename: edit titles, descriptions and file names in place. */
(function () {
	'use strict';

	var R = window.wbtRename || {};
	var rows = Array.prototype.slice.call(document.querySelectorAll('.wbt-rn-row'));
	var status = document.querySelector('.wbt-rn-status');
	var context = document.getElementById('wbt-rn-context');
	var suggestAll = document.getElementById('wbt-rn-suggest-all');
	var saveAll = document.getElementById('wbt-rn-save-all');
	var auto = document.getElementById('wbt-rn-auto');

	// The tick box is remembered on this device.
	if (auto) {
		try { auto.checked = window.localStorage.getItem('wbtRenameAuto') !== '0'; } catch (e) { /* stays ticked */ }
		auto.addEventListener('change', function () {
			try { window.localStorage.setItem('wbtRenameAuto', auto.checked ? '1' : '0'); } catch (e) { /* not remembered */ }
		});
	}

	if (!rows.length) {
		return;
	}

	function post(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', R.nonce);
		Object.keys(data).forEach(function (key) { body.append(key, data[key]); });
		return fetch(R.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (response) { return response.json(); })
			.catch(function () { return { success: false, data: { message: 'The site did not answer. Try again.' } }; })
			.then(function (json) {
				if (json && json.success) {
					return json.data || {};
				}
				throw new Error(json && json.data && json.data.message ? json.data.message : 'Something went wrong. Try again.');
			});
	}

	function field(row, name) {
		return row.querySelector('[data-field="' + name + '"]');
	}

	function note(row, text, bad) {
		var node = row.querySelector('.wbt-rn-note');
		node.textContent = text || '';
		node.classList.toggle('is-bad', !!bad);
	}

	// File names: lower case, words joined by hyphens, as search engines prefer.
	function tidy(value) {
		return value.toLowerCase()
			.normalize('NFD').replace(/[̀-ͯ]/g, '')
			.replace(/&/g, ' and ')
			.replace(/[^a-z0-9]+/g, '-')
			.replace(/^-+|-+$/g, '');
	}

	function changed(row) {
		return ['title', 'alt', 'file'].some(function (name) {
			var input = field(row, name);
			return input.value !== input.getAttribute('data-saved');
		});
	}

	function mark(row) {
		row.classList.toggle('is-changed', changed(row));
		row.classList.remove('is-saved');
	}

	function save(row) {
		if (!changed(row)) {
			return Promise.resolve();
		}
		var file = field(row, 'file');
		file.value = tidy(file.value);
		row.classList.add('is-busy');
		note(row, 'Saving…');

		return post('wbt_rename_save', {
			id: row.getAttribute('data-id'),
			title: field(row, 'title').value,
			alt: field(row, 'alt').value,
			file: file.value
		}).then(function (data) {
			file.value = data.file;
			['title', 'alt', 'file'].forEach(function (name) {
				field(row, name).setAttribute('data-saved', field(row, name).value);
			});
			['alt', 'file'].forEach(function (name) { field(row, name).removeAttribute('data-touched'); });
			row.classList.remove('is-changed');
			row.classList.add('is-saved');
			note(row, 'Saved');
		}).catch(function (error) {
			note(row, error.message, true);
		}).then(function () {
			row.classList.remove('is-busy');
		});
	}

	function suggest(row) {
		row.classList.add('is-busy');
		note(row, 'Looking at the photograph…');
		return post('wbt_rename_suggest', {
			id: row.getAttribute('data-id'),
			context: context ? context.value.trim() : ''
		}).then(function (data) {
			field(row, 'title').value = data.title;
			field(row, 'alt').value = data.alt;
			field(row, 'file').value = data.file;
			mark(row);
			note(row, 'Suggested. Check it, then save.');
		}).catch(function (error) {
			note(row, error.message, true);
		}).then(function () {
			row.classList.remove('is-busy');
		});
	}

	// One after another, so the site and the AI are never flooded.
	function each(list, job, label) {
		var i = 0;
		suggestAll.disabled = true;
		saveAll.disabled = true;
		var step = function () {
			if (i >= list.length) {
				suggestAll.disabled = !R.hasAi;
				saveAll.disabled = false;
				status.textContent = label + ': done.';
				return;
			}
			status.textContent = label + ' ' + (i + 1) + ' of ' + list.length + '…';
			job(list[i]).then(function () {
				i += 1;
				step();
			});
		};
		step();
	}

	rows.forEach(function (row) {
		['title', 'alt', 'file'].forEach(function (name) {
			var input = field(row, name);
			input.setAttribute('data-saved', input.value);
			input.addEventListener('input', function () { mark(row); });
			// Enter saves the row, like a quick edit.
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					save(row);
				}
			});
		});

		// Change a title and the rest follows: the file is renamed after it,
		// the description is rewritten to match, and the row is saved. A file
		// name or description typed by hand since the last save is left alone.
		var title = field(row, 'title');
		var file = field(row, 'file');
		var alt = field(row, 'alt');
		[file, alt].forEach(function (input) {
			input.addEventListener('input', function () { input.setAttribute('data-touched', '1'); });
		});
		title.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && auto && auto.checked) {
				e.stopImmediatePropagation();
				e.preventDefault();
				title.blur();
			}
		}, true);
		title.addEventListener('change', function () {
			var value = title.value.trim();
			if (!auto || !auto.checked || !value || value === title.getAttribute('data-saved') || row.classList.contains('is-busy')) {
				return;
			}
			var old = title.getAttribute('data-saved');
			if (!file.getAttribute('data-touched')) {
				file.value = tidy(value).slice(0, 90).replace(/-+$/, '');
			}
			mark(row);

			var describe = Promise.resolve();
			if (!alt.getAttribute('data-touched')) {
				if (R.hasAi) {
					row.classList.add('is-busy');
					note(row, 'Writing a description to match…');
					describe = post('wbt_rename_suggest', {
						id: row.getAttribute('data-id'),
						context: context ? context.value.trim() : '',
						title: value
					}).then(function (data) {
						if (!alt.getAttribute('data-touched') && data.alt) { alt.value = data.alt; }
					}).catch(function () {
						// No description from the AI: the title is better than nothing.
						if (!alt.value || alt.value === old) { alt.value = value; }
					});
				} else if (!alt.value || alt.value === old) {
					alt.value = value;
				}
			}
			describe.then(function () {
				row.classList.remove('is-busy');
				mark(row);
				return save(row);
			}).then(function () {
				if (row.classList.contains('is-saved')) {
					note(row, 'Saved to match the new title.');
				}
			});
		});
		file.addEventListener('blur', function () {
			file.value = tidy(file.value);
			mark(row);
		});

		row.querySelector('.wbt-rn-save').addEventListener('click', function () { save(row); });
		var button = row.querySelector('.wbt-rn-suggest');
		if (R.hasAi) {
			button.addEventListener('click', function () { suggest(row); });
		} else {
			button.hidden = true;
		}
	});

	if (!R.hasAi) {
		suggestAll.disabled = true;
		suggestAll.title = 'Needs an OpenAI key (Galleries > Settings, or the Social Share plugin).';
	}

	suggestAll.addEventListener('click', function () {
		each(rows, suggest, 'Suggesting');
	});

	saveAll.addEventListener('click', function () {
		var list = rows.filter(changed);
		if (!list.length) {
			status.textContent = 'Nothing to save.';
			return;
		}
		each(list, save, 'Saving');
	});

	window.addEventListener('beforeunload', function (e) {
		if (rows.some(changed)) {
			e.preventDefault();
			e.returnValue = '';
		}
	});
})();
