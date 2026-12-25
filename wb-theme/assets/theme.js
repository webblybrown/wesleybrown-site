/* Wesley Brown theme: header state, mobile menu, touch-friendly sub-menus. */
(function () {
	'use strict';

	var header = document.querySelector('.site-header');
	var toggle = document.querySelector('.menu-toggle');
	var nav = document.getElementById('site-nav');

	// The header is see-through over a lead photograph and solid once you scroll.
	if (header) {
		var ticking = false;
		var update = function () {
			header.classList.toggle('is-stuck', window.scrollY > 40);
			ticking = false;
		};
		window.addEventListener('scroll', function () {
			if (!ticking) {
				ticking = true;
				window.requestAnimationFrame(update);
			}
		}, { passive: true });
		update();
	}

	// Contact form: note when the visitor started writing (robots do not wait),
	// and show the result after sending.
	var form = document.querySelector('.wbt-form');
	if (form) {
		var stamp = form.querySelector('input[name="wbt_t"]');
		if (stamp) {
			stamp.value = String(Date.now());
		}
		var sent = /[?&]sent=([01])/.exec(location.search);
		if (sent) {
			var notice = document.querySelector('.wbt-notice[data-sent="' + sent[1] + '"]');
			if (notice) {
				notice.hidden = false;
			}
			if (sent[1] === '1') {
				form.hidden = true;
			}
		}
	}

	// Blog post: a line across the top that fills as you read.
	var bar = document.querySelector('.wbt-progress i');
	var post = document.querySelector('.wbt-post .entry-content');
	if (bar && post) {
		var queued = false;
		var fill = function () {
			var box = post.getBoundingClientRect();
			var span = box.height - window.innerHeight * 0.6;
			var done = span > 0 ? Math.max(0, Math.min(1, (window.innerHeight * 0.4 - box.top) / span)) : 1;
			bar.style.transform = 'scaleX(' + done.toFixed(4) + ')';
			queued = false;
		};
		window.addEventListener('scroll', function () {
			if (!queued) {
				queued = true;
				window.requestAnimationFrame(fill);
			}
		}, { passive: true });
		window.addEventListener('resize', fill);
		fill();
	}

	if (!toggle || !nav) {
		return;
	}

	function setMenu(open) {
		document.body.classList.toggle('wbt-menu-open', open);
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	toggle.addEventListener('click', function () {
		setMenu(!document.body.classList.contains('wbt-menu-open'));
	});

	// Drop-downs. A mouse opens one by pointing at it (with a moment's grace
	// when the pointer leaves, so it does not snap shut on the way down); a
	// finger opens it with a tap, and a second tap follows the link.
	var parents = Array.prototype.slice.call(nav.querySelectorAll('.menu > .menu-item-has-children'));
	var wide = window.matchMedia('(min-width: 901px)');
	var closing = null;

	function setOpen(item, open) {
		item.classList.toggle('is-open', open);
		var link = item.querySelector('a');
		if (link) {
			link.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
		if (header) {
			header.classList.toggle('has-panel', !!nav.querySelector('.has-covers.is-open'));
		}
	}

	function closeAll(except) {
		parents.forEach(function (item) {
			if (item !== except && item.classList.contains('is-open')) {
				setOpen(item, false);
			}
		});
	}

	parents.forEach(function (item) {
		var link = item.querySelector('a');
		var href = link ? (link.getAttribute('href') || '') : '';
		var real = href !== '#' && href !== '';
		if (item.querySelector('.menu-cover')) {
			item.classList.add('has-covers');
		}
		if (!link) {
			return;
		}
		link.setAttribute('aria-haspopup', 'true');
		link.setAttribute('aria-expanded', 'false');
		if (!real) {
			link.setAttribute('role', 'button');
		}

		var touched = false;
		link.addEventListener('pointerdown', function (e) { touched = e.pointerType !== 'mouse'; });
		link.addEventListener('click', function (e) {
			var open = item.classList.contains('is-open');
			if (!wide.matches) {
				if (!real) { e.preventDefault(); }
				return; // the phone menu lists everything already
			}
			if (!real) {
				e.preventDefault();
				closeAll(item);
				setOpen(item, touched ? !open : true);
			} else if (touched && !open) {
				e.preventDefault(); // first tap opens; the next one goes to the page
				closeAll(item);
				setOpen(item, true);
			}
		});

		// Keyboard: tabbing in opens it, tabbing out closes it.
		item.addEventListener('focusin', function (e) {
			var byKeys = true;
			try { byKeys = e.target.matches(':focus-visible'); } catch (err) { /* older browsers: treat as keyboard */ }
			if (byKeys && wide.matches) {
				closeAll(item);
				setOpen(item, true);
			}
		});
		item.addEventListener('focusout', function () {
			setTimeout(function () {
				if (!item.contains(document.activeElement) && !item.matches(':hover')) {
					setOpen(item, false);
				}
			}, 0);
		});

		item.addEventListener('pointerenter', function (e) {
			if (e.pointerType !== 'mouse' || !wide.matches) {
				return;
			}
			clearTimeout(closing);
			closeAll(item);
			setOpen(item, true);
		});
		item.addEventListener('pointerleave', function (e) {
			if (e.pointerType !== 'mouse' || !wide.matches) {
				return;
			}
			clearTimeout(closing);
			closing = setTimeout(function () { setOpen(item, false); }, 220);
		});
	});

	document.addEventListener('click', function (e) {
		if (!e.target.closest || !e.target.closest('.menu-item-has-children')) {
			closeAll(null);
		}
	});

	nav.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('a') : null;
		if (link && link.getAttribute('role') !== 'button') {
			setMenu(false);
		}
	});

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') {
			return;
		}
		var opened = nav.querySelector('.menu > .is-open > a');
		if (opened) {
			closeAll(null);
			opened.focus();
		}
		if (document.body.classList.contains('wbt-menu-open')) {
			setMenu(false);
			toggle.focus();
		}
	});
})();

/* Blog: choosing a category (or a page of results) swaps the list in place
   instead of loading a whole new page. Every link still works as a normal
   link if this script does not run. */
(function () {
	'use strict';

	if (!document.getElementById('wbt-blog') || !window.fetch || !window.DOMParser || !window.history || !history.pushState) {
		return;
	}

	var current = 0;

	function swap(url, push) {
		var box = document.getElementById('wbt-blog');
		var ticket = ++current;
		box.classList.add('is-loading');

		fetch(url, { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('bad reply');
				}
				return response.text();
			})
			.then(function (html) {
				if (ticket !== current) {
					return; // a newer choice has been made
				}
				var page = new DOMParser().parseFromString(html, 'text/html');
				var fresh = page.getElementById('wbt-blog');
				if (!fresh) {
					throw new Error('not a blog page');
				}

				var filter = box.querySelector('.wbt-filter');
				var scrolled = filter ? filter.scrollLeft : 0;

				box.innerHTML = fresh.innerHTML;
				document.title = page.title || document.title;
				if (push) {
					history.pushState({ wbtBlog: true }, '', url);
				}

				// Keep the row of categories where it was scrolled to, and bring the chosen one into view.
				filter = box.querySelector('.wbt-filter');
				if (filter) {
					filter.scrollLeft = scrolled;
					var chosen = filter.querySelector('[aria-current="page"]');
					if (chosen && chosen.scrollIntoView) {
						chosen.scrollIntoView({ block: 'nearest', inline: 'center' });
					}
				}

				Array.prototype.forEach.call(box.querySelectorAll('.wbt-report'), function (row, n) {
					row.style.setProperty('--n', Math.min(n, 8));
				});
				box.classList.remove('is-loading');
				box.classList.remove('is-fresh');
				void box.offsetWidth; // restart the arrival animation
				box.classList.add('is-fresh');

				var top = box.getBoundingClientRect().top + window.scrollY - 80;
				if (window.scrollY > top) {
					window.scrollTo({ top: top, behavior: 'smooth' });
				}
			})
			.catch(function () {
				window.location.href = url; // fall back to an ordinary page load
			});
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('#wbt-blog .wbt-filter a, #wbt-blog .pagination a') : null;
		if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) {
			return;
		}
		e.preventDefault();
		if (link.getAttribute('aria-current') !== 'page') {
			swap(link.href, true);
		}
	});

	window.addEventListener('popstate', function () {
		if (document.getElementById('wbt-blog')) {
			swap(window.location.href, false);
		}
	});
})();

/* Large photographs in a post: a fresh random pick from the post's set each
   time the page is opened. Without this script the first few are shown. */
(function () {
	'use strict';

	var pools = {};
	Array.prototype.forEach.call(document.querySelectorAll('script.wbt-feature-pool'), function (node) {
		try {
			pools[node.getAttribute('data-key')] = JSON.parse(node.textContent);
		} catch (e) { /* leave the photographs as they are */ }
	});

	Object.keys(pools).forEach(function (key) {
		var slots = Array.prototype.slice.call(document.querySelectorAll('.wbt-feature[data-key="' + key + '"]'));
		var pool = pools[key].slice();
		if (!slots.length || pool.length < 2) {
			return;
		}

		// Shuffle, so no photograph appears twice on the page.
		for (var i = pool.length - 1; i > 0; i--) {
			var j = Math.floor(Math.random() * (i + 1));
			var swap = pool[i];
			pool[i] = pool[j];
			pool[j] = swap;
		}

		slots.forEach(function (figure, n) {
			var photo = pool[n];
			var link = figure.querySelector('.wbg-item');
			var img = figure.querySelector('img');
			var caption = figure.querySelector('figcaption');
			if (!photo || !link || !img) {
				return;
			}
			link.href = photo.full;
			link.style.setProperty('--r', photo.r);
			if (photo.title) {
				link.setAttribute('data-title', photo.title);
			} else {
				link.removeAttribute('data-title');
			}
			img.removeAttribute('srcset');
			img.src = photo.src;
			if (photo.srcset) {
				img.srcset = photo.srcset;
			}
			img.alt = photo.alt || '';
			if (caption) {
				caption.textContent = photo.title || '';
				caption.hidden = !photo.title;
			}
		});
	});
})();

/* Motion: reveal on scroll, photos fading in as they load, the "Just added"
   line, and the home page words drifting away with the photograph. */
(function () {
	'use strict';

	var slice = Array.prototype.slice;
	var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var root = document.documentElement;

	/* ---------- "Just added" line ---------- */

	slice.call(document.querySelectorAll('.wbt-latest')).forEach(function (section) {
		var strip = section.querySelector('.wbt-strip');
		var prev = section.querySelector('.wbt-strip-prev');
		var next = section.querySelector('.wbt-strip-next');
		if (!strip) {
			return;
		}

		var drifting = !still;
		var seen = false;
		var down = null;
		var moved = 0;

		function step() {
			return Math.max(260, strip.clientWidth * 0.7);
		}

		function ends() {
			if (prev && next) {
				prev.disabled = strip.scrollLeft <= 2;
				next.disabled = strip.scrollLeft >= strip.scrollWidth - strip.clientWidth - 2;
			}
		}

		function stop() {
			drifting = false;
		}

		if (prev && next) {
			prev.addEventListener('click', function () {
				stop();
				strip.scrollBy({ left: -step(), behavior: 'smooth' });
			});
			next.addEventListener('click', function () {
				stop();
				strip.scrollBy({ left: step(), behavior: 'smooth' });
			});
		}

		strip.addEventListener('scroll', ends, { passive: true });
		['wheel', 'touchstart', 'keydown', 'focusin'].forEach(function (name) {
			strip.addEventListener(name, stop, { passive: true });
		});

		strip.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight') {
				strip.scrollBy({ left: 240, behavior: 'smooth' });
			} else if (e.key === 'ArrowLeft') {
				strip.scrollBy({ left: -240, behavior: 'smooth' });
			}
		});

		// Drag with a mouse to pull the line along.
		strip.addEventListener('mousedown', function (e) {
			if (e.button !== 0) {
				return;
			}
			stop();
			down = { x: e.pageX, left: strip.scrollLeft };
			moved = 0;
			e.preventDefault();
		});

		window.addEventListener('mousemove', function (e) {
			if (!down) {
				return;
			}
			moved = Math.abs(e.pageX - down.x);
			if (moved > 5) {
				strip.classList.add('is-dragging');
			}
			strip.scrollLeft = down.left - (e.pageX - down.x);
		});

		window.addEventListener('mouseup', function () {
			if (!down) {
				return;
			}
			down = null;
			// Let the click that follows a drag be swallowed, then tidy up.
			setTimeout(function () {
				strip.classList.remove('is-dragging');
				moved = 0;
			}, 0);
		});

		// A drag must not open the photo it started on.
		strip.addEventListener('click', function (e) {
			if (moved > 5) {
				e.preventDefault();
				e.stopPropagation();
			}
		}, true);

		// Until someone touches it, the line drifts slowly so it is clearly alive.
		if (drifting && window.IntersectionObserver) {
			new IntersectionObserver(function (entries) {
				seen = entries[0].isIntersecting;
			}).observe(strip);

			var last = 0;
			var at = strip.scrollLeft;
			var tick = function (now) {
				if (!drifting) {
					return;
				}
				if (seen && last && !strip.matches(':hover')) {
					// Kept as a running total: browsers round scroll positions to whole pixels.
					at += Math.min(40, now - last) * 0.03;
					strip.scrollLeft = at;
					if (at >= strip.scrollWidth - strip.clientWidth - 1) {
						stop();
					}
				} else {
					at = strip.scrollLeft;
				}
				last = now;
				window.requestAnimationFrame(tick);
			};
			window.requestAnimationFrame(tick);
		}

		ends();
	});

	if (still || !window.IntersectionObserver) {
		return;
	}

	root.classList.add('wbt-anim');

	/* ---------- Photos fade in as they load ---------- */

	function watch(img) {
		if (img.complete && img.naturalWidth) {
			img.classList.add('is-loaded');
			return;
		}
		var done = function () {
			img.classList.add('is-loaded');
		};
		img.addEventListener('load', done);
		img.addEventListener('error', done);
	}

	slice.call(document.querySelectorAll('.wbg-gallery .wbg-item img')).forEach(watch);

	/* ---------- Reveal on scroll ---------- */

	var groups = [
		'.wbt-section-title',
		'.wbt-section-head .wbt-link',
		'.wbt-strip-nav',
		'.wbt-strip',
		'.wbt-mosaic > .wbt-tile',
		'.wbt-reports > .wbt-report',
		'.wbt-post-nav > a',
		'.wbt-follow',
		'.wbt-footer-cta',
		'.wbt-footer-strip > *',
		'.wbt-footer-main > *',
		'.wbt-contact-form',
		'.entry-content.is-prose > *'
	];

	// Anything already marked to be revealed in the page itself is watched
	// too; otherwise it would stay invisible and leave an empty gap.
	var targets = slice.call(document.querySelectorAll(groups.join(',') + ',[data-reveal]'));

	var observer = new IntersectionObserver(function (entries) {
		entries.forEach(function (entry) {
			if (entry.isIntersecting) {
				entry.target.classList.add('is-in');
				observer.unobserve(entry.target);
			}
		});
	}, { rootMargin: '0px 0px -6% 0px', threshold: 0 });

	targets.forEach(function (node) {
		// Stagger things that sit side by side.
		var siblings = node.parentNode ? slice.call(node.parentNode.children) : [];
		var staggered = node.matches('.wbt-tile, .wbt-footer-strip > *, .wbt-footer-main > *, .wbt-post-nav > a');
		node.style.setProperty('--d', staggered ? String(siblings.indexOf(node) % 6) : '0');
		node.setAttribute('data-reveal', '');
		observer.observe(node);
	});

	/* ---------- Home page words drift away with the photograph ---------- */

	var copy = document.querySelector('.wbt-hero-home:not(.is-empty) .wbt-hero-copy');
	if (copy) {
		var waiting = false;
		var drift = function () {
			var ratio = Math.min(1, window.scrollY / (window.innerHeight * 0.75));
			copy.style.transform = 'translateY(' + Math.round(ratio * -90) + 'px)';
			copy.style.opacity = String(1 - ratio);
			waiting = false;
		};
		window.addEventListener('scroll', function () {
			if (!waiting) {
				waiting = true;
				window.requestAnimationFrame(drift);
			}
		}, { passive: true });
	}
})();

/* Photograph search in the header: results appear as you type, and open in
   the same viewer as the galleries. */
(function () {
	'use strict';

	var header = document.querySelector('.site-header');
	var toggle = document.querySelector('.site-search-toggle');
	var panel = document.getElementById('site-search');
	var conf = window.wbtSearch || {};
	if (!header || !toggle || !panel || !conf.url || !window.fetch) {
		if (toggle) { toggle.hidden = true; }
		return;
	}

	var box = panel.querySelector('input[type="search"]');
	var form = panel.querySelector('form');
	var status = panel.querySelector('.site-search-status');
	var chips = panel.querySelector('.site-search-galleries');
	var results = panel.querySelector('.site-search-results');
	var timer = null;
	var asked = 0;
	var last = '';

	function make(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) { node.className = cls; }
		if (text !== undefined) { node.textContent = text; }
		return node;
	}

	function setOpen(open) {
		panel.hidden = !open;
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		header.classList.toggle('is-searching', open);
		document.body.classList.toggle('wbt-search-open', open);
		if (open) {
			document.body.classList.remove('wbt-menu-open');
			box.focus();
			if (!box.value) {
				status.textContent = 'Type a place, a subject or a film.';
			}
		}
	}

	function show(data, query) {
		results.innerHTML = '';
		chips.innerHTML = '';
		(data.galleries || []).forEach(function (gallery) {
			var li = make('li');
			var a = make('a', '', gallery.title + ' gallery');
			a.href = gallery.url;
			a.appendChild(make('span', '', String(gallery.count)));
			li.appendChild(a);
			chips.appendChild(li);
		});
		(data.photos || []).forEach(function (photo) {
			var a = make('a', 'wbg-item');
			a.href = photo.full;
			a.setAttribute('data-id', photo.id);
			a.style.setProperty('--r', photo.r);
			var caption = [photo.title, photo.gallery].filter(Boolean).join(', ');
			if (caption) { a.setAttribute('data-title', caption); }
			var img = make('img');
			img.src = photo.thumb;
			img.alt = photo.alt || '';
			img.loading = 'lazy';
			img.decoding = 'async';
			a.appendChild(img);
			if (photo.title || photo.gallery) {
				var cap = make('span', 'site-search-cap');
				if (photo.title) { cap.appendChild(make('b', '', photo.title)); }
				if (photo.gallery) { cap.appendChild(make('i', '', photo.gallery)); }
				a.appendChild(cap);
			}
			results.appendChild(a);
		});
		var n = (data.photos || []).length;
		status.textContent = n
			? (data.more ? 'The newest ' + n + ' photographs' : n + ' photograph' + (n === 1 ? '' : 's')) + ' for “' + query + '”' + (data.more ? '. Add a word to narrow it down.' : '.')
			: ((data.galleries || []).length ? 'No single photograph matches “' + query + '”, but a gallery does.' : 'Nothing found for “' + query + '”. Try one word, such as a place.');
	}

	function search() {
		var query = box.value.trim().replace(/\s+/g, ' ');
		if (query === last) {
			return;
		}
		last = query;
		if (query.length < 2) {
			asked += 1; // any answer on its way is out of date
			results.innerHTML = '';
			chips.innerHTML = '';
			status.textContent = 'Type a place, a subject or a film.';
			panel.classList.remove('is-busy');
			return;
		}
		var mine = ++asked;
		panel.classList.add('is-busy');
		status.textContent = 'Searching…';
		fetch(conf.url + (conf.url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(query), { credentials: 'same-origin' })
			.then(function (reply) {
				if (!reply.ok) { throw new Error('bad reply'); }
				return reply.json();
			})
			.then(function (data) {
				if (mine !== asked) {
					return; // a newer search has been made since
				}
				panel.classList.remove('is-busy');
				show(data, query);
			})
			.catch(function () {
				if (mine !== asked) {
					return;
				}
				panel.classList.remove('is-busy');
				last = '';
				status.textContent = 'The search could not be reached. Check your connection and try again.';
			});
	}

	toggle.addEventListener('click', function () { setOpen(panel.hidden); });
	panel.querySelector('.site-search-close').addEventListener('click', function () {
		setOpen(false);
		toggle.focus();
	});
	box.addEventListener('input', function () {
		clearTimeout(timer);
		timer = setTimeout(search, 240);
	});
	// Enter searches at once and stays here, rather than leaving for another page.
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		clearTimeout(timer);
		search();
		box.blur();
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && !panel.hidden && !document.body.classList.contains('wbg-lb-open')) {
			setOpen(false);
			toggle.focus();
		}
	}, true); // before the viewer's own Escape, so one press closes one thing
	// Opening the menu closes the search.
	var menuToggle = document.querySelector('.menu-toggle');
	if (menuToggle) {
		menuToggle.addEventListener('click', function () { if (!panel.hidden) { setOpen(false); } });
	}
})();

/* Sharing a post: Facebook's own share window, the device's share sheet,
   or the link copied. */
(function () {
	'use strict';

	Array.prototype.forEach.call(document.querySelectorAll('.wbt-share'), function (box) {
		var url = box.getAttribute('data-url');
		var title = box.getAttribute('data-title') || document.title;
		var fb = box.querySelector('.wbt-share-fb');
		var more = box.querySelector('.wbt-share-more');
		var copy = box.querySelector('.wbt-share-copy');

		// On a computer Facebook opens in a small window, not a new tab.
		if (fb && window.matchMedia('(min-width: 901px) and (hover: hover)').matches) {
			fb.addEventListener('click', function (e) {
				var w = window.open(fb.href, 'wbt-share', 'width=640,height=640,noopener');
				if (w) {
					e.preventDefault();
				}
			});
		}
		if (more && navigator.share) {
			more.hidden = false;
			more.addEventListener('click', function () {
				navigator.share({ title: title, url: url }).catch(function () { /* closed without sharing */ });
			});
		}
		if (copy) {
			copy.addEventListener('click', function () {
				var done = function () {
					var was = copy.textContent;
					copy.textContent = 'Link copied';
					setTimeout(function () { copy.textContent = was; }, 1800);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(url).then(done).catch(function () { window.prompt('Copy this link', url); });
				} else {
					window.prompt('Copy this link', url);
				}
			});
		}
	});
})();
