/**
 * Notification bell: shows the unread count as a badge on the bell and, in its panel, what is new, one row per alert that found something and one per unread message. Every row leads to the notifications page.
 *
 * It also keeps the read state: a speech that is opened in the player has been read, whichever alert found it and wherever the link to it stood.
 *
 * Relies on the globals `config` (config.dir.root), `localizedLabels` and `CriteriaChips`. Only runs when the bell element is present (logged-in users).
 */
(function () {
	"use strict";

	var bell = document.getElementById("notificationBell");
	if (!bell) { return; }

	var root = (window.config && config.dir && config.dir.root ? config.dir.root : "");
	var apiBase = root + "/api/v1";
	var labels = (typeof localizedLabels !== "undefined" && localizedLabels) ? localizedLabels : {};
	var countEl = document.getElementById("notificationBellCount");
	var list = document.getElementById("notificationBellList");
	var markAllBtn = document.getElementById("notificationMarkAllRead");
	var POLL_MS = 30000;
	var unreadCount = null;

	function t(key, fallback) { return labels[key] || fallback || key; }

	function apiGet(path) {
		return fetch(apiBase + path, { credentials: "same-origin", headers: { "Accept": "application/json" } })
			.then(function (r) { return r.json(); });
	}
	function apiPost(path) {
		return fetch(apiBase + path, { method: "POST", credentials: "same-origin", headers: { "Accept": "application/json" } })
			.then(function (r) { return r.json(); });
	}

	function setCount(count) {
		unreadCount = count;
		if (!countEl) { return; }
		countEl.textContent = count > 99 ? "99+" : String(count);
		countEl.classList.toggle("d-none", !(count > 0));
	}

	function refreshCount() {
		return apiGet("/notification/unreadCount")
			.then(function (res) {
				if (res && res.meta && res.meta.requestStatus === "success" && res.data) {
					setCount(res.data.unreadCount || 0);
				}
			})
			.catch(function () { /* ignore transient errors */ });
	}

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) { node.className = className; }
		if (text != null) { node.textContent = text; }
		return node;
	}

	/** The day of a platform timestamp ("2026-11-24 10:28:29"), as the platform writes dates. */
	function formatDay(timestamp) {
		var parts = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(timestamp || ""));
		return parts ? parts[3] + "." + parts[2] + "." + parts[1] : "";
	}

	function onNotificationsPage() {
		return /\/notifications\/?$/.test(window.location.pathname);
	}

	/**
	 * A row leads to the notifications page: to the section of its alert, or to the top where the messages are. On that page itself there is nowhere to go, so the panel closes and the page moves to the place. It is loaded anew when it does not have the section yet, because the alert found something after the page was built.
	 */
	function buildRow(href, sectionID, body, date) {
		var row = el("a", "notificationBellRow");
		row.href = href;
		row.appendChild(body);
		row.appendChild(el("div", "notificationBellRowDate", formatDay(date)));
		row.addEventListener("click", function (event) {
			if (!onNotificationsPage()) { return; }
			var section = sectionID ? document.getElementById(sectionID) : null;
			if (sectionID && !section) {
				window.location.hash = sectionID;
				window.location.reload();
			} else {
				bell.querySelector(".dropdown-toggle").click();
				if (section) { section.scrollIntoView(); } else { window.scrollTo(0, 0); }
			}
			event.preventDefault();
			// The page transition bound on local links (generic.js) hides the page before it follows a link, and this one leads nowhere else.
			event.stopImmediatePropagation();
		});
		return row;
	}

	function buildAlertRow(alert) {
		var attributes = alert.attributes || {};
		var body = el("div", "notificationBellRowBody");
		var chips = el("div");
		body.appendChild(chips);
		if (window.CriteriaChips) {
			CriteriaChips.render(attributes.criteria || {}, chips, { editable: false });
		}
		body.appendChild(el("div", null, t("notificationNewCount", "New: {count}").replace("{count}", attributes.unread)));
		return buildRow(root + "/notifications#alert-" + encodeURIComponent(alert.id), "alert-" + alert.id, body, attributes.latest);
	}

	function buildMessageRow(message) {
		var attributes = message.attributes || {};
		var body = el("div", "notificationBellRowBody");
		var title = el("div");
		var icon = el("span", "icon-mail-alt me-1");
		icon.setAttribute("aria-hidden", "true");
		title.appendChild(icon);
		title.appendChild(document.createTextNode(attributes.title || ""));
		body.appendChild(title);
		if (attributes.body) {
			body.appendChild(el("div", null, attributes.body));
		}
		return buildRow(root + "/notifications", null, body, attributes.created);
	}

	function renderList(summary) {
		if (!list) { return; }
		list.textContent = "";
		var alerts = summary.alerts || [], messages = summary.messages || [];
		if (!alerts.length && !messages.length) {
			list.appendChild(el("div", "notificationBellEmpty", t("notificationNone", "No notifications yet")));
			return;
		}
		alerts.forEach(function (alert) { list.appendChild(buildAlertRow(alert)); });
		messages.forEach(function (message) { list.appendChild(buildMessageRow(message)); });
	}

	function loadList() {
		apiGet("/notification/summary")
			.then(function (res) {
				if (res && res.meta && res.meta.requestStatus === "success" && res.data) {
					setCount(res.data.unreadCount || 0);
					renderList(res.data);
				}
			})
			.catch(function () { /* ignore */ });
	}

	bell.addEventListener("show.bs.dropdown", loadList);

	if (markAllBtn) {
		markAllBtn.addEventListener("click", function (e) {
			e.preventDefault();
			apiPost("/notification/markAllRead").then(function () {
				setCount(0);
				loadList();
				document.dispatchEvent(new CustomEvent("optvNotificationsRead"));
			});
		});
	}

	// The notifications page changes the read state too, and says so.
	document.addEventListener("optvNotificationsChanged", refreshCount);

	// ---- A speech that is opened has been read ----
	var lastReadMediaID = null;

	function markMediaRead(mediaID) {
		if (!mediaID || mediaID === lastReadMediaID || unreadCount === 0) { return; }
		lastReadMediaID = mediaID;
		apiPost("/notification/markRead?mediaID=" + encodeURIComponent(mediaID))
			.then(function (res) {
				if (res && res.data && res.data.affected > 0) { refreshCount(); }
			})
			.catch(function () { /* ignore */ });
	}

	function currentMediaID() {
		var match = /\/media\/([^\/?#]+)/.exec(window.location.pathname);
		return match ? decodeURIComponent(match[1]) : null;
	}

	// The player says which speech it shows, also when it moves on through its queue without loading a new page.
	document.addEventListener("optvQueueItemChanged", function (event) {
		markMediaRead(event.detail && event.detail.id);
	});

	refreshCount().then(function () { markMediaRead(currentMediaID()); });
	setInterval(refreshCount, POLL_MS);
})();
