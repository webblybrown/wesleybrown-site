/* Quick Post: photographs appear the moment they are picked, upload one at a
   time with a progress bar, are then named by the AI, and can be corrected
   before the draft post is written. */
(function () {
	'use strict';

	var Q = window.wbtQuick || {};
	var $ = function (id) { return document.getElementById(id); };

	var place = $('qp-place');
	var files = $('qp-files');
	var list = document.querySelector('.wbt-qp-photos');
	var progress = document.querySelector('.wbt-qp-progress');
	var help = document.querySelector('.wbt-qp-photos-help');
	var drop = document.querySelector('.wbt-qp-drop');
	var result = document.querySelector('.wbt-qp-result');

	if (!place || !files || !list) {
		return;
	}

	var queue = [];
	var busy = false;
	var uploadingNow = null;
	var count = 0;
	var done = 0;
	var total = 0;
	var cover = 0;

	function val(id) {
		var node = $(id);
		return node ? node.value.trim() : '';
	}

	// Asking "are you sure?" on the page itself. A browser's own pop-up can be
	// silenced ("stop this page showing dialogs"), after which every question
	// is answered "no" without being shown, and buttons seem to do nothing.
	function confirmBox(message, yes) {
		return new Promise(function (resolve) {
			var shade = el('div', 'wbt-qp-ask');
			var box = el('div', 'wbt-qp-ask-box');
			box.setAttribute('role', 'alertdialog');
			box.setAttribute('aria-modal', 'true');
			box.setAttribute('aria-label', message);
			var no = el('button', 'button button-hero', 'Cancel');
			var ok = el('button', 'button button-primary button-hero', yes || 'Yes');
			no.type = 'button';
			ok.type = 'button';
			var row = el('p', 'wbt-qp-ask-buttons');
			row.appendChild(no);
			row.appendChild(ok);
			box.appendChild(el('p', 'wbt-qp-ask-text', message));
			box.appendChild(row);
			shade.appendChild(box);
			var before = document.activeElement;
			var done = function (answer) {
				document.removeEventListener('keydown', keys);
				shade.remove();
				if (before && before.focus) { before.focus(); }
				resolve(answer);
			};
			var keys = function (e) {
				if (e.key === 'Escape') { done(false); }
			};
			no.addEventListener('click', function () { done(false); });
			ok.addEventListener('click', function () { done(true); });
			shade.addEventListener('click', function (e) { if (e.target === shade) { done(false); } });
			document.addEventListener('keydown', keys);
			(document.querySelector('.wbt-qp') || document.body).appendChild(shade);
			ok.focus();
		});
	}

	function sure(needed, message, yes) {
		return needed ? confirmBox(message, yes) : Promise.resolve(true);
	}

	// Sends a request and reads the reply. If the site sends back anything
	// other than the expected answer, the message says what it was, so a
	// problem can be diagnosed rather than guessed at.
	function post(action, data, onProgress) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', Q.nonce);
		Object.keys(data).forEach(function (key) {
			if (Array.isArray(data[key])) {
				data[key].forEach(function (item) { body.append(key + '[]', item); });
			} else {
				body.append(key, data[key]);
			}
		});

		return new Promise(function (resolve, reject) {
			var xhr = new XMLHttpRequest();
			xhr.open('POST', Q.ajaxUrl);
			xhr.withCredentials = true;
			if (onProgress && xhr.upload) {
				xhr.upload.addEventListener('progress', function (e) {
					if (e.lengthComputable) {
						onProgress(e.loaded / e.total);
					}
				});
			}
			xhr.onerror = function () {
				reject(new Error('The connection to the site dropped. Check your internet and try again.'));
			};
			xhr.ontimeout = function () {
				reject(new Error('The site took too long to answer.'));
			};
			xhr.onload = function () {
				var text = xhr.responseText || '';
				var json = null;
				try {
					json = JSON.parse(text);
				} catch (e) { /* not the expected answer */ }

				if (json && json.success) {
					resolve(json.data || {});
				} else if (json && json.data && json.data.message) {
					reject(new Error(json.data.message));
				} else if (text === '-1' || xhr.status === 403) {
					reject(new Error('The page has been open too long and has expired. Reload it and try again.'));
				} else if (xhr.status === 413) {
					reject(new Error('The server refused the file as too large (error 413).'));
				} else {
					var snippet = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 220);
					reject(new Error('The site sent back an unexpected reply (code ' + xhr.status + ')' + (snippet ? ': ' + snippet : '.')));
				}
			};
			xhr.send(body);
		});
	}

	function el(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) { node.className = cls; }
		if (text) { node.textContent = text; }
		return node;
	}

	function setCover(id) {
		cover = id;
		Array.prototype.forEach.call(list.children, function (li) {
			li.classList.toggle('is-cover', !!id && parseInt(li.getAttribute('data-id'), 10) === id);
		});
		if (id) {
			external = null; // one of the post's own photographs replaces an outside pick
		}
		showFeatured();
	}

	// The featured image is one of the post's photographs unless a different
	// image has been picked from the Media Library.
	var external = null;

	function showFeatured() {
		var img = $('qp-featured-img');
		var text = $('qp-featured-text');
		if (!img || !text) {
			return;
		}
		var src = '';
		if (external) {
			src = external.thumb;
			text.textContent = (external.title || 'An image') + ', from the Media Library. It is not one of the photographs in this post.';
			Array.prototype.forEach.call(list.children, function (li) { li.classList.remove('is-cover'); });
		} else {
			var li = cover ? list.querySelector('li[data-id="' + cover + '"]') : null;
			var field = li ? li.querySelector('input') : null;
			src = li ? li.querySelector('img').src : '';
			text.textContent = li ? ((field && field.value) || 'One of this post\u2019s photographs') + '.' : 'None yet. Add photographs on step 2, or choose an image from the Media Library.';
		}
		img.hidden = !src;
		if (src) { img.src = src; }
	}

	function showProgress() {
		if (total && done < total) {
			progress.textContent = 'Adding photograph ' + (done + 1) + ' of ' + total + '…';
		} else if (total) {
			var ok = list.querySelectorAll('li[data-id]').length;
			progress.textContent = ok + ' of ' + total + (total === 1 ? ' photograph added.' : ' photographs added.');
		}
		help.hidden = !list.querySelector('li[data-id]');
		if (renameAll) { renameAll.hidden = list.querySelectorAll('li[data-id]').length < 2; }
	}

	function state(ui, name, text) {
		ui.li.classList.remove('is-waiting', 'is-working', 'is-failed');
		if (name) {
			ui.li.classList.add('is-' + name);
		}
		ui.note.textContent = text || '';
		trayPaint(ui);
	}

	// A row appears at once with the photograph shown from the device itself,
	// before anything has been uploaded.
	function row(file) {
		var li = el('li', 'is-waiting');
		li.setAttribute('data-visit', String(activeVisit)); // new photographs join the visit being added to
		var thumb = el('button', 'wbt-qp-thumb');
		var img = el('img');
		var bar = el('span', 'wbt-qp-bar');
		var fill = el('i');
		var body = el('div', 'wbt-qp-body');
		var name = el('p', 'wbt-qp-file', file.name);
		var title = el('input');
		var alt = el('textarea');
		var note = el('p', 'wbt-qp-note', 'Waiting its turn…');
		var actions = el('p', 'wbt-qp-row-actions');

		thumb.type = 'button';
		thumb.title = 'Use as the featured image';
		img.alt = '';
		try {
			if (window.File && file instanceof File) {
				img.src = URL.createObjectURL(file);
			}
		} catch (e) { /* no preview on this device; the uploaded copy is shown instead */ }
		img.addEventListener('error', function () { img.style.visibility = 'hidden'; });
		img.addEventListener('load', function () { img.style.visibility = ''; });
		bar.appendChild(fill);
		thumb.appendChild(img);
		thumb.appendChild(bar);
		thumb.appendChild(el('span', 'wbt-qp-cover', 'Featured image'));

		title.type = 'text';
		title.placeholder = 'Title (filled in for you)';
		title.setAttribute('aria-label', 'Title');
		title.disabled = true;
		alt.rows = 2;
		alt.placeholder = 'Description (filled in for you)';
		alt.setAttribute('aria-label', 'Description for search engines and screen readers');
		alt.disabled = true;

		body.appendChild(name);
		body.appendChild(title);
		body.appendChild(alt);
		body.appendChild(note);
		body.appendChild(actions);
		li.appendChild(thumb);
		li.appendChild(body);
		list.appendChild(li);

		return { li: li, thumb: thumb, img: img, fill: fill, name: name, title: title, alt: alt, note: note, actions: actions, file: file, id: 0 };
	}

	function uploaded(ui, data) {
		ui.id = data.id;
		ui.li.setAttribute('data-id', data.id);
		ui.name.textContent = data.file;
		ui.title.value = data.title;
		ui.alt.value = data.alt;
		ui.title.disabled = false;
		ui.alt.disabled = false;
		ui.fill.style.width = '100%';

		var save = function () {
			ui.note.textContent = 'Saving…';
			post('wbt_qp_update', { id: ui.id, title: ui.title.value, alt: ui.alt.value })
				.then(function () { ui.note.textContent = 'Saved. To make the file name match, press "Rename file from title".'; })
				.catch(function (error) { ui.note.textContent = error.message; });
		};
		ui.title.addEventListener('change', save);
		ui.alt.addEventListener('change', save);
		ui.thumb.addEventListener('click', function () { setCover(ui.id); });

		var remove = el('button', 'button-link wbt-qp-remove', 'Remove');
		remove.type = 'button';
		ui.removeBtn = remove;
		if (ui.library) {
			remove.textContent = 'Take off the list';
			remove.title = 'It stays in the Media Library.';
		}
		remove.addEventListener('click', function () {
			remove.disabled = true;
			(ui.library ? Promise.resolve() : post('wbt_qp_remove', { id: ui.id }))
				.then(function () {
					ui.li.remove();
					if (cover === ui.id) {
						var first = list.querySelector('li[data-id]');
						setCover(first ? parseInt(first.getAttribute('data-id'), 10) : 0);
					}
					showProgress();
				})
				.catch(function (error) {
					remove.disabled = false;
					ui.note.textContent = error.message;
				});
		});
		// After a title is changed, the file can be renamed to match it.
		var rename = el('button', 'button button-small wbt-qp-rename-btn', 'Rename file from title');
		rename.type = 'button';
		rename.title = 'Gives the file a name made from the title as it is now.';
		rename.addEventListener('click', function () { renameFromTitle(ui, rename); });
		ui.rename = rename;

		var lead = el('button', 'button button-small wbt-qp-lead-btn', 'Make featured image');
		lead.type = 'button';
		lead.addEventListener('click', function () { setCover(ui.id); });

		ui.actions.innerHTML = '';
		ui.actions.appendChild(lead);
		ui.actions.appendChild(document.createTextNode(' '));
		if (ui.library && Q.hasAi) {
			// A photograph from the library keeps its name unless asked.
			var name = el('button', 'button button-small', 'Name it for me');
			name.type = 'button';
			name.title = 'The AI looks at it, writes its title and description, and renames the file.';
			name.addEventListener('click', function () {
				name.disabled = true;
				details().then(function () { return describe(ui); }).then(function () { name.disabled = false; });
			});
			ui.actions.appendChild(name);
			ui.actions.appendChild(document.createTextNode(' '));
		}
		ui.actions.appendChild(rename);
		ui.actions.appendChild(document.createTextNode(' '));
		ui.actions.appendChild(remove);
		ui.li.wbtUi = ui;

		if (!cover && !external) {
			setCover(ui.id);
		}
		visitCounts();
	}

	// A failed photograph stays on screen with the reason and a way to retry.
	function failed(ui, message) {
		state(ui, 'failed', 'Not uploaded: ' + message);
		ui.fill.style.width = '0';
		var again = el('button', 'button button-small', 'Try again');
		again.type = 'button';
		again.addEventListener('click', function () {
			ui.actions.innerHTML = '';
			state(ui, 'waiting', 'Waiting its turn…');
			done -= 1;
			queue.push(ui);
			showProgress();
			next();
		});
		var dismiss = el('button', 'button-link wbt-qp-remove', 'Take off the list');
		dismiss.type = 'button';
		dismiss.addEventListener('click', function () { ui.li.remove(); });
		ui.dismissBtn = dismiss;
		ui.actions.innerHTML = '';
		ui.actions.appendChild(again);
		ui.actions.appendChild(document.createTextNode(' '));
		ui.actions.appendChild(dismiss);
	}

	// The place, location and date are worked out from what was written, once.
	// This never blocks uploading: without a place, photographs still upload.
	var reading = null;

	function details() {
		if (val('qp-place') || !val('qp-notes') || !Q.hasAi) {
			return Promise.resolve();
		}
		if (!reading) {
			reading = post('wbt_qp_read', { notes: val('qp-notes') }).then(function (data) {
				reading = null;
				if (!val('qp-place')) { $('qp-place').value = data.place || ''; }
				if (!val('qp-location')) { $('qp-location').value = data.location || ''; }
				if (!val('qp-visited')) { $('qp-visited').value = data.visited || ''; }
			}, function () {
				reading = null;
			});
		}
		return reading;
	}

	function describe(ui) {
		var before = { title: ui.title.value, alt: ui.alt.value };
		state(ui, 'working', 'Uploaded. Now looking at it and naming it…');
		return post('wbt_qp_describe', { id: ui.id, place: val('qp-place'), location: val('qp-location') })
			.then(function (named) {
				// Anything typed in the meantime is kept.
				if (ui.title.value === before.title) { ui.title.value = named.title; }
				if (ui.alt.value === before.alt) { ui.alt.value = named.alt; }
				ui.name.textContent = named.file;
				if (named.thumb) { ui.img.src = named.thumb; }
				state(ui, '', named.note ? 'Described, but the file kept its simple name: ' + named.note : 'Uploaded and named.');
			})
			.catch(function (error) {
				state(ui, '', 'Uploaded with a simple name. It could not be described for you (' + error.message + '). Type the title and description yourself.');
			});
	}

	function next() {
		if (busy || !queue.length) {
			return;
		}
		busy = true;
		var ui = queue.shift();
		uploadingNow = ui;
		count += 1;
		showProgress();
		cancelAllShow();

		details().then(function () {
			state(ui, 'working', 'Uploading…');
			return post('wbt_qp_upload', { photo: ui.file, place: val('qp-place'), location: val('qp-location'), number: count, folder: ui.folder || '' }, function (part) {
				ui.part = part;
				ui.fill.style.width = Math.round(part * 100) + '%';
				ui.note.textContent = part < 1 ? 'Uploading… ' + Math.round(part * 100) + '%' : 'Uploaded. The site is making its copies…';
				trayPaint(ui);
			});
		}).then(function (data) {
			if (ui.cancelled) {
				// Removed while it was uploading: delete the copy that just arrived.
				ui.li.remove();
				if (!ui.gone) {
					total -= 1;
					done -= 1;
				}
				return post('wbt_qp_remove', { id: data.id }).catch(function () { /* it stays in the Media Library */ });
			}
			uploaded(ui, data);
			return Q.hasAi ? describe(ui) : state(ui, '', 'Uploaded.');
		}, function (error) {
			failed(ui, error.message);
		}).then(function () {
			busy = false;
			uploadingNow = null;
			if (!ui.gone) {
				done += 1;
				showProgress();
			}
			next();
		});
	}

	// A file renamed from its title as it stands now (the title is saved first).
	function renameFromTitle(ui, button) {
		if (!ui.title.value.trim()) {
			ui.note.textContent = 'Give it a title first.';
			return Promise.resolve();
		}
		if (button) { button.disabled = true; }
		ui.note.textContent = 'Renaming the file…';
		return post('wbt_qp_update', { id: ui.id, title: ui.title.value, alt: ui.alt.value }).then(function () {
			return post('wbt_qp_rename', { id: ui.id, location: val('qp-location') });
		}).then(function (named) {
			ui.name.textContent = named.file;
			if (named.thumb) { ui.img.src = named.thumb; }
			ui.note.textContent = named.same ? 'The file name already matches the title.' : 'File renamed to match the title.';
		}).catch(function (error) {
			ui.note.textContent = error.message;
		}).then(function () {
			if (button) { button.disabled = false; }
		});
	}

	// Every photograph on the list, one after another.
	var renameAll = el('button', 'button', 'Rename every file from its title');
	renameAll.type = 'button';
	renameAll.hidden = true;
	help.parentNode.insertBefore(renameAll, help);
	renameAll.addEventListener('click', function () {
		var cards = Array.prototype.filter.call(list.querySelectorAll('li[data-id]'), function (li) { return li.wbtUi; });
		renameAll.disabled = true;
		var step = function (i) {
			if (i >= cards.length) {
				renameAll.disabled = false;
				renameAll.textContent = 'Rename every file from its title';
				return;
			}
			renameAll.textContent = 'Renaming ' + (i + 1) + ' of ' + cards.length + '…';
			renameFromTitle(cards[i].wbtUi, cards[i].wbtUi.rename).then(function () { step(i + 1); });
		};
		step(0);
	});

	/* ---------- The upload list: every photograph's progress, one line each ---------- */

	var tray = el('div', 'wbt-qp-tray');
	var trayHead = el('div', 'wbt-qp-tray-head');
	var trayTitle = el('strong', '', 'Uploading');
	var trayTotal = el('span', 'wbt-qp-tray-total');
	var trayTotalFill = el('i');
	var trayTidy = el('button', 'button', 'Hide the finished ones');
	var trayList = el('ol', 'wbt-qp-tray-list');
	var trayTimer = null;
	trayTidy.type = 'button';
	trayTotal.appendChild(trayTotalFill);
	trayHead.appendChild(trayTitle);
	trayHead.appendChild(trayTotal);
	trayHead.appendChild(trayTidy);
	tray.appendChild(trayHead);
	tray.appendChild(trayList);
	tray.hidden = true;
	tray.setAttribute('aria-label', 'Uploads');
	(function () {
		var before = $('qp-visits') || progress;
		before.parentNode.insertBefore(tray, before);
	})();

	function trayPhase(ui) {
		if (ui.cancelled) { return 'stopping'; }
		if (ui.li.classList.contains('is-failed')) { return 'failed'; }
		if (ui.li.classList.contains('is-waiting')) { return 'waiting'; }
		if (ui.li.getAttribute('data-id')) { return ui.li.classList.contains('is-working') ? 'naming' : 'done'; }
		return 'uploading';
	}

	function trayAdd(ui) {
		var li = el('li', 'wbt-qp-tray-row');
		var pic = el('img');
		pic.alt = '';
		pic.src = ui.img.src || '';
		pic.addEventListener('error', function () { pic.style.visibility = 'hidden'; });
		var words = el('div', 'wbt-qp-tray-words');
		var name = el('span', 'wbt-qp-tray-name', ui.file && ui.file.name ? ui.file.name : 'photograph');
		var status = el('span', 'wbt-qp-tray-status', 'Waiting');
		var bar = el('span', 'wbt-qp-tray-bar');
		var fill = el('i');
		var pct = el('span', 'wbt-qp-tray-pct', '');
		var x = el('button', 'wbt-qp-tray-x', '×');
		x.type = 'button';
		x.addEventListener('click', function () { trayRemove(ui); });
		bar.appendChild(fill);
		words.appendChild(name);
		words.appendChild(status);
		words.appendChild(bar);
		li.appendChild(pic);
		li.appendChild(words);
		li.appendChild(pct);
		li.appendChild(x);
		trayList.appendChild(li);
		ui.tray = { li: li, name: name, status: status, fill: fill, pct: pct, x: x };
		ui.li.wbtTray = li;
		ui.li.wbtUi2 = ui;
		tray.hidden = false;
		clearTimeout(trayTimer);
		trayPaint(ui);
	}

	// The × does whatever "remove" means at that moment.
	function trayRemove(ui) {
		var phase = trayPhase(ui);
		if (phase === 'waiting' || phase === 'uploading') {
			if (ui.dropBtn) { ui.dropBtn.click(); }
		} else if (phase === 'failed') {
			ui.li.remove();
		} else if (phase === 'done' || phase === 'naming') {
			if (ui.removeBtn) { ui.removeBtn.click(); }
		}
	}

	function trayPaint(ui) {
		if (!ui || !ui.tray) {
			return;
		}
		var t = ui.tray;
		var phase = trayPhase(ui);
		var part = phase === 'uploading' ? (ui.part || 0) : (phase === 'waiting' || phase === 'failed' ? 0 : 1);
		t.li.className = 'wbt-qp-tray-row is-' + phase;
		t.fill.style.width = Math.round(part * 100) + '%';
		t.pct.textContent = phase === 'uploading' ? Math.round(part * 100) + '%' : phase === 'done' ? 'Done' : '';
		t.status.textContent = {
			waiting: 'Waiting its turn',
			uploading: part < 1 ? 'Uploading' : 'Uploaded, the site is making its copies',
			naming: 'Uploaded. Being named and described',
			done: 'Uploaded' + (ui.name && ui.name.textContent && ui.name.textContent !== t.name.textContent ? ' as ' + ui.name.textContent : ''),
			failed: ui.note.textContent || 'Not uploaded',
			stopping: 'Stopping: it will be removed when the upload ends'
		}[phase];
		t.x.disabled = phase === 'stopping';
		t.x.setAttribute('aria-label', (phase === 'waiting' ? 'Do not upload ' : phase === 'done' || phase === 'naming' ? 'Remove from the post and delete ' : 'Remove ') + t.name.textContent);
		t.x.title = phase === 'waiting' ? 'Do not upload this one' : phase === 'uploading' ? 'Stop this upload' : phase === 'failed' ? 'Take off the list' : 'Remove it from the post and delete the upload';
		trayTotals();
	}

	function trayTotals() {
		var rows = Array.prototype.slice.call(list.children).filter(function (li) { return li.wbtTray && li.wbtUi2; }).map(function (li) { return li.wbtUi2; });
		var bytes = 0;
		var sent = 0;
		var counts = { waiting: 0, uploading: 0, naming: 0, done: 0, failed: 0, stopping: 0 };
		rows.forEach(function (ui) {
			var phase = trayPhase(ui);
			var size = ui.file && ui.file.size ? ui.file.size : 1;
			counts[phase] += 1;
			if (phase === 'failed' || phase === 'stopping') {
				return;
			}
			bytes += size;
			sent += size * (phase === 'uploading' ? (ui.part || 0) : phase === 'waiting' ? 0 : 1);
		});
		var active = counts.waiting + counts.uploading + counts.naming + counts.stopping;
		var up = counts.done + counts.naming;
		var all = up + counts.waiting + counts.uploading;
		trayTotalFill.style.width = bytes ? Math.round(100 * sent / bytes) + '%' : '0';
		trayTitle.textContent = active
			? 'Uploading: ' + up + ' of ' + all + ' done' + (counts.failed ? ', ' + counts.failed + ' failed' : '')
			: (counts.done ? counts.done + ' uploaded' + (counts.failed ? ', ' + counts.failed + ' failed' : '') : counts.failed + ' could not be uploaded');
		tray.classList.toggle('is-idle', !active);
		trayTidy.hidden = !counts.done;
		tray.hidden = !trayList.children.length;
		// Once everything is up, the finished lines clear themselves; failures stay.
		clearTimeout(trayTimer);
		if (!active && counts.done) {
			trayTimer = setTimeout(trayTidyUp, 8000);
		}
	}

	function trayTidyUp() {
		Array.prototype.forEach.call(list.children, function (li) {
			if (li.wbtTray && li.wbtUi2 && trayPhase(li.wbtUi2) === 'done') {
				li.wbtTray.remove();
				li.wbtTray = null;
				li.wbtUi2.tray = null;
			}
		});
		tray.hidden = !trayList.children.length;
		if (!tray.hidden) { trayTotals(); }
	}
	trayTidy.addEventListener('click', trayTidyUp);

	// A photograph taken off the list by any route loses its line here too.
	if (window.MutationObserver) {
		new MutationObserver(function (changes) {
			changes.forEach(function (change) {
				Array.prototype.forEach.call(change.removedNodes, function (node) {
					if (node.wbtTray && !list.contains(node)) {
						node.wbtTray.remove();
						node.wbtTray = null;
					}
				});
			});
			tray.hidden = !trayList.children.length;
			if (!tray.hidden) { trayTotals(); }
		}).observe(list, { childList: true });
	}

	// A photograph can be taken off the list before it uploads. One that is
	// part-way up finishes, then is deleted again straight away.
	function waitingButton(ui) {
		var drop = el('button', 'button-link wbt-qp-remove', 'Remove, do not upload');
		drop.type = 'button';
		drop.addEventListener('click', function () {
			var at = queue.indexOf(ui);
			if (at !== -1) {
				queue.splice(at, 1);
				ui.li.remove();
				total -= 1;
				showProgress();
				cancelAllShow();
				return;
			}
			// Already on its way up.
			ui.cancelled = true;
			drop.disabled = true;
			ui.note.textContent = 'Stopping… it will be removed as soon as the upload ends.';
			trayPaint(ui);
		});
		ui.dropBtn = drop;
		ui.actions.innerHTML = '';
		ui.actions.appendChild(drop);
		cancelAllShow();
	}

	var cancelAll = el('button', 'button', 'Remove all that are still waiting');
	cancelAll.type = 'button';
	cancelAll.hidden = true;
	progress.parentNode.insertBefore(cancelAll, progress.nextSibling);
	cancelAll.addEventListener('click', function () {
		queue.forEach(function (ui) { ui.li.remove(); });
		total -= queue.length;
		queue = [];
		showProgress();
		cancelAllShow();
	});

	function cancelAllShow() {
		cancelAll.hidden = queue.length < 2;
		cancelAll.textContent = 'Remove the ' + queue.length + ' still waiting';
	}

	function add(fileList) {
		var picked = Array.prototype.slice.call(fileList || []);
		if (!picked.length) {
			progress.textContent = 'No photographs were picked. Try choosing them again.';
			return;
		}

		picked.forEach(function (file) {
			var ui = row(file);
			trayAdd(ui);
			// The folder it came from, when the browser says: it helps name it.
			var path = file.wbtFolder || (file.webkitRelativePath || '').replace(/\/[^/]*$/, '');
			ui.folder = path || '';
			total += 1;
			var known = /^image\/(jpeg|png|webp)$/.test(file.type) || (!file.type && /\.(jpe?g|png|webp)$/i.test(file.name));
			if (!known) {
				state(ui, 'failed', 'Not uploaded: this is a ' + (file.type || 'file of an unknown type') + '. Only JPEG, PNG and WebP can be added. Export it as a JPEG and add it again.');
				done += 1;
				return;
			}
			if (Q.maxSize && file.size > Q.maxSize) {
				state(ui, 'failed', 'Not uploaded: at ' + (file.size / 1048576).toFixed(1) + ' MB it is larger than this site allows (' + (Q.maxSize / 1048576).toFixed(0) + ' MB). Export a smaller copy and add it again.');
				done += 1;
				return;
			}
			queue.push(ui);
			waitingButton(ui);
		});
		showProgress();
		next();
	}

	// Photographs already in the Media Library.
	var frame = null;
	var libraryBtn = $('qp-library');
	if (libraryBtn) {
		libraryBtn.addEventListener('click', function () {
			if (!window.wp || !wp.media) {
				progress.textContent = 'The Media Library could not be opened on this page. Reload it and try again.';
				return;
			}
			if (!frame) {
				frame = wp.media({
					title: 'Choose photographs',
					button: { text: 'Add to the post' },
					library: { type: 'image' },
					multiple: 'add'
				});
				frame.on('select', function () {
					frame.state().get('selection').toJSON().forEach(function (item) {
						if (list.querySelector('li[data-id="' + item.id + '"]')) {
							return; // already on the list
						}
						var ui = row({ name: item.filename || item.title || 'photograph' });
						var thumb = item.sizes && (item.sizes.medium || item.sizes.thumbnail || item.sizes.full);
						ui.library = true;
						ui.li.classList.add('is-library');
						ui.img.src = thumb ? thumb.url : item.url;
						total += 1;
						done += 1;
						uploaded(ui, { id: item.id, file: item.filename || '', title: item.title || '', alt: item.alt || '' });
						state(ui, '', 'From the Media Library.');
					});
					frame.state().get('selection').reset();
					showProgress();
				});
			}
			frame.open();
		});
	}

	var featuredFrame = null;
	if ($('qp-featured-pick')) {
		$('qp-featured-pick').addEventListener('click', function () {
			if (!window.wp || !wp.media) {
				$('qp-featured-text').textContent = 'The Media Library could not be opened on this page. Reload it and try again.';
				return;
			}
			if (!featuredFrame) {
				featuredFrame = wp.media({
					title: 'Choose the featured image',
					button: { text: 'Use as the featured image' },
					library: { type: 'image' },
					multiple: false
				});
				featuredFrame.on('select', function () {
					var item = featuredFrame.state().get('selection').first().toJSON();
					if (list.querySelector('li[data-id="' + item.id + '"]')) {
						setCover(item.id); // it is one of the post's photographs
						return;
					}
					var size = item.sizes && (item.sizes.medium || item.sizes.thumbnail || item.sizes.full);
					external = { id: item.id, title: item.title || item.filename || '', thumb: size ? size.url : item.url };
					showFeatured();
				});
			}
			featuredFrame.open();
		});
	}

	files.addEventListener('change', function () {
		add(files.files);
		files.value = '';
	});

	['dragenter', 'dragover'].forEach(function (name) {
		drop.addEventListener(name, function (e) {
			e.preventDefault();
			drop.classList.add('is-over');
		});
	});
	['dragleave', 'drop'].forEach(function (name) {
		drop.addEventListener(name, function (e) {
			e.preventDefault();
			drop.classList.remove('is-over');
		});
	});
	// A dropped folder is opened up, and each photograph remembers its folder.
	function readEntry(entry, path, out) {
		return new Promise(function (resolve) {
			if (entry.isFile) {
				entry.file(function (file) {
					if (/^image\/(jpeg|png|webp)$/.test(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name)) {
						file.wbtFolder = path;
						out.push(file);
					}
					resolve();
				}, function () { resolve(); });
			} else if (entry.isDirectory) {
				var reader = entry.createReader();
				var all = [];
				var more = function () {
					reader.readEntries(function (batch) {
						if (batch.length) {
							all = all.concat(Array.prototype.slice.call(batch));
							more();
							return;
						}
						Promise.all(all.map(function (child) {
							return readEntry(child, (path ? path + '/' : '') + entry.name, out);
						})).then(resolve);
					}, function () { resolve(); });
				};
				more();
			} else {
				resolve();
			}
		});
	}

	drop.addEventListener('drop', function (e) {
		var data = e.dataTransfer;
		if (!data) {
			return;
		}
		var entries = [];
		Array.prototype.forEach.call(data.items || [], function (item) {
			var entry = item.webkitGetAsEntry ? item.webkitGetAsEntry() : null;
			if (entry) { entries.push(entry); }
		});
		if (!entries.some(function (entry) { return entry.isDirectory; })) {
			add(data.files);
			return;
		}
		var found = [];
		Promise.all(entries.map(function (entry) { return readEntry(entry, '', found); })).then(function () {
			found.sort(function (a, b) { return a.name < b.name ? -1 : a.name > b.name ? 1 : 0; });
			add(found);
		});
	});

	// "Choose a whole folder", on devices that can.
	var folderInput = $('qp-folder');
	if (folderInput && 'webkitdirectory' in folderInput) {
		$('qp-folder-row').hidden = false;
		$('qp-folder-btn').addEventListener('click', function () { folderInput.click(); });
		folderInput.addEventListener('change', function () {
			var images = Array.prototype.filter.call(folderInput.files, function (file) {
				return /^image\/(jpeg|png|webp)$/.test(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name);
			});
			if (images.length) {
				add(images);
			} else {
				progress.textContent = 'There are no JPEG, PNG or WebP photographs in that folder.';
			}
			folderInput.value = '';
		});
	}

	/* ---------- Step 3: write the post as separate pieces ---------- */

	var build = $('qp-build');
	var blocksBox = $('qp-blocks');
	var pinned = $('qp-pinned');
	var lists = $('qp-lists');
	var composeBtn = $('qp-compose');
	var composeStatus = $('qp-compose-status');
	var moreBtn = $('qp-more');
	var moreStatus = $('qp-more-status');
	var saveBtn = $('qp-save');
	var saveStatus = $('qp-save-status');

	var meta = { focus: '', tags: [], added: [], missing: [], postId: 0 };

	function photoIds() {
		return Array.prototype.map.call(list.querySelectorAll('li[data-id]'), function (li) {
			return li.getAttribute('data-id');
		});
	}

	function uploading() {
		return busy || queue.length > 0;
	}

	function grow(area) {
		area.style.height = 'auto';
		area.style.height = (area.scrollHeight + 2) + 'px';
	}

	var LABELS = { p: 'Paragraph', h: 'Heading', feature: 'Large photograph', visit: 'Photographs from one visit' };

	// One movable piece of the post.
	function block(type, text, visit) {
		var li = el('li', 'wbt-qp-block is-' + type);
		li.setAttribute('data-type', type);
		if (type === 'visit') {
			li.setAttribute('data-visit-block', String(visit || 0));
		}
		li.draggable = true;

		var move = el('div', 'wbt-qp-move');
		var up = el('button', '', '▲');
		var down = el('button', '', '▼');
		up.type = 'button';
		down.type = 'button';
		up.setAttribute('aria-label', 'Move up');
		down.setAttribute('aria-label', 'Move down');
		up.addEventListener('click', function () {
			if (li.previousElementSibling) {
				blocksBox.insertBefore(li, li.previousElementSibling);
				up.focus();
			}
		});
		down.addEventListener('click', function () {
			if (li.nextElementSibling) {
				blocksBox.insertBefore(li.nextElementSibling, li);
				down.focus();
			}
		});
		move.appendChild(up);
		move.appendChild(down);

		var main = el('div', 'wbt-qp-block-main');
		main.appendChild(el('span', 'wbt-qp-block-type', LABELS[type]));
		if (type === 'p') {
			var area = el('textarea');
			area.rows = 2;
			area.value = text || '';
			area.setAttribute('aria-label', 'Paragraph');
			area.addEventListener('input', function () { grow(area); });
			// Typing must not start a drag of the whole piece.
			area.addEventListener('mousedown', function () { li.draggable = false; });
			area.addEventListener('blur', function () { li.draggable = true; });
			main.appendChild(area);
			setTimeout(function () { grow(area); }, 0);
		} else if (type === 'h') {
			var input = el('input');
			input.type = 'text';
			input.value = text || '';
			input.setAttribute('aria-label', 'Heading');
			input.addEventListener('mousedown', function () { li.draggable = false; });
			input.addEventListener('blur', function () { li.draggable = true; });
			main.appendChild(input);
		} else if (type === 'visit') {
			main.appendChild(el('p', 'wbt-qp-block-info', ''));
			setTimeout(visitBlocks, 0);
		} else {
			main.appendChild(el('p', 'wbt-qp-block-info', 'One of this post’s landscape photographs, shown large in a 16:9 frame. A different one is picked at random each time the post is opened.'));
		}

		var remove = el('button', 'wbt-qp-block-remove', '×');
		remove.type = 'button';
		remove.setAttribute('aria-label', 'Remove this piece');
		remove.addEventListener('click', function () { li.remove(); });

		li.appendChild(move);
		li.appendChild(main);
		li.appendChild(remove);
		return li;
	}

	function addBlocks(items, focusFirst) {
		var first = null;
		items.forEach(function (item) {
			var node = block(item.type, item.text, item.visit);
			blocksBox.appendChild(node);
			first = first || node;
		});
		if (first && focusFirst) {
			first.scrollIntoView({ behavior: 'smooth', block: 'center' });
			first.classList.add('is-new');
			setTimeout(function () { first.classList.remove('is-new'); }, 2500);
		}
	}

	function collect() {
		return Array.prototype.map.call(blocksBox.children, function (li) {
			var field = li.querySelector('textarea, input');
			var piece = { type: li.getAttribute('data-type'), text: field ? field.value.trim() : '' };
			if (piece.type === 'visit') {
				piece.visit = parseInt(li.getAttribute('data-visit-block'), 10) || 0;
			}
			return piece;
		});
	}

	// Dragging with a mouse. On a touch screen the arrows do the same job.
	var dragged = null;
	blocksBox.addEventListener('dragstart', function (e) {
		dragged = e.target.closest ? e.target.closest('.wbt-qp-block') : null;
		if (dragged) {
			dragged.classList.add('is-dragging');
			e.dataTransfer.effectAllowed = 'move';
			try { e.dataTransfer.setData('text/plain', ''); } catch (err) { /* older browsers */ }
		}
	});
	blocksBox.addEventListener('dragover', function (e) {
		if (!dragged) {
			return;
		}
		e.preventDefault();
		var over = e.target.closest ? e.target.closest('.wbt-qp-block') : null;
		if (over && over !== dragged) {
			var box = over.getBoundingClientRect();
			blocksBox.insertBefore(dragged, e.clientY < box.top + box.height / 2 ? over : over.nextSibling);
		}
	});
	blocksBox.addEventListener('dragend', function () {
		if (dragged) {
			dragged.classList.remove('is-dragging');
			dragged = null;
		}
	});

	function showPinned() {
		var n = photoIds().length;
		if (n && multi()) {
			// Photographs in a visit that has its own gallery in the post are shown there.
			var placed = {};
			Array.prototype.forEach.call(blocksBox.querySelectorAll('[data-visit-block]'), function (li) {
				placed[li.getAttribute('data-visit-block')] = true;
			});
			var rest = Array.prototype.filter.call(list.querySelectorAll('li[data-id]'), function (li) { return !placed[String(visitOf(li))]; }).length;
			pinned.textContent = rest ? 'Gallery of the ' + rest + ' photograph' + (rest === 1 ? '' : 's') + ' not in a visit’s own gallery: always the last thing in the post.' : 'Every photograph is in its visit’s own gallery, so there is no extra gallery at the end.';
			return;
		}
		pinned.textContent = n ? 'Gallery of all ' + n + ' photographs: always the last thing in the post.' : 'No photographs added, so there is no gallery.';
	}

	function listOf(title, items, cls) {
		var box = el('div', cls);
		box.appendChild(el('h3', '', title));
		var ul = el('ul');
		items.forEach(function (item) { ul.appendChild(item); });
		box.appendChild(ul);
		return box;
	}

	function showLists() {
		lists.innerHTML = '';
		if (meta.added.length) {
			lists.appendChild(listOf('Check these before publishing: the AI added them from its own knowledge, and it can be wrong', meta.added.map(function (text) {
				return el('li', '', text);
			}), 'wbt-qp-added'));
		}
		if (meta.missing.length) {
			lists.appendChild(listOf('Worth adding if you know it', meta.missing.map(function (text) {
				return el('li', '', text);
			}), 'wbt-qp-missing'));
		}
	}

	function common() {
		return {
			place: val('qp-place'),
			location: val('qp-location'),
			visited: val('qp-visited'),
			notes: val('qp-notes'),
			background: $('qp-background') && $('qp-background').checked ? '1' : '',
			visits: visitsPayload(),
			ids: photoIds()
		};
	}

	function withPlace() {
		return details().then(function () {
			if (!val('qp-place')) {
				var box = document.querySelector('.wbt-qp-details');
				if (box) { box.open = true; }
				throw new Error('Fill in "Place or subject" under Details in step 1, then press this again.');
			}
		});
	}

	composeBtn.addEventListener('click', function () {
		if (uploading()) {
			composeStatus.textContent = 'Wait for the photographs to finish uploading.';
			return;
		}
		sure(blocksBox.children.length, 'Write it again from scratch? The pieces on step 4 will be replaced.', 'Write it again').then(function (ok) {
		if (!ok) {
			return;
		}
		composeBtn.disabled = true;
		composeStatus.textContent = Q.hasAi ? (multi() ? 'Writing a section for each visit… a long post like this can take two or three minutes.' : 'Writing… this can take up to a minute.') : 'Setting out your notes…';

		withPlace().then(function () {
			var data = common();
			data.features = $('qp-features') && $('qp-features').checked ? '1' : '';
			return post('wbt_qp_compose', data);
		}).then(function (data) {
			composeStatus.textContent = data.warning ? 'The AI could not write this one, so your notes are set out as written. Reason: ' + data.warning : '';
			if (!data.warning && $('qp-features') && $('qp-features').checked && data.landscape < 2 && photoIds().length) {
				composeStatus.textContent = 'No large photographs were placed in the text: they need at least two landscape photographs in the post.';
			}
			meta.focus = data.focus || '';
			meta.tags = data.tags || [];
			meta.added = data.added || [];
			meta.missing = data.missing || [];
			$('qp-title').value = data.title || '';
			$('qp-description').value = data.description || '';
			blocksBox.innerHTML = '';
			addBlocks(data.blocks || [], false);
			showPinned();
			showLists();
			result.hidden = true;
			build.hidden = false;
			composeBtn.textContent = 'Write it again from scratch';
			go(4);
		}).catch(function (error) {
			composeStatus.textContent = error.message;
			if (!val('qp-place')) {
				go(1);
				nextStatus.textContent = error.message.replace(' in step 1', '');
			}
		}).then(function () {
			composeBtn.disabled = false;
		});
		});
	});

	/* ---------- Step 4: arrange, add, write more, save ---------- */

	// A visit's photographs, as a piece: the first visit that has none placed yet.
	var addVisitBtn = el('button', 'button', 'A visit’s photographs');
	addVisitBtn.type = 'button';
	addVisitBtn.hidden = true;
	document.querySelector('.wbt-qp-add').appendChild(addVisitBtn);
	addVisitBtn.addEventListener('click', function () {
		var placed = {};
		Array.prototype.forEach.call(blocksBox.querySelectorAll('[data-visit-block]'), function (li) { placed[li.getAttribute('data-visit-block')] = true; });
		var n = 0;
		while (n < visits.length && placed[String(n)]) { n += 1; }
		if (n >= visits.length) {
			saveStatus.textContent = 'Every visit’s photographs are already in the post.';
			return;
		}
		var node = block('visit', '', n);
		blocksBox.appendChild(node);
		node.scrollIntoView({ behavior: 'smooth', block: 'center' });
		showPinned();
	});

	Array.prototype.forEach.call(document.querySelectorAll('.wbt-qp-add [data-add]'), function (button) {
		button.addEventListener('click', function () {
			var node = block(button.getAttribute('data-add'), '');
			blocksBox.appendChild(node);
			var field = node.querySelector('textarea, input');
			if (field) {
				field.focus();
			} else {
				node.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
		});
	});

	if (!Q.hasAi) {
		moreBtn.disabled = true;
		moreStatus.textContent = 'Writing more needs an OpenAI key.';
	}

	moreBtn.addEventListener('click', function () {
		moreBtn.disabled = true;
		moreStatus.textContent = 'Writing another section…';
		var data = common();
		data.topic = val('qp-topic');
		data.sofar = collect().filter(function (b) { return b.text; }).map(function (b) {
			return (b.type === 'h' ? '## ' : '') + b.text;
		}).join('\n\n');

		post('wbt_qp_more', data).then(function (reply) {
			addBlocks(reply.blocks || [], true);
			meta.added = meta.added.concat(reply.added || []);
			showLists();
			$('qp-topic').value = '';
			moreStatus.textContent = 'Added at the end. Move it where you want it.';
		}).catch(function (error) {
			moreStatus.textContent = error.message;
		}).then(function () {
			moreBtn.disabled = false;
		});
	});

	// Empties the whole screen ready for the next post. Nothing on the site is
	// deleted: a saved draft stays a draft, and uploaded photographs stay in
	// the Media Library.
	function reset(ask) {
		var photos = photoIds().length;
		var unsaved = !meta.postId && (photos || blocksBox.children.length || val('qp-notes') || uploading());
		if (ask && unsaved) {
			confirmBox('Clear everything on this screen?' + (uploading() ? ' Photographs still uploading will be stopped.' : '') + (photos ? ' The ' + photos + ' photograph' + (photos === 1 ? '' : 's') + ' already uploaded will stay in the Media Library, but this post has not been saved as a draft.' : ''), 'Clear it').then(function (ok) {
				if (ok) { clearNow(); }
			});
			return;
		}
		clearNow();
	}

	function clearNow() {
		// Uploads in hand are stopped: waiting ones are dropped, and the one
		// part-way up is deleted again when it lands.
		queue.forEach(function (ui) { ui.gone = true; });
		if (uploadingNow) {
			uploadingNow.cancelled = true;
			uploadingNow.gone = true;
		}

		['qp-notes', 'qp-place', 'qp-location', 'qp-visited', 'qp-title', 'qp-description', 'qp-topic', 'qp-date'].forEach(function (id) {
			if ($(id)) { $(id).value = ''; }
		});
		var box = document.querySelector('.wbt-qp-details');
		if (box) { box.open = false; }

		list.innerHTML = '';
		blocksBox.innerHTML = '';
		lists.innerHTML = '';
		result.innerHTML = '';
		result.hidden = true;
		build.hidden = true;
		help.hidden = true;
		progress.textContent = '';
		composeStatus.textContent = '';
		moreStatus.textContent = Q.hasAi ? '' : moreStatus.textContent;
		saveStatus.textContent = '';
		composeBtn.textContent = 'Write the post';
		saveBtn.textContent = 'Save as a draft post';

		queue = [];
		cancelAllShow();
		count = 0;
		done = 0;
		total = 0;
		cover = 0;
		external = null;
		reading = null;
		visits = [{ label: '', note: '' }];
		activeVisit = 0;
		drawVisits();
		meta = { focus: '', tags: [], added: [], missing: [], postId: 0 };

		showFeatured();
		dateClear.hidden = true;
		hint.hidden = true;
		hint.textContent = '';
		nextStatus.textContent = '';
		go(1);
		$('qp-notes').focus();
	}

	if ($('qp-reset')) {
		$('qp-reset').addEventListener('click', function () { reset(true); });
	}

	// Everything a save sends.
	function saveData() {
		var data = common();
		data.title = val('qp-title');
		data.description = val('qp-description');
		data.focus = meta.focus;
		data.tags = meta.tags;
		data.blocks = JSON.stringify(collect());
		data.category = val('qp-category');
		data.gallery = val('qp-gallery');
		data.social = $('qp-social') && $('qp-social').checked ? '1' : '';
		data.cover = external ? external.id : cover;
		data.post_id = meta.postId;
		data.date = val('qp-date');
		// Photographs uploaded here (not ones picked from the Media Library).
		data.fresh = Array.prototype.filter.call(list.querySelectorAll('li[data-id]'), function (li) {
			return !li.classList.contains('is-library');
		}).map(function (li) { return li.getAttribute('data-id'); });
		return data;
	}

	saveBtn.addEventListener('click', function () {
		if (uploading()) {
			saveStatus.textContent = 'Wait for the photographs to finish uploading.';
			return;
		}
		saveBtn.disabled = true;
		saveStatus.textContent = 'Saving…';
		showPinned();

		var data = saveData();

		post('wbt_qp_write', data).then(function (reply) {
			meta.postId = reply.post_id;
			saveStatus.textContent = '';
			saveBtn.textContent = 'Save changes to the draft';
			result.innerHTML = '';
			result.hidden = false;

			result.appendChild(el('h3', 'wbt-qp-done', (reply.updated ? 'Draft updated: ' : 'Draft saved: ') + reply.title));

			var links = el('p');
			var preview = el('a', 'button button-primary', 'Preview it on the site');
			preview.href = reply.preview;
			preview.target = '_blank';
			preview.rel = 'noopener';
			var edit = el('a', 'button', 'Open it in the post editor');
			edit.href = reply.edit;
			edit.target = '_blank';
			edit.rel = 'noopener';
			links.appendChild(preview);
			links.appendChild(document.createTextNode(' '));
			links.appendChild(edit);
			result.appendChild(links);

			if (reply.dated) {
				result.appendChild(el('p', 'wbt-qp-dated', 'Dated ' + reply.dated + ': it will keep that date when you publish it.' + (reply.redated ? ' ' + reply.redated + ' uploaded photograph' + (reply.redated === 1 ? ' is' : 's are') + ' dated the same, so ' + (reply.redated === 1 ? 'it stays' : 'they stay') + ' out of "Just added".' : '')));
			}
			result.appendChild(el('p', 'description', 'Page address: ' + reply.address + (meta.focus ? '   Search phrase it is aimed at: ' + meta.focus : '')));

			checkList(reply.checks);

			fixOffer(reply.checks || []);
			showDrafts();

			result.appendChild(el('p', 'description', 'It is a draft: nothing is public until you publish it from the post editor. You can keep arranging here and save again, now or later: it is listed under "Carry on with a draft" on step 1.'));

			var again = el('button', 'button', 'Clear and start a new post');
			again.type = 'button';
			again.addEventListener('click', function () { reset(false); });
			var done2 = el('p');
			done2.appendChild(again);
			result.appendChild(done2);
			result.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}).catch(function (error) {
			saveStatus.textContent = error.message;
		}).then(function () {
			saveBtn.disabled = false;
		});
	});

	function checkList(checks) {
		if (checks && checks.length) {
			result.appendChild(listOf('Search engine check', checks.map(function (check) {
				var li = el('li', check[1] ? 'is-ok' : 'is-weak');
				li.appendChild(el('strong', '', check[1] ? 'Good' : 'Could be better'));
				li.appendChild(document.createTextNode(' ' + check[0]));
				return li;
			}), 'wbt-qp-checks'));
		}
	}

	// The search engine check on its own, without saving: shown as soon as a
	// draft is opened, so its suggestions can be applied straight away.
	function checkNow() {
		var data = saveData();
		data.dry = '1';
		return post('wbt_qp_write', data).then(function (reply) {
			result.innerHTML = '';
			result.hidden = false;
			result.appendChild(el('h3', 'wbt-qp-done', 'How this draft looks to search engines'));
			checkList(reply.checks);
			fixOffer(reply.checks || []);
			if (!(reply.checks || []).some(function (check) { return !check[1]; })) {
				result.appendChild(el('p', 'description', 'Nothing to put right.'));
			}
		}).catch(function () { /* the check also runs on every save */ });
	}

	/* ---------- Carrying on with a saved draft ---------- */

	var draftsBox = $('qp-drafts');
	var draftList = $('qp-draft-list');
	var draftsStatus = $('qp-drafts-status');

	function openDraft(id) {
		if (uploading()) {
			draftsStatus.textContent = 'Wait for the photographs to finish uploading first.';
			return;
		}
		var onScreen = photoIds().length || blocksBox.children.length || val('qp-notes');
		sure(onScreen && !meta.postId, 'Open that draft instead? What is on the screen now has not been saved and will be cleared.', 'Open the draft').then(function (ok) {
			if (!ok) {
				return;
			}
			draftsStatus.textContent = 'Opening…';
			post('wbt_qp_load', { post_id: id }).then(function (draft) {
				return sure(draft.foreign, 'This draft has ' + draft.foreign + ' thing' + (draft.foreign === 1 ? '' : 's') + ' added in the post editor (an image, list or other block) that Quick Post cannot show. If you save from here they will be removed from the post. Open it anyway?', 'Open it anyway').then(function (yes) {
					if (!yes) {
						draftsStatus.textContent = '';
						return;
					}
					applyDraft(draft);
				});
			}).catch(function (error) {
				draftsStatus.textContent = error.message;
			});
		});
	}

	function applyDraft(draft) {
			reset(false);

			$('qp-notes').value = draft.notes || '';
			$('qp-place').value = draft.place || '';
			$('qp-location').value = draft.location || '';
			$('qp-visited').value = draft.visited || '';
			$('qp-date').value = draft.date || '';
			dateClear.hidden = !draft.date;
			if ($('qp-background')) { $('qp-background').checked = !!draft.background; }
			if (draft.category && $('qp-category')) { $('qp-category').value = String(draft.category); }
			if ($('qp-gallery')) { $('qp-gallery').value = String(draft.gallery || 0); }

			if ((draft.visits || []).length > 1) {
				visits = draft.visits.map(function (v) { return { label: v.label || '', note: v.note || '' }; });
			}
			(draft.photos || []).forEach(function (item) {
				var ui = row({ name: item.file || item.title || 'photograph' });
				ui.li.setAttribute('data-visit', String(item.visit || 0));
				if (item.library) {
					ui.library = true;
					ui.li.classList.add('is-library');
				}
				ui.img.src = item.thumb;
				total += 1;
				done += 1;
				uploaded(ui, item);
				state(ui, '', item.library ? 'From the Media Library.' : 'Uploaded.');
			});
			count = (draft.photos || []).length; // new uploads carry on numbering after these
			drawVisits();
			showProgress();
			if (draft.outer) {
				external = draft.outer;
			} else if (draft.cover) {
				setCover(draft.cover);
			}
			showFeatured();

			meta.postId = draft.post_id;
			meta.focus = draft.focus || '';
			meta.tags = draft.tags || [];
			$('qp-title').value = draft.title || '';
			$('qp-description').value = draft.description || '';
			addBlocks(draft.blocks || [], false);
			showPinned();
			build.hidden = false;
			composeBtn.textContent = 'Write it again from scratch';
			saveBtn.textContent = 'Save changes to the draft';
			draftsStatus.textContent = '';
			go(4);
			saveStatus.textContent = 'Draft opened: ' + (draft.title || '(no title)') + '.';
			checkNow();
	}

	function showDrafts() {
		post('wbt_qp_drafts', {}).then(function (data) {
			draftList.innerHTML = '';
			(data.drafts || []).forEach(function (draft) {
				var li = el('li');
				var button = el('button', 'wbt-qp-draft');
				button.type = 'button';
				if (draft.thumb) {
					var img = el('img');
					img.src = draft.thumb;
					img.alt = '';
					button.appendChild(img);
				}
				var words = el('span');
				words.appendChild(el('b', '', draft.title));
				words.appendChild(el('i', '', draft.when));
				button.appendChild(words);
				button.addEventListener('click', function () { openDraft(draft.id); });
				li.appendChild(button);
				draftList.appendChild(li);
			});
			draftsBox.hidden = !(data.drafts || []).length;
		}).catch(function () { /* the list is a convenience; the page works without it */ });
	}

	/* ---------- Speaking instead of typing ---------- */

	var speakRow = $('qp-speak-row');
	var speakBtn = $('qp-speak');
	var speakLabel = $('qp-speak-label');
	var speakStatus = $('qp-speak-status');
	var recorder = null;
	var micStream = null;
	var clock = null;
	var LIMIT = 300; // seconds

	function canRecord() {
		return !!(Q.hasAi && window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
	}

	function stopSpeaking() {
		clearInterval(clock);
		if (recorder && recorder.state !== 'inactive') {
			recorder.stop();
		}
	}

	function startSpeaking() {
		speakStatus.textContent = 'Asking for the microphone…';
		navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
			micStream = stream;
			var chunks = [];
			var type = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg'].filter(function (t) {
				return MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t);
			})[0] || '';
			recorder = type ? new MediaRecorder(stream, { mimeType: type }) : new MediaRecorder(stream);
			recorder.addEventListener('dataavailable', function (e) {
				if (e.data && e.data.size) { chunks.push(e.data); }
			});
			recorder.addEventListener('stop', function () {
				micStream.getTracks().forEach(function (track) { track.stop(); });
				speakBtn.classList.remove('is-recording');
				speakBtn.setAttribute('aria-pressed', 'false');
				speakLabel.textContent = 'Speak it instead';
				var made = recorder.mimeType || type || 'audio/webm';
				var blob = new Blob(chunks, { type: made });
				recorder = null;
				if (blob.size < 800) {
					speakStatus.textContent = 'Nothing was recorded. Try again.';
					return;
				}
				speakBtn.disabled = true;
				speakStatus.textContent = 'Writing down what you said…';
				var kind = /mp4|m4a|aac/.test(made) ? 'mp4' : /ogg/.test(made) ? 'ogg' : /wav/.test(made) ? 'wav' : 'webm';
				post('wbt_qp_transcribe', { audio: new File([blob], 'speech.' + kind, { type: made }), kind: kind }).then(function (data) {
					var notes = $('qp-notes');
					notes.value = (notes.value.trim() ? notes.value.replace(/\s+$/, '') + ' ' : '') + data.text;
					notes.dispatchEvent(new Event('input', { bubbles: true }));
					speakStatus.textContent = 'Added to the box. Read it over: names of places are the usual mistakes.';
				}).catch(function (error) {
					speakStatus.textContent = error.message;
				}).then(function () {
					speakBtn.disabled = false;
				});
			});
			recorder.start();
			var began = Date.now();
			speakBtn.classList.add('is-recording');
			speakBtn.setAttribute('aria-pressed', 'true');
			speakLabel.textContent = 'Stop and write it down';
			speakStatus.textContent = 'Listening… 0:00';
			clock = setInterval(function () {
				var secs = Math.floor((Date.now() - began) / 1000);
				speakStatus.textContent = 'Listening… ' + Math.floor(secs / 60) + ':' + ('0' + (secs % 60)).slice(-2);
				if (secs >= LIMIT) {
					stopSpeaking();
				}
			}, 500);
		}).catch(function (error) {
			speakStatus.textContent = error && (error.name === 'NotAllowedError' || error.name === 'SecurityError')
				? 'The microphone is blocked for this site. Allow it in the browser\'s site settings, then try again.'
				: 'The microphone could not be used' + (error && error.message ? ' (' + error.message + ')' : '') + '.';
		});
	}

	if (speakRow && canRecord()) {
		speakRow.hidden = false;
		speakBtn.addEventListener('click', function () {
			if (recorder) {
				stopSpeaking();
			} else {
				startSpeaking();
			}
		});
	}

	/* ---------- Making the changes the search engine check asks for ---------- */

	function firstParagraph() {
		var li = blocksBox.querySelector('.wbt-qp-block[data-type="p"]');
		return li ? li.querySelector('textarea') : null;
	}

	function fixOffer(checks) {
		var weak = checks.filter(function (check) { return !check[1]; }).map(function (check) { return check[2]; });
		if (!weak.length) {
			return;
		}
		var canFix = weak.filter(function (key) { return key === 'title' || key === 'description' || key === 'first' || key === 'words'; });
		var box = el('div', 'wbt-qp-fix');
		var said = el('p', 'wbt-qp-fix-said');
		said.setAttribute('aria-live', 'polite');

		// The two only you can settle.
		var manual = [];
		if (weak.indexOf('gallery') !== -1) { manual.push('To link to a gallery, choose one under "Also add the photographs to a gallery" on step 3.'); }
		if (weak.indexOf('photos') !== -1) { manual.push('Add photographs on step 2.'); }

		if (canFix.length && Q.hasAi) {
			var button = el('button', 'button button-primary', 'Make these changes for me');
			button.type = 'button';
			button.addEventListener('click', function () {
				button.disabled = true;
				saveBtn.disabled = true;
				said.textContent = 'Rewriting what the check flagged…';
				var first = firstParagraph();
				var changed = [];
				var data = common();
				data.need = canFix.filter(function (key) { return key !== 'words'; });
				data.title = val('qp-title');
				data.description = val('qp-description');
				data.first = first ? first.value : '';
				data.focus = meta.focus;
				data.sofar = collect().filter(function (b) { return b.text; }).map(function (b) {
					return (b.type === 'h' ? '## ' : '') + b.text;
				}).join('\n\n');

				(data.need.length ? post('wbt_qp_fix', data) : Promise.resolve({})).then(function (fixed) {
					if (fixed.title) { $('qp-title').value = fixed.title; changed.push('the title'); }
					if (fixed.description) { $('qp-description').value = fixed.description; changed.push('the search description'); }
					if (fixed.first && first) { first.value = fixed.first; grow(first); changed.push('the first paragraph'); }
					if (canFix.indexOf('words') === -1) {
						return null;
					}
					said.textContent = 'Writing another section to bring the word count up…';
					data.topic = '';
					data.sofar = collect().filter(function (b) { return b.text; }).map(function (b) {
						return (b.type === 'h' ? '## ' : '') + b.text;
					}).join('\n\n');
					return post('wbt_qp_more', data).then(function (more) {
						addBlocks(more.blocks || [], true);
						meta.added = meta.added.concat(more.added || []);
						showLists();
						changed.push('a new section at the end');
					}, function (error) {
						changed.push('no new section (' + error.message + ')');
					});
				}).then(function () {
					meta.fixed = changed.length ? 'Changed: ' + changed.join(', ') + '. Read them over above; you can still edit anything.' : 'Nothing could be improved automatically this time.';
					saveBtn.disabled = false;
					saveBtn.click(); // saves the draft again and re-runs the check
				}).catch(function (error) {
					said.textContent = error.message;
					button.disabled = false;
					saveBtn.disabled = false;
				});
			});
			var row2 = el('p');
			row2.appendChild(button);
			box.appendChild(row2);
		} else if (canFix.length) {
			manual.unshift('Add an OpenAI key in Galleries > Settings and it can make the other changes for you.');
		}
		if (meta.fixed) {
			said.textContent = meta.fixed;
			meta.fixed = '';
		}
		box.appendChild(said);
		manual.forEach(function (line) { box.appendChild(el('p', 'description', line)); });
		result.appendChild(box);
	}

	/* ---------- Back-dating: when it happened ---------- */

	var dateBox = $('qp-date');
	var dateClear = $('qp-date-clear');
	var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	function dateChanged() {
		var parts = /^(\d{4})-(\d{2})-\d{2}$/.exec(dateBox.value);
		dateClear.hidden = !parts;
		// The writer is told the month and year too, unless you already said.
		var visited = $('qp-visited');
		if (parts && (!visited.value || visited.getAttribute('data-auto') === visited.value)) {
			visited.value = MONTHS[parseInt(parts[2], 10) - 1] + ' ' + parts[1];
			visited.setAttribute('data-auto', visited.value);
		}
	}
	dateBox.addEventListener('change', dateChanged);
	dateClear.addEventListener('click', function () {
		dateBox.value = '';
		dateChanged();
	});

	/* ---------- Visits: one post, several trips to the same place ---------- */

	var visits = [{ label: '', note: '' }];
	var activeVisit = 0;
	var visitList = $('qp-visit-list');
	var visitLists = [visitList, $('qp-visit-list-1')].filter(Boolean); // step 2 and step 1 show the same visits
	var multiBtn = $('qp-multi');
	var multiStatus = $('qp-multi-status');
	var visitStatus = $('qp-visit-status');
	var MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	function multi() {
		return visits.length > 1;
	}

	function visitOf(li) {
		var n = parseInt(li.getAttribute('data-visit') || '0', 10) || 0;
		return Math.max(0, Math.min(n, visits.length - 1));
	}

	function visitName(n) {
		return (visits[n] && visits[n].label) || 'Visit ' + (n + 1);
	}

	function visitIds(n) {
		return Array.prototype.filter.call(list.querySelectorAll('li[data-id]'), function (li) { return visitOf(li) === n; })
			.map(function (li) { return li.getAttribute('data-id'); });
	}

	function visitsPayload() {
		return multi() ? JSON.stringify(visits.map(function (v, n) {
			return { label: v.label, note: v.note, ids: visitIds(n) };
		})) : '';
	}

	// The wording on each "photographs from one visit" piece.
	function visitBlocks() {
		Array.prototype.forEach.call(blocksBox.querySelectorAll('[data-visit-block]'), function (li) {
			var n = parseInt(li.getAttribute('data-visit-block'), 10) || 0;
			var info = li.querySelector('.wbt-qp-block-info');
			if (n >= visits.length) {
				li.remove();
				return;
			}
			var c = visitIds(n).length;
			info.textContent = visitName(n) + ': ' + (c ? 'its ' + c + ' photograph' + (c === 1 ? '' : 's') + ', shown together as a gallery.' : 'no photographs in this visit yet, so nothing will show here.');
		});
		if (addVisitBtn) { addVisitBtn.hidden = !multi(); }
	}

	// The visit menu on each photograph, and photographs kept together by visit.
	function drawPicks() {
		var cards = Array.prototype.slice.call(list.children);
		cards.forEach(function (li) {
			var pick = li.querySelector('.wbt-qp-visit-pick');
			if (!pick) {
				pick = el('select', 'wbt-qp-visit-pick');
				pick.setAttribute('aria-label', 'Which visit this photograph is from');
				pick.addEventListener('change', function () {
					li.setAttribute('data-visit', pick.value);
					drawVisits();
				});
				var body = li.querySelector('.wbt-qp-body');
				body.insertBefore(pick, body.firstChild);
			}
			pick.hidden = !multi();
			if (pick.options.length !== visits.length || Array.prototype.some.call(pick.options, function (o, n) { return o.textContent !== visitName(n); })) {
				pick.innerHTML = '';
				visits.forEach(function (v, n) {
					var option = el('option', '', visitName(n));
					option.value = String(n);
					pick.appendChild(option);
				});
			}
			pick.value = String(visitOf(li));
		});
		if (multi()) {
			var sorted = cards.slice().sort(function (a, b) { return visitOf(a) - visitOf(b); });
			if (sorted.some(function (li, i) { return li !== cards[i]; })) {
				sorted.forEach(function (li) { list.appendChild(li); });
			}
		}
	}

	// Counts on the visit cards and pieces, without redrawing boxes being typed in.
	function visitCounts() {
		visitLists.forEach(function (box) {
			Array.prototype.forEach.call(box.children, function (li, n) {
				var c = visitIds(n).length;
				var span = li.querySelector('.wbt-qp-visit-foot span');
				if (span) { span.textContent = c + ' photograph' + (c === 1 ? '' : 's'); }
			});
		});
		visitBlocks();
		showPinned();
	}

	// Redraw the visit cards unless one of their boxes is being typed in.
	function syncVisits() {
		var typing = document.activeElement && document.activeElement.closest && document.activeElement.closest('.wbt-qp-visit');
		if (!typing) {
			drawVisits();
		}
	}

	function drawVisits() {
		activeVisit = Math.min(activeVisit, visits.length - 1);
		if (multiBtn) { multiBtn.textContent = multi() ? 'Add another visit' : 'This post covers several visits'; }
		visitLists.forEach(function (visitList) {
		visitList.innerHTML = '';
		visitList.hidden = !multi();
		if (multi()) {
			visits.forEach(function (visit, n) {
				var li = el('li', 'wbt-qp-visit' + (n === activeVisit ? ' is-active' : ''));
				var label = el('input');
				label.type = 'text';
				label.value = visit.label;
				label.placeholder = 'When? e.g. May 2019';
				label.setAttribute('aria-label', 'When visit ' + (n + 1) + ' was');
				label.addEventListener('input', function () { visit.label = label.value.trim(); });
				label.addEventListener('change', function () { drawPicks(); visitBlocks(); });
				var note = el('textarea');
				note.rows = 2;
				note.value = visit.note;
				note.placeholder = 'Anything particular to this visit: weather, who with, what had changed (optional)';
				note.setAttribute('aria-label', 'Notes on visit ' + (n + 1));
				note.addEventListener('input', function () { visit.note = note.value.trim(); });
				// Leaving a box keeps the copy on the other step in line.
				[label, note].forEach(function (box) { box.addEventListener('blur', function () { setTimeout(syncVisits, 0); }); });
				var c = visitIds(n).length;
				var foot = el('p', 'wbt-qp-visit-foot');
				foot.appendChild(el('span', '', c + ' photograph' + (c === 1 ? '' : 's')));
				var here = el('button', 'button', n === activeVisit ? 'New photographs go here' : 'Add photographs to this visit');
				here.type = 'button';
				here.setAttribute('aria-pressed', n === activeVisit ? 'true' : 'false');
				here.addEventListener('click', function () {
					activeVisit = n;
					drawVisits();
					visitStatus.textContent = 'Photographs you add now go into ' + visitName(n) + '.';
				});
				var gone = el('button', 'button-link wbt-qp-remove', 'Remove this visit');
				gone.type = 'button';
				gone.addEventListener('click', function () {
					// Its photographs join the visit before it (or the new first one).
					Array.prototype.forEach.call(list.children, function (card) {
						var v = visitOf(card);
						card.setAttribute('data-visit', String(v === n ? Math.max(0, n - 1) : v > n ? v - 1 : v));
					});
					Array.prototype.forEach.call(blocksBox.querySelectorAll('[data-visit-block]'), function (piece) {
						var v = parseInt(piece.getAttribute('data-visit-block'), 10) || 0;
						if (v === n) {
							piece.remove();
						} else if (v > n) {
							piece.setAttribute('data-visit-block', String(v - 1));
						}
					});
					visits.splice(n, 1);
					if (activeVisit >= n && activeVisit > 0) { activeVisit -= 1; }
					drawVisits();
				});
				foot.appendChild(here);
				foot.appendChild(gone);
				li.appendChild(el('b', 'wbt-qp-visit-n', 'Visit ' + (n + 1)));
				li.appendChild(label);
				li.appendChild(note);
				li.appendChild(foot);
				visitList.appendChild(li);
			});
		}
		});
		drawPicks();
		visitBlocks();
		showPinned();
	}

	// Step 1: say it is several visits before adding anything.
	if (multiBtn) {
		multiBtn.addEventListener('click', function () {
			visits.push({ label: '', note: '' });
			activeVisit = 0; // photographs start with the first visit
			drawVisits();
			multiStatus.textContent = visits.length === 2
				? 'Two visits to start with: press "Add another visit" for more. Say when each one was. On step 2, add each visit’s photographs to it, or add them all and press "Sort into visits by date taken".'
				: visits.length + ' visits.';
			var boxes = $('qp-visit-list-1').querySelectorAll('input[type="text"]');
			var empty = Array.prototype.filter.call(boxes, function (box) { return !box.value; })[0];
			if (empty) { empty.focus(); }
		});
	}

	$('qp-visit-add').addEventListener('click', function () {
		visits.push({ label: '', note: '' });
		activeVisit = visits.length - 1;
		drawVisits();
		visitStatus.textContent = visits.length === 2
			? 'Two visits now. The photographs already here are in visit 1; new ones go into visit 2. Use the menu on a photograph to move it.'
			: 'Photographs you add now go into visit ' + visits.length + '.';
		var boxes = visitList.querySelectorAll('input[type="text"]');
		if (boxes.length) { boxes[boxes.length - 1].focus(); }
	});

	// Sorting by the date saved in each file: photographs taken within three
	// weeks of each other are one visit.
	$('qp-visit-auto').addEventListener('click', function () {
		var ids = photoIds();
		if (uploading()) {
			visitStatus.textContent = 'Wait for the photographs to finish uploading first.';
			return;
		}
		if (ids.length < 2) {
			visitStatus.textContent = 'Add the photographs from every visit first, then press this.';
			return;
		}
		sure(multi(), 'Sort every photograph again by its date? The visits set up now will be replaced.', 'Sort them').then(function (ok) {
		if (!ok) {
			return;
		}
		visitStatus.textContent = 'Reading the dates…';
		post('wbt_qp_dates', { ids: ids }).then(function (data) {
			var dated = [];
			var undated = 0;
			Array.prototype.forEach.call(list.querySelectorAll('li[data-id]'), function (li) {
				var day = (data.dates || {})[li.getAttribute('data-id')];
				if (day) {
					dated.push({ li: li, day: day, time: Date.parse(day + 'T12:00:00Z') });
				} else {
					undated += 1;
				}
			});
			dated.sort(function (a, b) { return a.time - b.time; });
			var groups = [];
			dated.forEach(function (photo, i) {
				if (!i || photo.time - dated[i - 1].time > 21 * 86400000) {
					groups.push([]);
				}
				groups[groups.length - 1].push(photo);
			});
			if (groups.length < 2) {
				visitStatus.textContent = dated.length
					? 'The dated photographs were all taken within a few weeks of each other, so they look like one visit.' + (undated ? ' ' + undated + ' have no date saved in the file.' : '') + ' Use "Add a visit" to split them yourself.'
					: 'None of these photographs has a date saved in the file (scans and some exports do not). Use "Add a visit" and the menu on each photograph instead.';
				return;
			}
			var names = groups.map(function (group) {
				var d = new Date(group[0].time);
				return MONTH_NAMES[d.getUTCMonth()] + ' ' + d.getUTCFullYear();
			});
			// Two visits in the same month are told apart by the day.
			names = names.map(function (name, i) {
				if (names.indexOf(name) === names.lastIndexOf(name)) { return name; }
				var d = new Date(groups[i][0].time);
				return d.getUTCDate() + ' ' + name;
			});
			var old = visits;
			visits = names.map(function (name, i) {
				var kept = old.filter(function (v) { return v.label === name; })[0];
				return { label: name, note: kept ? kept.note : '' };
			});
			groups.forEach(function (group, n) {
				group.forEach(function (photo) { photo.li.setAttribute('data-visit', String(n)); });
			});
			Array.prototype.forEach.call(list.children, function (li) {
				if (!(data.dates || {})[li.getAttribute('data-id')]) {
					li.setAttribute('data-visit', '0');
				}
			});
			// Pieces for visits that no longer exist go; the rest are re-made on writing.
			Array.prototype.forEach.call(blocksBox.querySelectorAll('[data-visit-block]'), function (piece) { piece.remove(); });
			activeVisit = visits.length - 1;
			drawVisits();
			visitStatus.textContent = 'Sorted into ' + visits.length + ' visits: ' + names.join(', ') + '.' + (undated ? ' ' + undated + ' with no date in the file ' + (undated === 1 ? 'is' : 'are') + ' in the first visit: move ' + (undated === 1 ? 'it' : 'them') + ' with the menu on the photograph.' : '') + (blocksBox.children.length ? ' Press "Write the post" on step 3 again to give each visit its section.' : '');
		}).catch(function (error) {
			visitStatus.textContent = error.message;
		});
		});
	});

	if (window.MutationObserver) {
		new MutationObserver(function () { drawPicks(); visitCounts(); }).observe(list, { childList: true });
	}

	/* ---------- One step at a time ---------- */

	var wrap = document.querySelector('.wbt-qp');
	var stepsBar = $('qp-steps');
	var hint = $('qp-hint');
	var nextBtn = $('qp-next-1');
	var nextStatus = $('qp-next-1-status');
	var naming = $('qp-naming');
	var current = 1;

	// Nothing can be uploaded until it knows what the photographs are of:
	// that is what they are named after.
	function ready() {
		// An opened draft, or a post already written, needs nothing more on step 1.
		return !!(val('qp-notes') || val('qp-place') || meta.postId || blocksBox.children.length);
	}

	// Every step can be opened at any time, in any order.
	function allowed() {
		return true;
	}

	function marks() {
		Array.prototype.forEach.call(stepsBar.querySelectorAll('button'), function (button) {
			var n = parseInt(button.getAttribute('data-go'), 10);
			button.disabled = !allowed(n);
			button.classList.toggle('is-current', n === current);
			button.classList.toggle('is-done', n < current);
			if (n === current) {
				button.setAttribute('aria-current', 'step');
			} else {
				button.removeAttribute('aria-current');
			}
		});
	}

	function go(n) {
		current = n;
		if (current === 4) {
			build.hidden = false; // step 4 opens even with nothing written yet
		}
		Array.prototype.forEach.call(document.querySelectorAll('.wbt-qp-step'), function (step) {
			step.classList.toggle('is-current', parseInt(step.getAttribute('data-step'), 10) === current);
		});
		if (current === 2) {
			var subject = [val('qp-place'), val('qp-location')].filter(Boolean).join(', ');
			naming.textContent = subject ? 'Photographs you upload are named after ' + subject + ', plus whatever their own file name, folder or saved title says. Wrong place? Go back and change it under Details.' : 'Nothing on step 1 says where these are, so photographs are named from their own file name, folder or saved title. To name them after a place, write a line on step 1 or fill in "Place or subject" under Details there.';
		}
		if (current === 3) {
			showFeatured();
		}
		if (current === 4) {
			showPinned();
			var empty = $('qp-empty');
			if (empty) { empty.hidden = blocksBox.children.length > 0; }
		}
		marks();
		if (wrap.getBoundingClientRect().top < 0) {
			wrap.scrollIntoView({ block: 'start' });
		}
	}

	if (window.MutationObserver) {
		new MutationObserver(function () {
			var empty = $('qp-empty');
			if (empty) { empty.hidden = blocksBox.children.length > 0; }
			showPinned(); // a visit's gallery added or removed changes what is left for the end
		}).observe(blocksBox, { childList: true });
	}

	wrap.classList.add('is-stepped');
	document.body.classList.add('wbt-qp-screen');
	stepsBar.hidden = false;

	wrap.addEventListener('click', function (e) {
		var button = e.target.closest ? e.target.closest('[data-go]') : null;
		if (button && !button.disabled) {
			go(parseInt(button.getAttribute('data-go'), 10));
		}
	});

	$('qp-notes').addEventListener('input', function () {
		nextStatus.textContent = '';
		marks();
	});
	$('qp-place').addEventListener('input', marks);

	nextBtn.addEventListener('click', function () {
		if (!val('qp-notes')) {
			go(2); // nothing to read: straight on
			return;
		}
		nextBtn.disabled = true;
		nextStatus.textContent = Q.hasAi && !val('qp-place') ? 'Reading what you wrote…' : '';
		details().then(function () {
			nextBtn.disabled = false;
			nextStatus.textContent = '';
			go(2);
		});
	});

	/* ---------- Ideas: sets of photographs and a post for each ---------- */

	var ideasBtn = $('qp-ideas');
	var ideasStatus = $('qp-ideas-status');
	var ideaList = $('qp-idea-list');
	var KINDS = { film: 'Film', camera: 'Camera', day: 'Same day', gallery: 'Gallery', theme: 'Subject' };

	function useIdea(group) {
		if (uploading()) {
			ideasStatus.textContent = 'Wait for the photographs to finish uploading first.';
			return;
		}
		var onScreen = photoIds().length || blocksBox.children.length || val('qp-notes');
		sure(onScreen && !meta.postId, 'Start this post instead? What is on the screen now will be cleared (uploaded photographs stay in the Media Library).', 'Start this post').then(function (ok) {
		if (!ok) {
			return;
		}
		reset(false);

		$('qp-place').value = group.subject || group.label;
		$('qp-notes').value = group.starter + (group.title ? '\nPost idea: ' + group.title + '. ' + (group.angle || '') : '') + '\n';

		(group.photos || []).forEach(function (item) {
			var ui = row({ name: item.file || item.title || 'photograph' });
			ui.library = true;
			ui.li.classList.add('is-library');
			ui.img.src = item.thumb;
			total += 1;
			done += 1;
			uploaded(ui, item);
			state(ui, '', 'From the Media Library.');
		});
		showProgress();

		var n = (group.photos || []).length;
		hint.textContent = n + ' photograph' + (n === 1 ? ' is' : 's are') + ' ready on step 2' + (group.count > n ? ' (the newest ' + n + ' of ' + group.count + ')' : '') + '. Now add what only you know' + (group.ask ? ': ' + group.ask : ': where these were taken, and anything worth saying about them.');
		hint.hidden = false;
		ideaList.innerHTML = '';
		ideasStatus.textContent = '';
		marks();
		var notes = $('qp-notes');
		notes.focus();
		notes.setSelectionRange(notes.value.length, notes.value.length);
		});
	}

	function ideaCard(group) {
		var li = el('li', 'wbt-qp-idea is-' + group.kind);
		var strip = el('div', 'wbt-qp-idea-strip');
		(group.photos || []).slice(0, 6).forEach(function (item) {
			var img = el('img');
			img.src = item.thumb;
			img.alt = item.title || '';
			img.loading = 'lazy';
			strip.appendChild(img);
		});
		var body = el('div', 'wbt-qp-idea-body');
		var head = el('p', 'wbt-qp-idea-set');
		head.appendChild(el('span', 'wbt-qp-idea-kind', KINDS[group.kind] || 'Set'));
		head.appendChild(document.createTextNode(' ' + group.label + ', ' + group.count + ' photograph' + (group.count === 1 ? '' : 's')));
		body.appendChild(head);
		if (group.title) {
			body.appendChild(el('h3', '', group.title));
		}
		if (group.angle) {
			body.appendChild(el('p', 'wbt-qp-idea-angle', group.angle));
		}
		var use = el('button', 'button button-primary', group.title ? 'Start this post' : 'Use these photographs');
		use.type = 'button';
		use.addEventListener('click', function () { useIdea(group); });
		body.appendChild(use);
		li.appendChild(strip);
		li.appendChild(body);
		return li;
	}

	ideasBtn.addEventListener('click', function () {
		ideasBtn.disabled = true;
		ideaList.innerHTML = '';
		ideasStatus.textContent = 'Looking through your Media Library… this can take up to a minute.';
		post('wbt_qp_ideas', {}).then(function (data) {
			(data.groups || []).forEach(function (group) { ideaList.appendChild(ideaCard(group)); });
			ideasStatus.textContent = 'Looked at ' + data.looked + ' photographs that are not in a post yet.' + (data.warning ? ' The AI could not suggest posts this time (' + data.warning + '), so these are just the sets.' : (Q.hasAi ? '' : ' Add an OpenAI key to get a post idea for each set.'));
			ideasBtn.textContent = 'Suggest again';
		}).catch(function (error) {
			ideasStatus.textContent = error.message;
		}).then(function () {
			ideasBtn.disabled = false;
		});
	});

	go(1);
	// The category last used is offered first next time.
	var categoryBox = $('qp-category');
	if (categoryBox) {
		try {
			var last = window.localStorage.getItem('wbtQuickCategory');
			if (last && categoryBox.querySelector('option[value="' + last + '"]')) { categoryBox.value = last; }
		} catch (e) { /* not remembered on this device */ }
		categoryBox.addEventListener('change', function () {
			try { window.localStorage.setItem('wbtQuickCategory', categoryBox.value); } catch (e) { /* not remembered */ }
		});
	}

	drawVisits();
	showDrafts();
	if (Q.draft) {
		openDraft(Q.draft);
	}
})();
