(function () {
	"use strict";

	var cfg = window.tllocsSearch || {};
	var roots = document.querySelectorAll(".tllocs-search");
	if (!roots.length) {
		return;
	}

	var i18n = cfg.i18n || {};
	var openRoot = null;
	var RECENT_KEY = "tllocs_recent";
	var RECENT_MAX = 5;
	var prefetched = {};

	function t(key, fallback) {
		return i18n[key] ? i18n[key] : fallback;
	}

	function safeUrl(u) {
		if (!u) {
			return "";
		}
		try {
			var url = new URL(u, window.location.origin);
			if (url.protocol !== "http:" && url.protocol !== "https:") {
				return "";
			}
			return url.href;
		} catch (err) {
			return "";
		}
	}

	function resultsUrl(q) {
		var base = safeUrl(cfg.results) || window.location.origin + "/";
		try {
			var url = new URL(base);
			url.searchParams.set("s", q);
			url.searchParams.set("post_type", "product");
			return url.href;
		} catch (err) {
			return base;
		}
	}

	function fold(s) {
		s = String(s || "").toLowerCase();
		try {
			s = s.normalize("NFD").replace(/[\u0300-\u036f]/g, "");
		} catch (err) {
			// Older engines: compare without folding accents.
		}
		return s;
	}

	function tokensOf(q) {
		return fold(q)
			.split(/[^\p{L}\p{N}]+/u)
			.filter(function (w) {
				return w.length >= 2;
			});
	}

	/* Bold the typed prefixes inside a title, text nodes only. */
	function highlight(target, text, tokens) {
		target.replaceChildren();
		text = String(text || "");
		if (!tokens.length) {
			target.textContent = text;
			return;
		}
		var folded = fold(text);
		if (folded.length !== text.length) {
			target.textContent = text;
			return;
		}
		var ranges = [];
		var re = /[\p{L}\p{N}]+/gu;
		var m;
		while ((m = re.exec(folded)) !== null) {
			var word = m[0];
			for (var i = 0; i < tokens.length; i++) {
				if (word.indexOf(tokens[i]) === 0) {
					ranges.push([m.index, m.index + tokens[i].length]);
					break;
				}
			}
		}
		if (!ranges.length) {
			target.textContent = text;
			return;
		}
		var cursor = 0;
		ranges.forEach(function (r) {
			if (r[0] > cursor) {
				target.appendChild(document.createTextNode(text.slice(cursor, r[0])));
			}
			var mark = document.createElement("mark");
			mark.textContent = text.slice(r[0], r[1]);
			target.appendChild(mark);
			cursor = r[1];
		});
		if (cursor < text.length) {
			target.appendChild(document.createTextNode(text.slice(cursor)));
		}
	}

	function readRecent() {
		if (!cfg.recent) {
			return [];
		}
		try {
			var list = JSON.parse(localStorage.getItem(RECENT_KEY) || "[]");
			return Array.isArray(list) ? list.filter(function (s) { return typeof s === "string" && s; }).slice(0, RECENT_MAX) : [];
		} catch (err) {
			return [];
		}
	}

	function pushRecent(q) {
		if (!cfg.recent) {
			return;
		}
		q = String(q || "").trim();
		if (q.length < 2) {
			return;
		}
		var list = readRecent().filter(function (s) {
			return fold(s) !== fold(q);
		});
		list.unshift(q);
		try {
			localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
		} catch (err) {
			// Storage full or blocked: nothing to keep.
		}
	}

	function clearRecent() {
		try {
			localStorage.removeItem(RECENT_KEY);
		} catch (err) {
			// Nothing to clear.
		}
	}

	function prefetch(href) {
		if (!href || prefetched[href] || !("HTMLLinkElement" in window)) {
			return;
		}
		prefetched[href] = true;
		var link = document.createElement("link");
		link.rel = "prefetch";
		link.href = href;
		link.as = "document";
		document.head.appendChild(link);
	}

	function isFiltersGroup(el, root) {
		if (!el || el === root) {
			return false;
		}
		if (el.querySelector(".wp-block-post, .wc-block-product, ul.products, .wp-block-woocommerce-product-collection, .wp-block-query")) {
			return false;
		}
		return el.querySelectorAll("a").length >= 2;
	}

	function findPills(root) {
		var named = document.querySelector("ul.editors, ol.editors, .shop-cats, .cd-shop-pills");
		if (named && isFiltersGroup(named, root)) {
			return named;
		}
		var node = root;
		var i;
		for (i = 0; i < 5 && node && node !== document.body; i++) {
			if (isFiltersGroup(node.previousElementSibling, root)) {
				return node.previousElementSibling;
			}
			node = node.parentElement;
		}
		return null;
	}

	function attachToFilters(root) {
		if (!root.classList.contains("tllocs-search--horizontal") || root.closest(".tllocs-search-filters")) {
			return;
		}
		var pills = findPills(root);
		if (!pills || !pills.parentNode) {
			return;
		}
		var wrap = document.createElement("div");
		wrap.className = "tllocs-search-filters";
		pills.parentNode.insertBefore(wrap, pills);
		wrap.appendChild(pills);
		wrap.appendChild(root);
	}

	function init(root, index) {
		attachToFilters(root);

		var btn = root.querySelector(".tllocs-search__btn");
		if (!btn) {
			return;
		}

		var panelId = btn.getAttribute("aria-controls") || "tllocs-search-panel-" + index;
		var inputId = "tllocs-search-input-" + index;
		var listId = "tllocs-search-list-" + index;
		btn.setAttribute("aria-controls", panelId);

		var overlay = cfg.mode !== "popover";

		var layer = document.createElement("div");
		layer.className = "tllocs-search-layer" + (overlay ? " tllocs-search-layer--overlay" : "");
		layer.hidden = true;

		var panel = document.createElement("div");
		panel.className = "tllocs-search-panel";
		panel.id = panelId;
		panel.setAttribute("role", "dialog");
		panel.setAttribute("aria-modal", overlay ? "true" : "false");
		panel.setAttribute("aria-label", t("open", "Search"));

		var form = document.createElement("form");
		form.className = "tllocs-search-panel__row";
		form.action = safeUrl(cfg.results) || "/";
		form.method = "get";
		form.setAttribute("role", "search");

		var typeField = document.createElement("input");
		typeField.type = "hidden";
		typeField.name = "post_type";
		typeField.value = "product";

		var label = document.createElement("label");
		label.className = "screen-reader-text";
		label.setAttribute("for", inputId);
		label.textContent = t("open", "Search");

		var input = document.createElement("input");
		input.id = inputId;
		input.className = "tllocs-search-panel__input";
		input.type = "search";
		input.name = "s";
		input.autocomplete = "off";
		input.spellcheck = false;
		input.placeholder = t("placeholder", "");
		input.setAttribute("enterkeyhint", "search");
		input.setAttribute("role", "combobox");
		input.setAttribute("aria-autocomplete", "list");
		input.setAttribute("aria-expanded", "false");
		input.setAttribute("aria-controls", listId);

		var closeBtn = document.createElement("button");
		closeBtn.type = "button";
		closeBtn.className = "tllocs-search-panel__close";
		closeBtn.setAttribute("aria-label", t("close", "Close search"));
		closeBtn.innerHTML =
			'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
			'<path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>' +
			"</svg>";

		form.appendChild(typeField);
		form.appendChild(label);
		form.appendChild(input);
		form.appendChild(closeBtn);

		var box = document.createElement("div");
		box.className = "tllocs-search-panel__box";
		box.hidden = true;

		var note = document.createElement("p");
		note.className = "tllocs-search-panel__note";
		note.hidden = true;

		var list = document.createElement("ul");
		list.className = "tllocs-search-panel__list";
		list.id = listId;
		list.setAttribute("role", "listbox");
		list.setAttribute("aria-label", t("results", "Products"));
		list.hidden = true;

		var more = document.createElement("a");
		more.className = "tllocs-search-panel__more";
		more.hidden = true;

		var empty = document.createElement("p");
		empty.className = "tllocs-search-panel__empty";
		empty.textContent = t("empty", "");
		empty.hidden = true;

		var recentWrap = document.createElement("div");
		recentWrap.className = "tllocs-search-panel__recent";
		recentWrap.hidden = true;

		var status = document.createElement("div");
		status.className = "screen-reader-text";
		status.setAttribute("aria-live", "polite");

		box.appendChild(note);
		box.appendChild(list);
		box.appendChild(more);
		box.appendChild(empty);
		box.appendChild(recentWrap);
		panel.appendChild(form);
		panel.appendChild(box);
		panel.appendChild(status);
		layer.appendChild(panel);
		document.body.appendChild(layer);

		btn.setAttribute("aria-label", t("open", "Search"));

		var timer = 0;
		var emptyTimer = 0;
		var lastQ = "";
		var seq = 0;
		var controller = null;
		var active = -1;
		var options = [];

		/* ------------------------------------------------------------ geometry */

		function placePanel() {
			var vv = window.visualViewport;
			if (overlay) {
				panel.style.left = "";
				panel.style.top = "";
				panel.style.width = "";
				layer.style.height = vv ? vv.height + "px" : "";
				layer.style.top = vv ? vv.offsetTop + "px" : "";
				if (vv) {
					layer.style.setProperty("--tllocs-vh", vv.height + "px");
				}
				return;
			}
			var r = btn.getBoundingClientRect();
			var w = Math.min(440, window.innerWidth - 32);
			var left = r.right - w;
			if (left < 16) {
				left = 16;
			}
			if (left + w > window.innerWidth - 16) {
				left = window.innerWidth - w - 16;
			}
			panel.style.width = w + "px";
			panel.style.left = left + "px";
			panel.style.top = r.bottom + 8 + "px";
		}

		/* --------------------------------------------------------------- state */

		function setActive(i) {
			if (active >= 0 && options[active]) {
				options[active].classList.remove("is-active");
				options[active].removeAttribute("aria-selected");
			}
			active = i;
			if (active >= 0 && options[active]) {
				options[active].classList.add("is-active");
				options[active].setAttribute("aria-selected", "true");
				input.setAttribute("aria-activedescendant", options[active].id);
				if (typeof options[active].scrollIntoView === "function") {
					options[active].scrollIntoView({ block: "nearest" });
				}
				var a = options[active].querySelector("a");
				if (a) {
					prefetch(a.href);
				}
			} else {
				input.removeAttribute("aria-activedescendant");
			}
		}

		function showBox() {
			var any = !note.hidden || !list.hidden || !more.hidden || !empty.hidden || !recentWrap.hidden;
			box.hidden = !any;
			input.setAttribute("aria-expanded", list.hidden ? "false" : "true");
		}

		function reset() {
			setActive(-1);
			options = [];
			list.replaceChildren();
			list.hidden = true;
			note.hidden = true;
			more.hidden = true;
			empty.hidden = true;
			recentWrap.hidden = true;
			showBox();
		}

		function close() {
			if (controller) {
				controller.abort();
				controller = null;
			}
			clearTimeout(timer);
			clearTimeout(emptyTimer);
			layer.hidden = true;
			layer.style.height = "";
			layer.style.top = "";
			root.classList.remove("is-open");
			btn.setAttribute("aria-expanded", "false");
			document.documentElement.classList.remove("tllocs-search-overlay", "tllocs-search-lock");
			input.value = "";
			lastQ = "";
			reset();
			if (openRoot === root) {
				openRoot = null;
			}
		}

		function open() {
			if (openRoot && openRoot !== root && typeof openRoot.tllocsClose === "function") {
				openRoot.tllocsClose();
			}
			layer.hidden = false;
			root.classList.add("is-open");
			btn.setAttribute("aria-expanded", "true");
			if (overlay) {
				document.documentElement.classList.add("tllocs-search-overlay", "tllocs-search-lock");
			}
			placePanel();
			renderRecent();
			input.focus();
			openRoot = root;
		}

		root.tllocsClose = close;

		/* --------------------------------------------------------------- stats */

		function commit(kind, q) {
			if (!cfg.stats || !cfg.stat) {
				return;
			}
			q = (q || "").trim();
			if (q.length < 2) {
				return;
			}
			var now = Date.now();
			var prev = {};
			try {
				prev = JSON.parse(sessionStorage.getItem("tllocs_commit") || "{}");
			} catch (err) {
				prev = {};
			}
			if (prev.q === q && now - (prev.t || 0) < 30000 && (prev.kind === kind || kind !== "click")) {
				return;
			}
			try {
				sessionStorage.setItem("tllocs_commit", JSON.stringify({ q: q, t: now, kind: kind }));
			} catch (err) {
				// Session storage unavailable: still send once.
			}
			var headers = { "Content-Type": "application/json" };
			if (cfg.nonce) {
				headers["X-WP-Nonce"] = cfg.nonce;
			}
			try {
				fetch(cfg.stat, {
					method: "POST",
					credentials: "same-origin",
					keepalive: true,
					headers: headers,
					body: JSON.stringify({ q: q, kind: kind }),
				}).catch(function () {});
			} catch (err) {
				// Blocked fetch: statistics are best effort.
			}
		}

		/* -------------------------------------------------------------- render */

		function renderRecent() {
			recentWrap.replaceChildren();
			recentWrap.hidden = true;
			if (input.value.trim() !== "") {
				showBox();
				return;
			}
			var items = readRecent();
			if (!items.length) {
				showBox();
				return;
			}
			var head = document.createElement("div");
			head.className = "tllocs-search-panel__recent-head";
			var title = document.createElement("span");
			title.textContent = t("recent", "Recent searches");
			var clear = document.createElement("button");
			clear.type = "button";
			clear.className = "tllocs-search-panel__recent-clear";
			clear.textContent = t("clear", "Clear");
			clear.addEventListener("click", function () {
				clearRecent();
				renderRecent();
				input.focus();
			});
			head.appendChild(title);
			head.appendChild(clear);

			var ul = document.createElement("ul");
			items.forEach(function (q) {
				var li = document.createElement("li");
				var b = document.createElement("button");
				b.type = "button";
				b.className = "tllocs-search-panel__recent-item";
				b.textContent = q;
				b.addEventListener("click", function () {
					input.value = q;
					input.focus();
					query(q);
				});
				li.appendChild(b);
				ul.appendChild(li);
			});
			recentWrap.appendChild(head);
			recentWrap.appendChild(ul);
			recentWrap.hidden = false;
			showBox();
		}

		function render(data, q) {
			var items = data && Array.isArray(data.items) ? data.items : [];
			var total = data && typeof data.total === "number" ? data.total : items.length;
			var corrected = data && typeof data.q === "string" && data.q ? data.q : "";
			var tokens = tokensOf(corrected || q);

			setActive(-1);
			options = [];
			list.replaceChildren();
			recentWrap.hidden = true;

			if (corrected) {
				note.textContent = t("showing", "Results for “%s”").replace("%s", corrected);
				note.hidden = false;
			} else {
				note.hidden = true;
			}

			if (!items.length) {
				list.hidden = true;
				more.hidden = true;
				empty.hidden = false;
				status.textContent = t("empty", "");
				showBox();
				return;
			}

			empty.hidden = true;
			items.forEach(function (item, i) {
				var href = safeUrl(item.u);
				if (!href) {
					return;
				}
				var li = document.createElement("li");
				li.id = listId + "-" + i;
				li.setAttribute("role", "option");

				var a = document.createElement("a");
				a.className = "tllocs-search-hit";
				a.href = href;
				a.tabIndex = -1;

				var thumb = document.createElement("span");
				thumb.className = "tllocs-search-hit__img";
				var src = safeUrl(item.i);
				if (src) {
					var image = document.createElement("img");
					image.src = src;
					image.alt = "";
					image.width = 56;
					image.height = 56;
					image.loading = "lazy";
					image.decoding = "async";
					image.addEventListener("error", function () {
						image.remove();
					});
					thumb.appendChild(image);
				}

				var body = document.createElement("span");
				body.className = "tllocs-search-hit__body";

				var text = document.createElement("span");
				text.className = "tllocs-search-hit__text";

				var title = document.createElement("span");
				title.className = "tllocs-search-hit__title";
				highlight(title, item.t || "", tokens);
				text.appendChild(title);

				var metaParts = [];
				if (item.k) {
					metaParts.push(item.k);
				}
				if (item.c) {
					metaParts.push(item.c);
				}
				if (metaParts.length) {
					var meta = document.createElement("span");
					meta.className = "tllocs-search-hit__meta";
					metaParts.forEach(function (part, j) {
						var s = document.createElement("span");
						if (j === 0 && item.k) {
							highlight(s, part, tokens);
						} else {
							s.textContent = part;
						}
						meta.appendChild(s);
					});
					text.appendChild(meta);
				}
				body.appendChild(text);

				if (item.p) {
					var price = document.createElement("span");
					price.className = "tllocs-search-hit__price";
					if (item.r) {
						var was = document.createElement("s");
						was.textContent = item.r;
						price.appendChild(was);
					}
					var now = document.createElement("span");
					now.textContent = item.p;
					price.appendChild(now);
					body.appendChild(price);
				}

				a.appendChild(thumb);
				a.appendChild(body);
				a.addEventListener("click", function () {
					pushRecent(corrected || q);
					commit("click", q);
				});
				a.addEventListener("mouseenter", function () {
					prefetch(href);
					setActive(options.indexOf(li));
				});
				li.appendChild(a);
				list.appendChild(li);
				options.push(li);
			});

			list.hidden = !options.length;
			empty.hidden = !!options.length;

			if (total > options.length) {
				more.href = resultsUrl(corrected || q);
				more.textContent = t("all", "See all %d results").replace("%d", String(total));
				more.hidden = false;
			} else {
				more.hidden = true;
			}

			status.textContent = options.length ? String(total) + " " + t("results", "Products") : t("empty", "");
			showBox();
		}

		/* --------------------------------------------------------------- fetch */

		function query(q) {
			clearTimeout(emptyTimer);
			lastQ = q;
			if (!q || q.length < 2) {
				if (controller) {
					controller.abort();
					controller = null;
				}
				reset();
				renderRecent();
				return;
			}
			if (controller) {
				controller.abort();
			}
			controller = typeof AbortController === "function" ? new AbortController() : null;
			var mine = ++seq;
			panel.setAttribute("aria-busy", "true");
			fetch(cfg.rest + "?q=" + encodeURIComponent(q), controller ? { signal: controller.signal } : undefined)
				.then(function (r) {
					return r.json();
				})
				.then(function (data) {
					if (mine !== seq) {
						return;
					}
					panel.removeAttribute("aria-busy");
					var norm = Array.isArray(data) ? { items: data, total: data.length, q: null } : data || {};
					render(norm, q);
					placePanel();
					if (!norm.items || !norm.items.length) {
						emptyTimer = setTimeout(function () {
							if (lastQ === q) {
								commit("empty", q);
							}
						}, 600);
					}
				})
				.catch(function (err) {
					if (err && err.name === "AbortError") {
						return;
					}
					if (mine !== seq) {
						return;
					}
					panel.removeAttribute("aria-busy");
					render({ items: [], total: 0, q: null }, q);
				});
		}

		/* -------------------------------------------------------------- events */

		btn.addEventListener("click", function () {
			if (root.classList.contains("is-open")) {
				close();
			} else {
				open();
			}
		});

		closeBtn.addEventListener("click", function () {
			close();
			btn.focus();
		});

		panel.addEventListener("click", function (e) {
			e.stopPropagation();
		});
		layer.addEventListener("click", close);

		window.addEventListener("resize", function () {
			if (root.classList.contains("is-open")) {
				placePanel();
			}
		});
		if (window.visualViewport) {
			window.visualViewport.addEventListener("resize", function () {
				if (root.classList.contains("is-open")) {
					placePanel();
				}
			});
		}
		window.addEventListener(
			"scroll",
			function () {
				if (root.classList.contains("is-open") && !overlay) {
					placePanel();
				}
			},
			true
		);

		input.addEventListener("keydown", function (e) {
			if (e.key === "ArrowDown" || e.key === "ArrowUp") {
				if (!options.length) {
					return;
				}
				e.preventDefault();
				var next = e.key === "ArrowDown" ? active + 1 : active - 1;
				if (next >= options.length) {
					next = 0;
				}
				if (next < 0) {
					next = options.length - 1;
				}
				setActive(next);
				return;
			}
			if (e.key === "Home" && options.length && active >= 0) {
				e.preventDefault();
				setActive(0);
				return;
			}
			if (e.key === "End" && options.length && active >= 0) {
				e.preventDefault();
				setActive(options.length - 1);
				return;
			}
			if (e.key === "Enter" && active >= 0 && options[active]) {
				var a = options[active].querySelector("a");
				if (a) {
					e.preventDefault();
					a.click();
				}
			}
		});

		document.addEventListener("keydown", function (e) {
			if (!root.classList.contains("is-open")) {
				return;
			}
			if (e.key === "Escape") {
				e.preventDefault();
				close();
				btn.focus();
				return;
			}
			if (e.key !== "Tab" || !overlay) {
				return;
			}
			var nodes = panel.querySelectorAll("input, a:not([tabindex='-1']), button");
			if (!nodes.length) {
				return;
			}
			var first = nodes[0];
			var last = nodes[nodes.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		});

		input.addEventListener("input", function () {
			clearTimeout(timer);
			var v = input.value.trim();
			if (v.length < 2) {
				query(v);
				return;
			}
			timer = setTimeout(function () {
				query(v);
			}, 120);
		});

		input.addEventListener("focus", function () {
			if (input.value.trim() === "") {
				renderRecent();
			}
		});

		/* Enter goes to the results page: let the browser submit. */
		form.addEventListener("submit", function (e) {
			var q = input.value.trim();
			if (!q) {
				e.preventDefault();
				return;
			}
			pushRecent(q);
			commit("submit", q);
		});
	}

	roots.forEach(function (root, index) {
		init(root, index + 1);
	});
})();
