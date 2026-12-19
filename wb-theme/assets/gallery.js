/* Galleries: layouts, the photo viewer, and the home slider. No dependencies. */
(function () {
	'use strict';

	var slice = Array.prototype.slice;

	/* ---------- Layouts ---------- */

	// Columns: each photo goes into the shortest column so far, which keeps
	// the gallery's order reading left to right.
	function placeMasonry(gallery) {
		var items = slice.call(gallery.querySelectorAll('.wbg-item'));
		var width = gallery.clientWidth;
		if (!items.length || !width) {
			return;
		}
		var style = getComputedStyle(gallery);
		var gap = parseFloat(style.getPropertyValue('--wbg-gap')) || 10;
		var size = parseFloat(style.getPropertyValue('--wbg-size')) || 320;
		var cols = Math.max(2, Math.round(width / (size + gap)));
		var colWidth = (width - gap * (cols - 1)) / cols;
		var heights = [];
		var i;
		for (i = 0; i < cols; i++) {
			heights.push(0);
		}

		items.forEach(function (item) {
			var ratio = parseFloat(item.style.getPropertyValue('--r')) || 1.5;
			var height = colWidth / ratio;
			var col = 0;
			for (i = 1; i < cols; i++) {
				if (heights[i] < heights[col] - 1) {
					col = i;
				}
			}
			item.style.width = colWidth + 'px';
			item.style.height = height + 'px';
			item.style.transform = 'translate(' + Math.round(col * (colWidth + gap)) + 'px,' + Math.round(heights[col]) + 'px)';
			heights[col] += height + gap;
		});

		gallery.style.height = Math.ceil(Math.max.apply(null, heights) - gap) + 'px';
		gallery.classList.add('is-placed');
	}

	function clearPlacement(gallery) {
		gallery.classList.remove('is-placed');
		gallery.style.height = '';
		slice.call(gallery.querySelectorAll('.wbg-item')).forEach(function (item) {
			item.style.width = '';
			item.style.height = '';
			item.style.transform = '';
		});
	}

	function arrange(gallery) {
		if (gallery.getAttribute('data-layout') === 'masonry') {
			placeMasonry(gallery);
		} else if (gallery.classList.contains('is-placed')) {
			clearPlacement(gallery);
		}
	}

	function setView(view, remember) {
		slice.call(document.querySelectorAll('.wbg-gallery:not(.site-search-results)')).forEach(function (gallery) {
			gallery.setAttribute('data-layout', view);
			arrange(gallery);
		});
		slice.call(document.querySelectorAll('[data-wbg-view]')).forEach(function (button) {
			button.setAttribute('aria-pressed', button.getAttribute('data-wbg-view') === view ? 'true' : 'false');
		});
		if (remember) {
			try {
				window.localStorage.setItem('wbgView', view);
			} catch (e) { /* private browsing: the choice just is not remembered */ }
		}
	}

	// The order of a whole gallery: shuffled afresh on each visit unless the
	// visitor has asked for newest or oldest first.
	function setSort(mode, remember) {
		slice.call(document.querySelectorAll('.wbg-gallery[data-order]')).forEach(function (gallery) {
			var list = slice.call(gallery.querySelectorAll('.wbg-item'));
			var i, j, swap;
			if (mode === 'shuffle') {
				for (i = list.length - 1; i > 0; i--) {
					j = Math.floor(Math.random() * (i + 1));
					swap = list[i];
					list[i] = list[j];
					list[j] = swap;
				}
			} else {
				list.sort(function (a, b) {
					var one = parseInt(a.getAttribute('data-date'), 10) || 0;
					var two = parseInt(b.getAttribute('data-date'), 10) || 0;
					if (one === two) {
						return (parseInt(a.getAttribute('data-n'), 10) || 0) - (parseInt(b.getAttribute('data-n'), 10) || 0);
					}
					return mode === 'newest' ? two - one : one - two;
				});
			}
			var holder = document.createDocumentFragment();
			list.forEach(function (item) {
				holder.appendChild(item);
			});
			gallery.appendChild(holder);
			gallery.setAttribute('data-order', mode);
			arrange(gallery);
		});
		slice.call(document.querySelectorAll('[data-wbg-sort]')).forEach(function (button) {
			button.setAttribute('aria-pressed', button.getAttribute('data-wbg-sort') === mode ? 'true' : 'false');
		});
		if (remember) {
			try {
				if (mode === 'shuffle') {
					window.localStorage.removeItem('wbgSort');
				} else {
					window.localStorage.setItem('wbgSort', mode);
				}
			} catch (e) { /* private browsing: the choice just is not remembered */ }
		}
	}

	function startGalleries() {
		var galleries = slice.call(document.querySelectorAll('.wbg-gallery:not(.site-search-results)'));
		if (!galleries.length) {
			return;
		}

		var saved = null;
		try {
			saved = window.localStorage.getItem('wbgView');
		} catch (e) { /* ignore */ }

		if (document.querySelector('.wbg-gallery[data-order]')) {
			var order = null;
			try {
				order = window.localStorage.getItem('wbgSort');
			} catch (e) { /* ignore */ }
			setSort(order === 'newest' || order === 'oldest' ? order : 'shuffle', false);
		}

		if (document.querySelector('[data-wbg-view]') && (saved === 'masonry' || saved === 'rows' || saved === 'grid')) {
			setView(saved, false);
		} else {
			galleries.forEach(arrange);
		}

		document.addEventListener('click', function (e) {
			var button = e.target.closest ? e.target.closest('[data-wbg-view]') : null;
			if (button) {
				setView(button.getAttribute('data-wbg-view'), true);
			}
			var sort = e.target.closest ? e.target.closest('[data-wbg-sort]') : null;
			if (sort) {
				setSort(sort.getAttribute('data-wbg-sort'), true);
			}
		});

		if (window.ResizeObserver) {
			var observer = new ResizeObserver(function (entries) {
				entries.forEach(function (entry) {
					arrange(entry.target);
				});
			});
			galleries.forEach(function (gallery) {
				observer.observe(gallery);
			});
		} else {
			window.addEventListener('resize', function () {
				galleries.forEach(arrange);
			});
		}
	}

	/* ---------- Photo viewer ---------- */

	var ICONS = {
		close: '<svg viewBox="0 0 24 24"><path d="M5 5l14 14M19 5L5 19"/></svg>',
		prev: '<svg viewBox="0 0 24 24"><path d="M15 4l-8 8 8 8"/></svg>',
		next: '<svg viewBox="0 0 24 24"><path d="M9 4l8 8-8 8"/></svg>',
		play: '<svg viewBox="0 0 24 24"><path class="wbg-fill" d="M7 4l13 8-13 8z"/></svg>',
		pause: '<svg viewBox="0 0 24 24"><path class="wbg-fill" d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg>',
		full: '<svg viewBox="0 0 24 24"><path d="M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5"/></svg>'
	};

	var lb = null;
	var parts = {};
	var items = [];
	var index = 0;
	var lastFocus = null;
	var touchX = null;
	var touchY = null;
	var playing = null;
	var stripFor = null;

	function el(tag, cls) {
		var node = document.createElement(tag);
		node.className = cls;
		return node;
	}

	function button(cls, label, icon) {
		var node = el('button', cls);
		node.type = 'button';
		node.setAttribute('aria-label', label);
		node.title = label;
		node.innerHTML = ICONS[icon];
		return node;
	}

	function build() {
		lb = el('div', 'wbg-lb');
		lb.setAttribute('role', 'dialog');
		lb.setAttribute('aria-modal', 'true');
		lb.setAttribute('aria-label', 'Photo viewer');

		var top = el('div', 'wbg-lb-top');
		var info = el('div', 'wbg-lb-info');
		var tools = el('div', 'wbg-lb-tools');
		var stage = el('div', 'wbg-lb-stage');

		parts.count = el('span', 'wbg-lb-count');
		parts.cap = el('span', 'wbg-lb-cap');
		parts.play = button('wbg-lb-play', 'Play slideshow', 'play');
		parts.full = button('wbg-lb-full', 'Full screen', 'full');
		parts.close = button('wbg-lb-close', 'Close', 'close');
		parts.prev = button('wbg-lb-prev', 'Previous photo', 'prev');
		parts.next = button('wbg-lb-next', 'Next photo', 'next');
		parts.img = el('img', 'wbg-lb-img');
		parts.strip = el('div', 'wbg-lb-strip');
		parts.stage = stage;

		// Prints on sale: a button that hands the photograph to the buy panel.
		parts.buy = el('button', 'wbg-lb-buy');
		parts.buy.type = 'button';
		parts.buy.textContent = 'Buy a print';
		parts.buy.style.display = 'none';
		parts.buy.addEventListener('click', function () {
			var a = items[index];
			if (!a) {
				return;
			}
			setPlaying(false);
			var thumb = a.querySelector('img');
			document.dispatchEvent(new CustomEvent('wbt:buy', { detail: {
				id: parseInt(a.getAttribute('data-id'), 10) || 0,
				title: a.getAttribute('data-title') || '',
				src: thumb ? (thumb.currentSrc || thumb.src) : a.href,
				ratio: parseFloat(a.style.getPropertyValue('--r')) || 1.5
			} }));
		});

		info.appendChild(parts.count);
		info.appendChild(parts.cap);
		tools.appendChild(parts.buy);
		tools.appendChild(parts.play);
		if (document.fullscreenEnabled) {
			tools.appendChild(parts.full);
		}
		tools.appendChild(parts.close);
		top.appendChild(info);
		top.appendChild(tools);
		stage.appendChild(parts.prev);
		stage.appendChild(parts.img);
		stage.appendChild(parts.next);
		lb.appendChild(top);
		lb.appendChild(stage);
		lb.appendChild(parts.strip);
		document.body.appendChild(lb);

		parts.img.addEventListener('load', function () {
			parts.img.classList.add('is-loaded');
		});
		parts.close.addEventListener('click', close);
		parts.prev.addEventListener('click', function () { show(index - 1); });
		parts.next.addEventListener('click', function () { show(index + 1); });
		parts.play.addEventListener('click', function () { setPlaying(!playing); });
		parts.full.addEventListener('click', function () {
			if (document.fullscreenElement) {
				document.exitFullscreen();
			} else if (lb.requestFullscreen) {
				lb.requestFullscreen();
			}
		});

		// Click on the dark surround closes; click on the photo goes to the next one.
		stage.addEventListener('click', function (e) {
			if (e.target === stage) {
				close();
			} else if (e.target === parts.img) {
				show(index + 1);
			}
		});

		parts.strip.addEventListener('click', function (e) {
			var thumb = e.target.closest ? e.target.closest('button') : null;
			if (thumb) {
				show(parseInt(thumb.getAttribute('data-i'), 10));
			}
		});

		stage.addEventListener('touchstart', function (e) {
			if (e.touches.length === 1) {
				touchX = e.touches[0].clientX;
				touchY = e.touches[0].clientY;
			}
		}, { passive: true });

		stage.addEventListener('touchend', function (e) {
			if (touchX === null) {
				return;
			}
			var dx = e.changedTouches[0].clientX - touchX;
			var dy = e.changedTouches[0].clientY - touchY;
			touchX = null;
			if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) {
				show(index + (dx < 0 ? 1 : -1));
			} else if (dy > 90 && Math.abs(dy) > Math.abs(dx)) {
				close();
			}
		}, { passive: true });
	}

	function buildStrip(gallery) {
		if (stripFor === gallery) {
			return;
		}
		stripFor = gallery;
		parts.strip.innerHTML = '';
		items.forEach(function (a, i) {
			var img = a.querySelector('img');
			var thumb = document.createElement('button');
			var picture = document.createElement('img');
			thumb.type = 'button';
			thumb.setAttribute('data-i', i);
			thumb.setAttribute('aria-label', 'Photo ' + (i + 1));
			picture.loading = 'lazy';
			picture.alt = '';
			picture.src = img ? (img.currentSrc || img.src) : a.href;
			thumb.appendChild(picture);
			parts.strip.appendChild(thumb);
		});
	}

	function setPlaying(on) {
		clearInterval(playing);
		playing = on ? setInterval(function () { show(index + 1); }, 4000) : null;
		parts.play.innerHTML = ICONS[on ? 'pause' : 'play'];
		parts.play.setAttribute('aria-pressed', on ? 'true' : 'false');
		parts.play.setAttribute('aria-label', on ? 'Pause slideshow' : 'Play slideshow');
		parts.play.title = on ? 'Pause slideshow' : 'Play slideshow';
	}

	function preload(i) {
		var a = items[(i + items.length) % items.length];
		if (a) {
			new Image().src = a.href;
		}
	}

	function show(i) {
		index = (i + items.length) % items.length;
		var a = items[index];
		var thumb = a.querySelector('img');

		parts.img.classList.remove('is-loaded');
		parts.img.alt = thumb ? thumb.alt : '';
		parts.img.src = a.href;
		parts.cap.textContent = a.getAttribute('data-title') || '';
		parts.count.textContent = (index + 1) + ' / ' + items.length;
		parts.buy.style.display = (window.wbtPrints && a.getAttribute('data-id')) ? '' : 'none';

		var single = items.length < 2;
		parts.prev.style.display = single ? 'none' : '';
		parts.next.style.display = single ? 'none' : '';
		parts.play.style.display = single ? 'none' : '';
		parts.strip.style.display = single ? 'none' : '';

		slice.call(parts.strip.children).forEach(function (node, n) {
			if (n === index) {
				node.setAttribute('aria-current', 'true');
				parts.strip.scrollTo({ left: node.offsetLeft - (parts.strip.clientWidth - node.offsetWidth) / 2, behavior: 'smooth' });
			} else {
				node.removeAttribute('aria-current');
			}
		});

		if (!single) {
			preload(index + 1);
			preload(index - 1);
		}

		// Each photograph has its own address, so it can be shared.
		if (window.history && history.replaceState) {
			history.replaceState(null, '', '#photo-' + (items[index].getAttribute('data-n') || index + 1));
		}
	}

	// A long post's photographs are split into several small galleries; the
	// viewer steps through all of them as one.
	function members(gallery) {
		var set = gallery.getAttribute('data-set');
		var scope = set ? document.querySelectorAll('.wbg-gallery[data-set="' + set + '"] .wbg-item') : gallery.querySelectorAll('.wbg-item');
		return slice.call(scope);
	}

	function open(gallery, i) {
		if (!lb) {
			build();
		}
		items = members(gallery);
		buildStrip(gallery);
		lastFocus = document.activeElement;
		lb.classList.add('is-open');
		document.body.classList.add('wbg-lb-open');
		show(i);
		parts.close.focus();
	}

	function close() {
		if (!lb || !lb.classList.contains('is-open')) {
			return;
		}
		setPlaying(false);
		if (document.fullscreenElement && document.exitFullscreen) {
			document.exitFullscreen();
		}
		lb.classList.remove('is-open');
		document.body.classList.remove('wbg-lb-open');
		parts.img.removeAttribute('src');
		if (window.history && history.replaceState) {
			history.replaceState(null, '', location.pathname + location.search);
		}
		if (lastFocus && lastFocus.focus) {
			lastFocus.focus();
		}
	}

	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('.wbg-gallery .wbg-item') : null;
		if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) {
			return;
		}
		e.preventDefault();
		var gallery = a.closest('.wbg-gallery');
		open(gallery, members(gallery).indexOf(a));
	});

	document.addEventListener('keydown', function (e) {
		if (!lb || !lb.classList.contains('is-open')) {
			return;
		}
		if (e.key === 'Escape') {
			close();
		} else if (e.key === 'ArrowRight') {
			show(index + 1);
		} else if (e.key === 'ArrowLeft') {
			show(index - 1);
		} else if (e.key === ' ' && document.activeElement === document.body) {
			e.preventDefault();
			setPlaying(!playing);
		} else if (e.key === 'Tab') {
			// Keep keyboard focus inside the viewer's controls.
			var focusable = [parts.play, parts.full, parts.close, parts.prev, parts.next].filter(function (b) {
				return b.offsetParent !== null;
			});
			var at = focusable.indexOf(document.activeElement);
			var to = e.shiftKey ? at - 1 : at + 1;
			e.preventDefault();
			focusable[(to + focusable.length) % focusable.length].focus();
		}
	});

	/* ---------- Home slider ---------- */

	function slider(root) {
		var slides = Array.prototype.slice.call(root.querySelectorAll('.wbg-slide'));
		var dotsBox = root.querySelector('.wbg-dots');
		var seconds = parseFloat(root.getAttribute('data-seconds')) || 6;
		var current = 0;
		var timer = null;
		var dots = [];
		var startX = null;

		if (slides.length < 2) {
			Array.prototype.forEach.call(root.querySelectorAll('.wbg-nav, .wbg-dots'), function (n) {
				n.style.display = 'none';
			});
			return;
		}

		function load(n) {
			var img = slides[n].querySelector('img[data-src]');
			if (!img) {
				return;
			}
			if (img.getAttribute('data-srcset')) {
				img.srcset = img.getAttribute('data-srcset');
			}
			img.src = img.getAttribute('data-src');
			img.removeAttribute('data-src');
			img.removeAttribute('data-srcset');
		}

		function paint() {
			dots.forEach(function (dot, n) {
				dot.classList.toggle('is-active', n === current);
				dot.classList.toggle('is-done', n < current);
				dot.setAttribute('aria-current', n === current ? 'true' : 'false');
			});
		}

		function schedule() {
			clearTimeout(timer);
			if (document.hidden) {
				root.classList.add('is-paused');
				return;
			}
			root.classList.remove('is-paused');
			timer = setTimeout(function () {
				go(current + 1);
			}, seconds * 1000);
		}

		function go(n) {
			var next = (n + slides.length) % slides.length;
			if (next === current) {
				return;
			}
			load(next);
			slides[current].classList.remove('is-active');
			current = next;
			slides[current].classList.add('is-active');
			paint();
			load((current + 1) % slides.length);
			schedule();
		}

		slides.forEach(function (slide, n) {
			var dot = document.createElement('button');
			dot.type = 'button';
			dot.setAttribute('aria-label', 'Photograph ' + (n + 1) + ' of ' + slides.length);
			dot.addEventListener('click', function () {
				go(n);
			});
			dotsBox.appendChild(dot);
			dots.push(dot);
		});

		root.querySelector('.wbg-prev').addEventListener('click', function () { go(current - 1); });
		root.querySelector('.wbg-next').addEventListener('click', function () { go(current + 1); });

		root.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight') {
				go(current + 1);
			} else if (e.key === 'ArrowLeft') {
				go(current - 1);
			}
		});

		root.addEventListener('touchstart', function (e) {
			startX = e.touches.length === 1 ? e.touches[0].clientX : null;
		}, { passive: true });

		root.addEventListener('touchend', function (e) {
			if (startX === null) {
				return;
			}
			var dx = e.changedTouches[0].clientX - startX;
			startX = null;
			if (Math.abs(dx) > 45) {
				go(current + (dx < 0 ? 1 : -1));
			}
		}, { passive: true });

		document.addEventListener('visibilitychange', schedule);

		paint();
		load(1);
		schedule();
	}

	function start() {
		startGalleries();
		slice.call(document.querySelectorAll('.wbg-slider')).forEach(slider);

		// Arriving on a shared photograph link opens that photograph.
		var match = /^#photo-(\d+)$/.exec(location.hash);
		var gallery = document.querySelector('.wbg-gallery');
		if (match && gallery) {
			// The number is the photograph's place in the gallery's own order,
			// so a shared link still opens the same one after a shuffle.
			var want = document.querySelector('.wbg-gallery .wbg-item[data-n="' + match[1] + '"]');
			if (want) {
				gallery = want.closest('.wbg-gallery');
			}
			var all = members(gallery);
			var n = want ? all.indexOf(want) : parseInt(match[1], 10) - 1;
			if (all[n]) {
				open(gallery, n);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
