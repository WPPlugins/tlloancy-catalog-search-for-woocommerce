(function () {
	"use strict";

	var cfg = window.cdLiteSearch || {};
	var roots = document.querySelectorAll(".tllocs-search");
	if (!roots.length) {
		return;
	}

	var openRoot = null;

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
		btn.setAttribute("aria-controls", panelId);

		var layer = document.createElement("div");
		layer.className = "tllocs-search-layer";
		layer.hidden = true;
		layer.setAttribute("data-tllocs-search-dismiss", "1");

		var panel = document.createElement("div");
		panel.className = "tllocs-search-panel";
		panel.id = panelId;

		var shop = cfg.shop || "/";
		var closeLabel = cfg.i18n && cfg.i18n.close ? cfg.i18n.close : "Close search";
		var openLabel = cfg.i18n && cfg.i18n.open ? cfg.i18n.open : "Search";

		var form = document.createElement("form");
		form.className = "tllocs-search-panel__row";
		form.action = shop;
		form.method = "get";

		var label = document.createElement("label");
		label.className = "screen-reader-text";
		label.setAttribute("for", inputId);
		label.textContent = openLabel;

		var input = document.createElement("input");
		input.id = inputId;
		input.className = "tllocs-search-panel__input";
		input.type = "search";
		input.name = "s";
		input.autocomplete = "off";
		input.setAttribute("enterkeyhint", "search");

		var closeBtn = document.createElement("button");
		closeBtn.type = "button";
		closeBtn.className = "tllocs-search-panel__close";
		closeBtn.setAttribute("aria-label", closeLabel);
		closeBtn.innerHTML =
			'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
			'<path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>' +
			"</svg>";

		form.appendChild(label);
		form.appendChild(input);
		form.appendChild(closeBtn);

		var list = document.createElement("ul");
		list.className = "tllocs-search-panel__list";
		list.hidden = true;

		var empty = document.createElement("p");
		empty.className = "tllocs-search-panel__empty";
		empty.hidden = true;

		panel.appendChild(form);
		panel.appendChild(list);
		panel.appendChild(empty);
		layer.appendChild(panel);
		document.body.appendChild(layer);

		var timer = 0;
		var emptyTimer = 0;
		var lastQ = "";
		var lastCount = -1;
		var overlay = cfg.mode !== "popover";

		if (overlay) {
			layer.classList.add("tllocs-search-layer--overlay");
		}

		input.placeholder = cfg.i18n && cfg.i18n.placeholder ? cfg.i18n.placeholder : "";
		empty.textContent = cfg.i18n && cfg.i18n.empty ? cfg.i18n.empty : "";
		btn.setAttribute("aria-label", openLabel);
		panel.setAttribute("role", "dialog");
		panel.setAttribute("aria-modal", overlay ? "true" : "false");
		panel.setAttribute("aria-label", openLabel);
		list.setAttribute("aria-live", "polite");
		empty.setAttribute("aria-live", "polite");

		function placePanel() {
			if (overlay) {
				panel.style.left = "";
				panel.style.top = "";
				panel.style.transform = "";
				panel.style.width = "";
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

		function close() {
			layer.hidden = true;
			root.classList.remove("is-open");
			btn.setAttribute("aria-expanded", "false");
			document.documentElement.classList.remove("tllocs-search-overlay", "tllocs-search-lock");
			list.hidden = true;
			empty.hidden = true;
			input.value = "";
			if (openRoot === root) {
				openRoot = null;
			}
		}

		function open() {
			if (openRoot && openRoot !== root && typeof openRoot.cdSearchClose === "function") {
				openRoot.cdSearchClose();
			}
			layer.hidden = false;
			root.classList.add("is-open");
			btn.setAttribute("aria-expanded", "true");
			if (overlay) {
				document.documentElement.classList.add("tllocs-search-overlay", "tllocs-search-lock");
			}
			placePanel();
			input.focus();
			openRoot = root;
		}

		root.cdSearchClose = close;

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
			if (prev.q === q && now - (prev.t || 0) < 30000 && prev.kind === kind) {
				return;
			}
			if (prev.q === q && now - (prev.t || 0) < 30000 && kind !== "click") {
				return;
			}
			sessionStorage.setItem("tllocs_commit", JSON.stringify({ q: q, t: now, kind: kind }));
			var headers = { "Content-Type": "application/json" };
			if (cfg.nonce) {
				headers["X-WP-Nonce"] = cfg.nonce;
			}
			fetch(cfg.stat, {
				method: "POST",
				credentials: "same-origin",
				headers: headers,
				body: JSON.stringify({ q: q, kind: kind }),
			});
		}

		function render(items) {
			list.replaceChildren();
			lastCount = items.length;
			if (!items.length) {
				list.hidden = true;
				empty.hidden = false;
				return;
			}
			empty.hidden = true;
			list.hidden = false;
			items.forEach(function (item) {
				var href = safeUrl(item.u);
				if (!href) {
					return;
				}
				var li = document.createElement("li");
				var a = document.createElement("a");
				a.className = "tllocs-search-hit";
				a.href = href;

				var thumb = document.createElement("span");
				thumb.className = "tllocs-search-hit__img";
				var src = safeUrl(item.i);
				if (src) {
					var image = document.createElement("img");
					image.src = src;
					image.alt = "";
					image.width = 56;
					image.height = 56;
					image.decoding = "async";
					image.addEventListener("error", function () {
						image.remove();
					});
					thumb.appendChild(image);
				}

				var body = document.createElement("span");
				body.className = "tllocs-search-hit__body";
				var title = document.createElement("span");
				title.className = "tllocs-search-hit__title";
				title.textContent = item.t || "";
				body.appendChild(title);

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
					commit("click", lastQ);
				});
				li.appendChild(a);
				list.appendChild(li);
			});
			if (!list.children.length) {
				list.hidden = true;
				empty.hidden = false;
			}
		}

		function query(q) {
			clearTimeout(emptyTimer);
			lastQ = q;
			if (!q || q.length < 2) {
				list.hidden = true;
				empty.hidden = true;
				lastCount = -1;
				return;
			}
			fetch(cfg.rest + "?q=" + encodeURIComponent(q))
				.then(function (r) {
					return r.json();
				})
				.then(function (data) {
					var items = Array.isArray(data) ? data : [];
					render(items);
					placePanel();
					if (!items.length) {
						emptyTimer = setTimeout(function () {
							if (lastQ === q) {
								commit("empty", q);
							}
						}, 600);
					}
				})
				.catch(function () {
					render([]);
				});
		}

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
		window.addEventListener(
			"scroll",
			function () {
				if (root.classList.contains("is-open")) {
					placePanel();
				}
			},
			true
		);

		document.addEventListener("keydown", function (e) {
			if (!root.classList.contains("is-open")) {
				return;
			}
			if (e.key === "Escape") {
				close();
				btn.focus();
				return;
			}
			if (e.key !== "Tab" || !overlay) {
				return;
			}
			var nodes = panel.querySelectorAll("input, a, button");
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
			timer = setTimeout(function () {
				query(input.value.trim());
			}, 120);
		});

		form.addEventListener("submit", function (e) {
			e.preventDefault();
			var q = input.value.trim();
			if (!q) {
				return;
			}
			commit("submit", q);
			query(q);
		});
	}

	roots.forEach(function (root, index) {
		init(root, index + 1);
	});
})();
