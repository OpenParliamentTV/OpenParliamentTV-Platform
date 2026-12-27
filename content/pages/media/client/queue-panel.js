/**
 * Queue panel for the media player.
 *
 * Renders the queue player.js assembled (the current search's results or a
 * stored playlist) as a list of speech cards in a panel beside the player, and
 * keeps the "{n} of {m}" position indicator in sync.
 *
 * The panel is closed until asked for, opened by the toggle among the controls
 * of the header and closed there or by its own button. On a wide screen it is a
 * column at the right edge. On a phone, where those controls are a bar along the
 * bottom edge, it is a sheet that rises from behind that bar.
 *
 * The cards themselves are the platform's shared `.resultItem`, built through
 * OptvMediaItem (content/client/js/media-item.js), so a queued speech looks
 * exactly like the same speech in the search results.
 *
 * The queue arrives as an ordered id list — up to ten thousand of them — so rows
 * are created empty and their display metadata is fetched a page at a time, only
 * for rows that actually scroll into view. Relies on the globals player.js
 * exposes (resultList, currentMediaID, currentQueueIndex, updateQuery) plus
 * `config` and `localizedLabels`.
 */
(function () {
	"use strict";

	var CHUNK_SIZE = 50,   // metadata fetched per API page
		ROW_BATCH = 100;   // rows added to the DOM per batch

	var labels = (typeof localizedLabels !== "undefined" && localizedLabels) ? localizedLabels : {};
	function t(key, fallback) { return labels[key] || fallback || key; }

	var panel = document.getElementById("queuePanel");
	if (!panel) { return; }

	// The width below which the panel is the sheet (player.css).
	var phone = window.matchMedia("(max-width: 767.98px)");

	var listEl = null,
		observer = null,
		renderedCount = 0,
		// A resolved playlist arrives complete — display metadata and segments
		// included — so there is nothing to page in afterwards.
		metadataIncluded = false,
		requestedChunks = {},
		loadedChunks = {},
		rowsById = {};

	// ---- helpers --------------------------------------------------------------

	/** The current search params, which the queue rows must keep carrying. */
	function searchParams() {
		return (typeof removeQuoteParamsFromURL === "function")
			? removeQuoteParamsFromURL(window.location.search.toString())
			: window.location.search.toString();
	}

	// ---- rendering ------------------------------------------------------------

	function buildShell() {
		panel.innerHTML = "";
		panel.hidden = false;

		var header = document.createElement("div");
		header.className = "queuePanelHeader";

		var icon = document.createElement("span");
		icon.className = "icon-list-numbered";
		header.appendChild(icon);

		var title = document.createElement("span");
		title.className = "queuePanelTitle";
		if (queuePlaylist && queuePlaylist.title) {
			// A stored playlist names itself; a search queue is just "Queue".
			var link = document.createElement("a");
			link.href = config.dir.root + "/playlist/" + queuePlaylist.token;
			link.textContent = queuePlaylist.title;
			title.appendChild(link);
		} else {
			title.textContent = t("queuePanelTitle", "Queue");
		}
		header.appendChild(title);

		var count = document.createElement("span");
		count.className = "queuePanelCount";
		header.appendChild(count);

		var toggle = document.createElement("button");
		toggle.type = "button";
		toggle.className = "queuePanelToggle btn btn-sm";
		toggle.setAttribute("aria-controls", "queuePanelList");
		toggle.appendChild(document.createElement("span")).className = "icon-cancel";
		header.appendChild(toggle);

		panel.appendChild(header);

		listEl = document.createElement("div");
		listEl.id = "queuePanelList";
		listEl.className = "resultList row row-cols-1";
		panel.appendChild(listEl);
	}

	/**
	 * What the shared speech card needs on top of the node itself. Rebuilt for
	 * fill() too, since that replaces the card's contents — and with them the
	 * link the click handler was attached to.
	 */
	function itemOptions(item, index) {
		return {
			href: config.dir.root + "/media/" + item.id + searchParams(),
			position: index + 1,
			dataAttrs: { index: String(index) },
			onLinkClick: function (event) {
				// Left-click navigates in place through the player's own AJAX
				// path; modified clicks keep working as ordinary links.
				if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) { return; }
				event.preventDefault();
				if (typeof updateQuery === "function") { updateQuery(item.id); }
				// The sheet covers the player, so it makes way for the speech.
				if (phone.matches) { setCollapsed(true); }
			}
		};
	}

	function buildRow(item, index) {
		var row = OptvMediaItem.build(item, itemOptions(item, index));
		rowsById[item.id] = row;
		return row;
	}

	/** Fill a row once its metadata has arrived. */
	function fillRow(row, node) {
		OptvMediaItem.fill(row, node, itemOptions(node, parseInt(row.getAttribute("data-index"), 10)));
	}

	// ---- chunked metadata loading ---------------------------------------------

	/**
	 * Fetch one page of display metadata. Page N of the same query in the same
	 * sort order lines up with rows N*CHUNK_SIZE.. of the id list, so no id
	 * lookup is needed — it is literally the same search, paged.
	 */
	function loadChunk(chunk) {
		if (metadataIncluded || requestedChunks[chunk]) { return; }
		requestedChunks[chunk] = true;

		// Set, not appended: the address can carry the `page` of the result list
		// the visitor came from, which would otherwise win over the chunk's own.
		var params = new URLSearchParams(window.location.search);
		params.set("fields", "queue");
		params.set("limit", CHUNK_SIZE);
		params.set("page", chunk + 1);

		var url = config.dir.root + "/api/v1/search/media?" + params.toString();

		fetch(url, { credentials: "same-origin", headers: { "Accept": "application/json" } })
			.then(function (r) { return r.json(); })
			.then(function (response) {
				if (!response || !response.data) { return; }
				loadedChunks[chunk] = true;

				// Filled rows are taller than empty ones, which would push the
				// playing row out of view. Whoever scrolled away from it stays put.
				var active = rowsById[currentMediaID],
					keepInView = active && isRowInView(active);

				response.data.forEach(function (node) {
					var li = rowsById[node.id];
					if (li) { fillRow(li, node); }
				});

				if (keepInView) { scrollRowIntoList(active); }
			})
			.catch(function (err) {
				// Let it be retried on the next scroll rather than leaving the
				// rows permanently blank.
				requestedChunks[chunk] = false;
				console.error("Failed to load queue metadata:", err);
			});
	}

	// ---- windowed rows ----------------------------------------------------------

	/**
	 * A search can return thousands of results, and building a row for every one
	 * of them up front is what makes the panel expensive. Rows are appended in
	 * batches instead — as the list is scrolled, or jumped ahead when playback
	 * lands somewhere further down the queue.
	 */
	function appendRows(target) {
		target = Math.min(target, resultList.length);
		if (!listEl || target <= renderedCount) { return; }

		var fragment = document.createDocumentFragment();
		for (var i = renderedCount; i < target; i++) {
			// A node that already carries its attributes renders complete; one
			// that does not comes out as a placeholder for fillRow() to finish.
			fragment.appendChild(buildRow(resultList[i], i));
		}
		listEl.appendChild(fragment);
		renderedCount = target;

		observeRows();
	}

	/** One more batch, for scrolling to the end of the rendered window. */
	function extendWindow() {
		appendRows(renderedCount + ROW_BATCH);
	}

	/**
	 * Make sure row `upto` exists, without growing the window when it already
	 * does — otherwise every navigation would add a batch whether or not it
	 * needed one.
	 */
	function ensureRendered(upto) {
		if (upto < renderedCount) { return; }
		appendRows(Math.max(upto + 1, renderedCount + ROW_BATCH));
	}

	function observeRows() {
		if (observer) { observer.disconnect(); }
		// A closed panel requests nothing: its rows still lie inside the list,
		// so they would count as in view.
		if (panel.classList.contains("collapsed")) { return; }
		if (!("IntersectionObserver" in window)) {
			loadChunk(0);
			return;
		}

		// The list is the scroll container (max-height + overflow-y), so it —
		// not the panel — is what rows are measured against.
		observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (!entry.isIntersecting) { return; }
				var index = parseInt(entry.target.getAttribute("data-index"), 10);
				loadChunk(Math.floor(index / CHUNK_SIZE));
				// Reaching the tail of the rendered window extends it.
				if (index >= renderedCount - 1) { extendWindow(); }
			});
		}, { root: listEl, rootMargin: "200px" });

		Array.prototype.forEach.call(listEl.children, function (li) {
			observer.observe(li);
		});
	}

	// ---- position + active row -------------------------------------------------

	function updatePosition() {
		var indicator = document.getElementById("queuePosition"),
			count = panel.querySelector(".queuePanelCount"),
			known = currentQueueIndex !== null && currentQueueIndex !== undefined && queueTotal,
			position = known ? t("queuePosition", "{current} of {total}")
				.replace("{current}", currentQueueIndex + 1)
				.replace("{total}", queueTotal) : "";

		// The panel's own header falls back to the length of the queue.
		if (count) { count.textContent = known ? position : String(queueTotal); }

		if (indicator) {
			indicator.textContent = position;
			indicator.hidden = !known;
		}
	}

	/** Whether the list shows the whole row, give or take a rounded pixel. */
	function isRowInView(row) {
		var rowBox = row.getBoundingClientRect(),
			listBox = listEl.getBoundingClientRect();
		return listBox.height > 0 && rowBox.top >= listBox.top - 1 && rowBox.bottom <= listBox.bottom + 1;
	}

	/**
	 * Bring a row into view by scrolling the list alone. scrollIntoView() would
	 * scroll the page along with it, down from the player to the queue.
	 */
	function scrollRowIntoList(row) {
		var rowBox = row.getBoundingClientRect(),
			listBox = listEl.getBoundingClientRect();

		if (rowBox.top < listBox.top) {
			listEl.scrollTop -= listBox.top - rowBox.top;
		} else if (rowBox.bottom > listBox.bottom) {
			listEl.scrollTop += rowBox.bottom - listBox.bottom;
		}
	}

	function updateActiveRow() {
		if (!listEl) { return; }

		// Autoplay can walk past the end of the rendered window.
		if (currentQueueIndex !== null && currentQueueIndex !== undefined) {
			ensureRendered(currentQueueIndex);
		}

		var previous = listEl.querySelector(".resultItem.active");
		if (previous) {
			previous.classList.remove("active");
			previous.removeAttribute("aria-current");
		}

		var active = rowsById[currentMediaID];
		if (!active) { return; }

		active.classList.add("active");
		active.setAttribute("aria-current", "true");

		if (!panel.classList.contains("collapsed")) {
			scrollRowIntoList(active);
		}
	}

	/** Reflect the panel's open/closed state on its two toggles. */
	function syncToggle() {
		var collapsed = panel.classList.contains("collapsed"),
			label = collapsed ? t("queueShow", "Show queue") : t("queueHide", "Hide queue"),
			toggle = document.getElementById("toggleQueuePanel"),
			own = panel.querySelector(".queuePanelToggle");

		if (toggle) {
			toggle.hidden = panel.hidden;
			toggle.classList.toggle("active", !collapsed);
			toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
			toggle.title = label;
		}

		if (own) {
			own.setAttribute("aria-expanded", collapsed ? "false" : "true");
			own.setAttribute("aria-label", label);
			own.title = label;
		}
	}

	function setCollapsed(collapsed) {
		panel.classList.toggle("collapsed", collapsed);
		syncToggle();

		// Rows are only watched, and their metadata only requested, while the
		// panel is open.
		observeRows();
		if (!collapsed) { updateActiveRow(); }
	}

	function render() {
		if (!resultList || !resultList.length) {
			panel.hidden = true;
			syncToggle();
			return;
		}

		requestedChunks = {};
		loadedChunks = {};
		rowsById = {};
		renderedCount = 0;
		metadataIncluded = !!(resultList[0] && resultList[0].attributes);

		buildShell();

		// Enough rows to cover the first screenful and to reach whatever is
		// currently playing, however far down the queue that is.
		ensureRendered(currentQueueIndex || 0);

		syncToggle();
		updateActiveRow();
		updatePosition();
	}

	// ---- wiring ----------------------------------------------------------------

	document.addEventListener("optvQueueReady", render);

	// Fires on every result switch: the rows are still valid, only the highlight
	// and the position move.
	document.addEventListener("optvQueueItemChanged", function () {
		updateActiveRow();
		updatePosition();
	});

	document.addEventListener("click", function (event) {
		if (panel.hidden || !event.target.closest) { return; }

		var toggle = event.target.closest("#toggleQueuePanel, .queuePanelToggle");
		// The open sheet shades the rest of the page, and a tap on the shade
		// closes it. The piece on the top row of the header belongs to the
		// navbar itself, which is what such a tap arrives at.
		if (!toggle && phone.matches && !panel.classList.contains("collapsed")
				&& event.target.matches(".queueBackdrop, header .navbar")) {
			toggle = event.target;
		}
		if (!toggle) { return; }
		event.preventDefault();

		setCollapsed(!panel.classList.contains("collapsed"));
	});

}());
