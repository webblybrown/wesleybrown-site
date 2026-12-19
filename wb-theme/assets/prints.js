/* Buying a print: the panel that opens from "Buy a print" in the photo
   viewer, and the basket link in the header. */
(function () {
	'use strict';

	var P = window.wbtPrints;
	if (!P || !P.sizes || !P.sizes.length || !window.fetch) {
		return;
	}

	function make(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) { node.className = cls; }
		if (text !== undefined) { node.textContent = text; }
		return node;
	}

	function call(url, fields) {
		var body = new FormData();
		Object.keys(fields || {}).forEach(function (key) { body.append(key, fields[key]); });
		return fetch(url, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (reply) { return reply.json(); })
			.then(function (json) {
				if (!json || !json.success) {
					throw new Error(json && json.data && json.data.message ? json.data.message : 'It could not be added. Try again.');
				}
				return json.data;
			});
	}

	/* ---------- Basket link in the header ---------- */

	var header = document.querySelector('.site-header');
	var basket = make('a', 'site-basket');
	basket.href = P.cartUrl;
	basket.hidden = true;
	if (header) {
		var before = header.querySelector('.site-search-toggle') || header.querySelector('.menu-toggle');
		header.insertBefore(basket, before);
	}

	function showBasket(data) {
		var n = data && data.count ? data.count : 0;
		basket.hidden = !n;
		basket.textContent = '';
		if (n) {
			basket.appendChild(make('span', 'site-basket-word', 'Basket'));
			basket.appendChild(make('span', 'site-basket-count', String(n)));
			basket.setAttribute('aria-label', 'Basket: ' + n + ' item' + (n === 1 ? '' : 's'));
			if (data.basket) { basket.href = data.basket; }
		}
	}

	// Pages may be served from a cache, so the basket is asked for, and only
	// when WooCommerce's own cookie says there is something in it.
	if (/(^|;\s*)woocommerce_items_in_cart=/.test(document.cookie)) {
		call(P.basket, {}).then(showBasket).catch(function () { /* the link just stays hidden */ });
	}

	/* ---------- The buy panel ---------- */

	var sheet = null;
	var ui = {};
	var photo = null;
	var chosen = P.sizes[P.sizes.length > 1 ? 0 : 0].key;
	var qty = 1;
	var lastFocus = null;

	function size() {
		return P.sizes.filter(function (s) { return s.key === chosen; })[0] || P.sizes[0];
	}

	// "£25.00" times 2, written the same way.
	function times(price, n) {
		var m = /^(\D*)([\d.,]+)(\D*)$/.exec(price);
		if (!m) {
			return price;
		}
		var value = parseFloat(m[2].replace(/,/g, '')) * n;
		return m[1] + value.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + m[3];
	}

	function paint() {
		var s = size();
		Array.prototype.forEach.call(ui.sizes.children, function (label) {
			var on = label.getAttribute('data-size') === chosen;
			label.classList.toggle('is-on', on);
			label.querySelector('input').checked = on;
		});
		ui.qty.textContent = String(qty);
		ui.less.disabled = qty <= 1;
		ui.more.disabled = qty >= 20;
		ui.total.textContent = times(s.price, qty);
		ui.add.textContent = 'Add to basket';
		// The sheet of paper grows with the size chosen.
		ui.paper.style.setProperty('--scale', s.key === 'a3' ? '1' : '0.74');
		ui.paperSize.textContent = s.label + ', ' + s.paper;
	}

	function build() {
		sheet = make('div', 'wbt-buy');
		sheet.setAttribute('role', 'dialog');
		sheet.setAttribute('aria-modal', 'true');
		sheet.setAttribute('aria-labelledby', 'wbt-buy-title');

		var box = make('div', 'wbt-buy-box');
		var close = make('button', 'wbt-buy-close', 'Close');
		close.type = 'button';
		close.addEventListener('click', shut);

		// Left: the photograph on its sheet of paper.
		var show = make('div', 'wbt-buy-show');
		ui.paper = make('div', 'wbt-buy-paper');
		ui.img = make('img');
		ui.img.alt = '';
		ui.paper.appendChild(ui.img);
		ui.paperSize = make('p', 'wbt-buy-papersize');
		show.appendChild(ui.paper);
		show.appendChild(ui.paperSize);

		// Right: the choices.
		var form = make('div', 'wbt-buy-form');
		var head = make('h2', 'wbt-buy-heading', 'Buy a print');
		head.id = 'wbt-buy-title';
		ui.title = make('p', 'wbt-buy-title');

		ui.sizes = make('div', 'wbt-buy-sizes');
		ui.sizes.setAttribute('role', 'radiogroup');
		ui.sizes.setAttribute('aria-label', 'Size');
		P.sizes.forEach(function (s) {
			var label = make('label', 'wbt-buy-size');
			label.setAttribute('data-size', s.key);
			var input = make('input');
			input.type = 'radio';
			input.name = 'wbt-buy-size';
			input.value = s.key;
			input.addEventListener('change', function () {
				chosen = s.key;
				paint();
			});
			var words = make('span', 'wbt-buy-size-words');
			words.appendChild(make('b', '', s.label));
			words.appendChild(make('i', '', s.paper));
			label.appendChild(input);
			label.appendChild(words);
			label.appendChild(make('span', 'wbt-buy-size-price', s.price));
			ui.sizes.appendChild(label);
		});

		var count = make('div', 'wbt-buy-count');
		count.appendChild(make('span', 'wbt-buy-count-word', 'How many'));
		ui.less = make('button', '', '−');
		ui.more = make('button', '', '+');
		ui.less.type = 'button';
		ui.more.type = 'button';
		ui.less.setAttribute('aria-label', 'One fewer');
		ui.more.setAttribute('aria-label', 'One more');
		ui.qty = make('span', 'wbt-buy-qty', '1');
		ui.qty.setAttribute('aria-live', 'polite');
		ui.less.addEventListener('click', function () { qty = Math.max(1, qty - 1); paint(); });
		ui.more.addEventListener('click', function () { qty = Math.min(20, qty + 1); paint(); });
		var stepper = make('span', 'wbt-buy-stepper');
		stepper.appendChild(ui.less);
		stepper.appendChild(ui.qty);
		stepper.appendChild(ui.more);
		count.appendChild(stepper);

		var totalRow = make('p', 'wbt-buy-total');
		totalRow.appendChild(make('span', '', 'Total'));
		ui.total = make('strong');
		totalRow.appendChild(ui.total);

		ui.add = make('button', 'wbt-button wbt-buy-add', 'Add to basket');
		ui.add.type = 'button';
		ui.add.addEventListener('click', add);
		ui.status = make('p', 'wbt-buy-status');
		ui.status.setAttribute('aria-live', 'polite');

		var small = make('div', 'wbt-buy-small');
		(P.delivery || []).forEach(function (line) { small.appendChild(make('p', '', line)); });
		small.appendChild(make('p', '', 'The whole photograph is printed, with a white border where its shape differs from the paper.'));
		if (P.note) { small.appendChild(make('p', '', P.note)); }

		// After adding.
		ui.done = make('div', 'wbt-buy-done');
		ui.done.hidden = true;
		ui.doneText = make('p', 'wbt-buy-done-text');
		var on = make('button', 'wbt-buy-keep', 'Keep looking');
		on.type = 'button';
		on.addEventListener('click', shut);
		ui.checkout = make('a', 'wbt-button', 'Go to checkout');
		ui.viewBasket = make('a', 'wbt-buy-keep', 'View basket');
		var doneRow = make('p', 'wbt-buy-done-row');
		doneRow.appendChild(ui.checkout);
		doneRow.appendChild(ui.viewBasket);
		doneRow.appendChild(on);
		ui.done.appendChild(ui.doneText);
		ui.done.appendChild(doneRow);

		ui.choose = make('div', 'wbt-buy-choose');
		ui.choose.appendChild(ui.sizes);
		ui.choose.appendChild(count);
		ui.choose.appendChild(totalRow);
		ui.choose.appendChild(ui.add);
		ui.choose.appendChild(ui.status);

		form.appendChild(head);
		form.appendChild(ui.title);
		form.appendChild(ui.choose);
		form.appendChild(ui.done);
		form.appendChild(small);

		box.appendChild(close);
		box.appendChild(show);
		box.appendChild(form);
		sheet.appendChild(box);
		sheet.addEventListener('click', function (e) { if (e.target === sheet) { shut(); } });
		document.body.appendChild(sheet);
		ui.close = close;
	}

	function open(detail) {
		if (!detail || !detail.id) {
			return;
		}
		if (!sheet) {
			build();
		}
		photo = detail;
		qty = 1;
		lastFocus = document.activeElement;
		ui.img.src = detail.src;
		ui.paper.classList.toggle('is-tall', detail.ratio < 1);
		ui.title.textContent = detail.title || 'This photograph';
		ui.status.textContent = '';
		ui.choose.hidden = false;
		ui.done.hidden = true;
		ui.add.disabled = false;
		paint();
		sheet.classList.add('is-open');
		document.body.classList.add('wbt-buy-open');
		ui.close.focus();
	}

	function shut() {
		if (!sheet) {
			return;
		}
		sheet.classList.remove('is-open');
		document.body.classList.remove('wbt-buy-open');
		if (lastFocus && lastFocus.focus) {
			lastFocus.focus();
		}
	}

	function add() {
		var s = size();
		ui.add.disabled = true;
		ui.add.textContent = 'Adding…';
		ui.status.textContent = '';
		call(P.buy, { photo: photo.id, size: s.key, qty: qty }).then(function (data) {
			showBasket(data);
			ui.choose.hidden = true;
			ui.done.hidden = false;
			ui.doneText.textContent = (qty > 1 ? qty + ' × ' : '') + s.label + ' print added. Your basket has ' + data.count + ' item' + (data.count === 1 ? '' : 's') + (data.total ? ', ' + data.total + ' before delivery.' : '.');
			ui.checkout.href = data.checkout;
			ui.viewBasket.href = data.basket;
			ui.checkout.focus();
		}).catch(function (error) {
			ui.status.textContent = error.message;
			ui.add.disabled = false;
			ui.add.textContent = 'Add to basket';
		});
	}

	document.addEventListener('wbt:buy', function (e) { open(e.detail); });
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && sheet && sheet.classList.contains('is-open')) {
			e.stopPropagation();
			shut();
		}
	}, true); // before the viewer's Escape: one press closes one thing
})();
